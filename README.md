# KaririCode Webhook

[![CI](https://github.com/KaririCode-PHP/webhook/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/webhook/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/webhook)](https://packagist.org/packages/kariricode/webhook)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Standard Webhooks signing and verification, and an HTTPS sender that refuses internal addresses and retries.

A webhook is a request one system sends to a URL another system gave it,
and each end has its own way to get it wrong. The receiver must know the
request came from the sender and is not a replay; the sender must not let
a URL point it at its own network, and must know when to try again. This
package implements the Standard Webhooks contract for both ends: v1
signatures with `whsec_` secrets on one side, and on the other a guarded
HTTPS sender with the standard retry schedule.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Receiving webhooks](#receiving-webhooks)
- [Sending webhooks](#sending-webhooks)
- [Outcomes and retries](#outcomes-and-retries)
- [The address guard](#the-address-guard)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

- **The Standard Webhooks wire contract.** `Signer` writes the headers
  `webhook-id`, `webhook-timestamp` and `webhook-signature`; a v1 signature
  is the base64 HMAC-SHA256 of `id.timestamp.payload` under a `whsec_`
  secret of 24 to 64 bytes. Every secret of an endpoint signs, so a secret
  rotates without a gap, and the test vector of the reference libraries
  passes ([ADR-001](docs/adr/ADR-001-the-standard-webhooks-v1-contract.md)).
- **A message signed as it is sent.** `WebhookMessage` encodes the type,
  the time and the data once; the payload bytes are what is signed and
  sent on every attempt, under an id that never changes
  ([ADR-002](docs/adr/ADR-002-a-message-encoded-once.md)).
- **Verification that fails closed.** `Verifier` requires the three
  headers, a timestamp within 5 minutes of its clock, and one v1 signature
  that matches, compared in constant time. It returns the id for the
  application to drop duplicates, and leaves the raw payload untouched
  ([ADR-003](docs/adr/ADR-003-verification-before-anything-else.md)).
- **A sender that cannot be pointed inward.** `StreamSender` resolves the
  host once, refuses the attempt when any address is loopback, private,
  link-local, multicast or otherwise not public, connects to the address
  it checked with TLS verified against the host name, never follows a
  redirect, and bounds the attempt with one deadline, 15 seconds by default
  ([ADR-004](docs/adr/ADR-004-sending-without-reaching-inward.md)).
- **Outcomes and the retry schedule.** `Dispatcher` turns each answer into
  an `Outcome` (delivered, retry, throttled, endpoint gone, dead-lettered)
  and the time of the next attempt, on the example schedule of Standard
  Webhooks, 10 attempts over about three days, with jitter and Retry-After
  ([ADR-005](docs/adr/ADR-005-outcomes-and-the-retry-schedule.md)).
- **One code per failure.** Every exception carries a code of the WH block,
  4100–4199, on a family base of kariricode/exception
  ([ADR-007](docs/adr/ADR-007-exceptions-and-the-wh-code-block.md)).

## Requirements

PHP ^8.4 with `ext-openssl`, `kariricode/exception` ^2.1.3 or ^3.0 (the family
bases and the WH block of codes, which 2.1.3 registers) and `psr/clock`
^1.0 (the time a verifier and a dispatcher read).

## Installation

```bash
composer require kariricode/webhook
```

## Usage

The sender signs each attempt; the receiver checks the raw body and the
headers as they arrived.

```php
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Signer;
use KaririCode\Webhook\Verifier;
use KaririCode\Webhook\WebhookMessage;

$key = Secret::generate();   // one per endpoint; reveal() gives the whsec_ form to store and show once
$message = WebhookMessage::create('invoice.paid', ['invoice' => 'inv_1042', 'total' => 129.9], new DateTimeImmutable());

$headers = new Signer()->headers($message, new DateTimeImmutable(), $key);
$webhook = new Verifier([$key])->verify($message->payload, $headers);

echo $webhook->id === $message->id ? "verified\n" : "tampered\n";                     // verified
echo $webhook->message()->type, ' ', $webhook->message()->data['invoice'], "\n";   // invoice.paid inv_1042
```

## Receiving webhooks

Verify before anything else, with the body exactly as it arrived: a body
decoded and encoded again no longer matches its signature. Answer quickly
and do the work later; a sender times out after 15 to 30 seconds and
tries again, under the same `webhook-id`.

```php
// illustrative — inside the endpoint's request handler
use KaririCode\Webhook\Exception\VerificationFailedException;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Verifier;

$verifier = new Verifier([Secret::fromString(getenv('WEBHOOK_SECRET'))]);

try {
    $webhook = $verifier->verify(file_get_contents('php://input'), getallheaders());
} catch (VerificationFailedException $e) {
    http_response_code(401);            // log $e->getMessage(): [WH_4145] ..., and nothing else
    exit;
}

if (!$processed->claim($webhook->id)) {   // a retry of a delivery already handled
    http_response_code(200);
    exit;
}

$jobs->push($webhook->message());       // the type, the time and the data
http_response_code(204);
```

While a secret is rotated, the verifier takes both, the current one first:
`new Verifier([$current, $previous])`. The tolerance, 300 seconds by
default, may go from 1 second to an hour. The verifier reads any provider
that signs the Standard Webhooks way; here it checks the test vector of
the reference libraries, at the time it was signed:

```php
use KaririCode\Webhook\Exception\VerificationFailedException;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Verifier;
use Psr\Clock\ClockInterface;

$signedAt = new class implements ClockInterface {
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('@1614265330');
    }
};
$verifier = new Verifier([Secret::fromString('whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw')], $signedAt);
$headers = [
    'webhook-id' => 'msg_p5jXN8AQM9LWM0D4loKWxJek',
    'webhook-timestamp' => '1614265330',
    'webhook-signature' => 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=',
];

echo $verifier->verify('{"test": 2432232314}', $headers)->id, "\n";   // msg_p5jXN8AQM9LWM0D4loKWxJek

try {
    $verifier->verify('{"test": 2432232315}', $headers);            // one digit changed
} catch (VerificationFailedException $e) {
    echo substr($e->getMessage(), 0, 45), "\n";                     // [WH_4145] No signature matches a secret: the
}
```

## Sending webhooks

An endpoint is a URL and its secrets. `Dispatcher::deliver()` makes one
attempt and says what to do next; the application keeps the message, the
attempt number and the time of the next attempt, in a queue or a table,
and calls it again when that time comes.

```php
// illustrative — needs an HTTPS endpoint on a public address
use KaririCode\Webhook\Core\Delivery\Dispatcher;
use KaririCode\Webhook\Core\Delivery\Endpoint;
use KaririCode\Webhook\Core\Delivery\EndpointUrl;
use KaririCode\Webhook\Core\Delivery\Outcome;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\WebhookMessage;

$endpoint = new Endpoint(EndpointUrl::parse($row['url']), Secret::fromString($row['secret']));
$message = WebhookMessage::fromPayload($outbox['id'], $outbox['payload']);   // the bytes of the first attempt

$result = new Dispatcher()->deliver($message, $endpoint, $outbox['attempt']);

match ($result->outcome) {
    Outcome::Delivered => $outboxes->done($message->id),
    Outcome::Retry, Outcome::Throttled => $outboxes->later($message->id, $outbox['attempt'] + 1, $result->retryAt),
    Outcome::EndpointGone => $endpoints->disable($row['id']),
    Outcome::DeadLettered => $outboxes->failed($message->id, $result->failure?->getMessage()),
};
```

`Sender` is the seam between the dispatcher and the network: a sender of
the application's own, such as one that goes through an egress proxy,
takes the place of `StreamSender`. Here one answers 503 with Retry-After,
so the outcome and the time of the next attempt show without a network:

```php
use KaririCode\Webhook\Core\Delivery\Dispatcher;
use KaririCode\Webhook\Core\Delivery\Endpoint;
use KaririCode\Webhook\Core\Delivery\EndpointUrl;
use KaririCode\Webhook\Core\Delivery\RetrySchedule;
use KaririCode\Webhook\Core\Delivery\Sender;
use KaririCode\Webhook\Core\Delivery\WebhookRequest;
use KaririCode\Webhook\Core\Delivery\WebhookResponse;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\WebhookMessage;

$busy = new class implements Sender {
    public function send(WebhookRequest $request): WebhookResponse
    {
        return new WebhookResponse(503, '120');   // unavailable, try again in two minutes
    }
};
$message = WebhookMessage::create('invoice.paid', ['invoice' => 'inv_1042'], new DateTimeImmutable());
$endpoint = new Endpoint(EndpointUrl::parse('https://hooks.example.com/in'), Secret::generate());

$result = new Dispatcher($busy, new RetrySchedule(jitterPercent: 0))->deliver($message, $endpoint);

echo $result->outcome->value, ' ', $result->status, "\n";                          // retry 503
echo $result->retryAt?->getTimestamp() - time() >= 119 ? "in 120 s\n" : "early\n";   // in 120 s
echo $result->failure?->getMessage(), "\n";                                        // [WH_4180] The endpoint answered HTTP 503.
```

## Outcomes and retries

Standard Webhooks decides on the status alone: 2xx delivers, anything else
is a failure, and a few statuses say more.

| Answer | `Outcome` | Next attempt | The application |
|---|---|---|---|
| 2xx | `Delivered` | none | marks the message done |
| 410 Gone | `EndpointGone` | none | disables the endpoint |
| 429, 502, 504 | `Throttled` | after the schedule's delay, or later if Retry-After asks | tries again at `retryAt` and sends less to the endpoint |
| any other status, 3xx included: redirects are not followed | `Retry` | after the schedule's delay, or later if Retry-After asks | tries again at `retryAt` |
| a timeout, a lost connection, a TLS failure, an answer that is not HTTP | `Retry` | after the schedule's delay | tries again at `retryAt` |
| a refused address | `DeadLettered` | none | checks the endpoint's URL |
| a failure on the last attempt | `DeadLettered` | none | keeps the message for a manual replay |

The default `RetrySchedule` is the example of the specification: after the
first attempt, 5 seconds, 5 minutes, 30 minutes, then 2, 5, 10, 14, 20 and
24 hours, each counted from the failure before it: 10 attempts over about
75 hours. Each delay moves by up to 20% either way, so deliveries that
failed together do not come back together. A Retry-After header may
lengthen a delay up to the longest one of the schedule, never shorten it.
`new RetrySchedule([60, 600, 3600], jitterPercent: 10)` sets another schedule;
`new RetrySchedule([])` makes one attempt only.

## The address guard

An endpoint URL comes from a customer, so it may name a host inside the
sender's network: a database, an admin panel, the cloud's metadata service
at 169.254.169.254. `StreamSender` refuses such an attempt before it opens
a connection:

- the URL must be `https://`, with no credentials and no fragment; a host
  that ends in a number, such as `127.1` or `0x7f.1`, is refused when the
  URL is parsed;
- the host is resolved once, and every address it resolves to must be
  public: one refused address refuses the attempt;
- the connection goes to an address that was checked, while TLS checks the
  certificate against the host name, so a name that answers differently a
  moment later (DNS rebinding) reaches nothing new;
- redirects are never followed, so a public endpoint cannot bounce the
  request inward.

`AddressPolicy` decides what is public: PHP's global-range filter (RFC
6890), and on top of it multicast, the retired 6to4 relay, site-local,
local-use NAT64, the 3fff::/20 documentation range and SRv6, which that
filter lets through. An address in the NAT64 prefix 64:ff9b::/96 is judged
by the IPv4 address it carries. Webhooks on a private network name its
range:

```php
use KaririCode\Webhook\Core\Network\AddressPolicy;

$public = new AddressPolicy();
$internal = new AddressPolicy('10.20.0.0/16', 'fd00::/8');

var_dump($public->permits('169.254.169.254'));   // bool(false): link-local, a metadata service
var_dump($public->permits('::ffff:127.0.0.1'));   // bool(false): loopback, mapped into IPv6
var_dump($public->permits('64:ff9b::a00:1'));     // bool(false): NAT64 of 10.0.0.1
var_dump($public->permits('2606:4700:4700::1111')); // bool(true)
var_dump($internal->permits('10.20.4.2'));        // bool(true)
```

## Limits

- Symmetric v1 signatures only: the asymmetric v2a scheme (ed25519, with
  the endpoint id in the signed content) is left for a later release
  ([ADR-001](docs/adr/ADR-001-the-standard-webhooks-v1-contract.md)).
- No queue, store or scheduler: the dispatcher makes one attempt and keeps
  no state, and the application keeps the message, the attempt and
  `retryAt` ([ADR-005](docs/adr/ADR-005-outcomes-and-the-retry-schedule.md)).
- No endpoint management: subscriptions, filters by event type, the
  disabling of an endpoint after `EndpointGone` or after days of failures
  are the application's
  ([ADR-006](docs/adr/ADR-006-scope-and-the-compatibility-promise.md)).
- HTTPS only; `StreamSender` speaks HTTP/1.1, one request per connection,
  and reads the status and Retry-After, never the body
  ([ADR-004](docs/adr/ADR-004-sending-without-reaching-inward.md)).
- No proxy support in `StreamSender`; an application that sends through an
  egress proxy, as the specification advises for defence in depth, gives
  the dispatcher a `Sender` of its own
  ([ADR-004](docs/adr/ADR-004-sending-without-reaching-inward.md)).
- `SystemResolver` resolves with the system's resolver, outside the
  attempt's deadline; an application that needs a bound on lookups gives
  the sender a `Resolver` of its own
  ([ADR-004](docs/adr/ADR-004-sending-without-reaching-inward.md)).
- A payload is at most 1 MiB; the specification advises well under 20 KB,
  and a link to large content
  ([ADR-002](docs/adr/ADR-002-a-message-encoded-once.md)).
- The verifier keeps no record of the ids it saw: dropping a delivery that
  arrives twice is the application's, by `webhook-id`
  ([ADR-003](docs/adr/ADR-003-verification-before-anything-else.md)).

## Architecture

| Path | Files | Role |
|---|---|---|
| `src` | 6 | `WebhookMessage`, `Secret`, `Signer`, `Verifier`, `VerifiedWebhook`, and the internal `SystemClock` |
| `src/Core/Delivery` | 12 | `Dispatcher`, `DeliveryResult`, `Outcome`, `RetrySchedule`, `Endpoint`, `EndpointUrl`, `Sender`, `StreamSender`, `WebhookRequest`, `WebhookResponse`, and the internal `HttpStream`, `Deadline` |
| `src/Core/Network` | 4 | `AddressPolicy`, `Resolver`, `SystemResolver`, and the internal `AddressRange` |
| `src/Exception` | 39 | `WebhookCode`, `WebhookException`, the five interfaces of the blocks and 32 exceptions |
| `tests` | 24 | Unit, Integration (a PHP HTTPS server in a child process), Conformance |

Details: [docs/README.md](docs/README.md). Quality gates and measured
results: [QD-V480](docs/quality/QD-V480-COMPLIANCE.md). Working on the
package: [CONTRIBUTING.md](CONTRIBUTING.md). Security policy:
[SECURITY.md](SECURITY.md).

## Ecosystem

```text
sender   application ── WebhookMessage ─▶ Dispatcher::deliver(message, endpoint, attempt)
                                            ├─ Signer ─▶ webhook-id · webhook-timestamp · webhook-signature
                                            ├─ Sender ─▶ StreamSender ─▶ Resolver · AddressPolicy ─▶ HTTPS endpoint
                                            └─ RetrySchedule ─▶ DeliveryResult(Outcome, retryAt, failure)
receiver application ── raw body + headers ─▶ Verifier::verify() ─▶ VerifiedWebhook ─▶ message()
kariricode/exception ^2.1.3 or ^3.0   family bases · WH 4100–4199
psr/clock ^1.0                the time of an attempt and of a verification
```

The package depends on nothing else of KaririCode. A queue that stores
messages and schedules attempts, and a table of endpoints and their
subscriptions, sit around it: the queue calls `Dispatcher::deliver()`, the
endpoint handler calls `Verifier::verify()`.

## Errors

Codes come from block 4100–4199, which CODE-BLOCKS.md of
`kariricode/exception` registers for kariricode/webhook under the prefix
WH. `$e->errorCode` is the `WebhookCode` case and `getCode()` its integer;
messages start with `[WH_41xx]` and name the rule, the setting or the
header at fault, never a URL, a host, an address, a secret or a received
value (Specification E-047). Every failure is one final class, whose
private constructor fixes its code, on the kariricode/exception base of its
family; each named constructor states one rule, and what varies is typed
data on the failure (`$header`, `$limit`, `$maximum`, `$tolerance`,
`$error`, `$status`, …). Every exception implements `WebhookException`;
`InvalidMessageException`, `WebhookConfigurationException`,
`VerificationFailedException`, `ConnectionFailedException` and
`HttpProtocolException` take the failures of their block
([ADR-007](docs/adr/ADR-007-exceptions-and-the-wh-code-block.md),
[ADR-008](docs/adr/ADR-008-one-class-per-failure.md)).

| Code | `WebhookCode` case | Exception (family) | Named constructors | Meaning |
|---|---|---|---|---|
| WH-4100 | `InvalidId` | `InvalidIdException` (Validation) | `malformed` | an id outside 1–256 printable ASCII characters, or with a space or a dot |
| WH-4101 | `InvalidType` | `InvalidTypeException` (Validation) | `malformed` | a type that is not dot-separated segments of letters, digits, `_` and `-`, up to 128 characters |
| WH-4102 | `InvalidData` | `InvalidDataException` (Validation) | `notAnObject`, `notEncodable` | data that is a list, or that JSON cannot encode |
| WH-4103 | `PayloadTooLarge` | `PayloadTooLargeException` (Validation) | `beyond` | a payload over 1 MiB |
| WH-4104 | `InvalidPayload` | `InvalidPayloadException` (Validation) | `notJson`, `notAnObject`, `typeNotAString`, `dataNotAnObject`, `timestampMalformed`, `timestampNotADate` | a payload read back that is not a Standard Webhooks message |
| WH-4105 | `InvalidHeader` | `InvalidHeaderException` (Validation) | `named` | a request header that could split the request, or one the sender writes |
| WH-4120 | `InvalidSecret` | `InvalidSecretException` (Configuration) | `outOfRange` | a secret that is not base64 of 24 to 64 bytes |
| WH-4121 | `NoSecret` | `NoSecretException` (Configuration) | `given` | an endpoint, a signer or a verifier without a secret |
| WH-4122 | `InvalidUrl` | `InvalidUrlException` (Configuration) | `tooLong`, `notHttps`, `holdsCredentials`, `malformedPathOrQuery`, `malformedHost`, `portOutOfRange` | an endpoint URL that is not a strict `https://` URL |
| WH-4123 | `InvalidRange` | `InvalidRangeException` (Configuration) | `malformed` | an allowed range that is not an address with an optional prefix |
| WH-4124 | `InvalidTimeout` | `InvalidTimeoutException` (Configuration) | `outOfRange` | a timeout of 0 or less, or over 30 seconds |
| WH-4125 | `InvalidTolerance` | `InvalidToleranceException` (Configuration) | `outOfRange` | a tolerance outside 1–3600 seconds |
| WH-4126 | `InvalidSchedule` | `InvalidScheduleException` (Configuration) | `delayOutOfRange`, `jitterOutOfRange` | a delay outside 1 second to 7 days, or a jitter outside 0–0.5 |
| WH-4127 | `InvalidAttempt` | `InvalidAttemptException` (Configuration) | `beyond` | an attempt the schedule does not have |
| WH-4128 | `InvalidCaFile` | `InvalidCaFileException` (Configuration) | `unreadable` | a CA file that is not a readable file |
| WH-4140 | `MissingHeader` | `MissingHeaderException` (Unauthenticated) | `named` | a webhook header missing |
| WH-4141 | `MalformedHeader` | `MalformedHeaderException` (Unauthenticated) | `named` | an id or a timestamp of the wrong form, or a header over 8 KiB |
| WH-4142 | `TimestampTooOld` | `TimestampTooOldException` (Unauthenticated) | `beyond` | a timestamp before the tolerance |
| WH-4143 | `TimestampTooNew` | `TimestampTooNewException` (Unauthenticated) | `beyond` | a timestamp after the tolerance |
| WH-4144 | `NoSupportedSignature` | `NoSupportedSignatureException` (Unauthenticated) | `inHeader` | a signature header without a v1 signature |
| WH-4145 | `SignatureMismatch` | `SignatureMismatchException` (Unauthenticated) | `noSecretMatches` | no v1 signature that matches a secret |
| WH-4160 | `AddressRejected` | `AddressRejectedException` (PermissionDenied) | `notPermitted` | an address the policy refuses |
| WH-4161 | `Unresolved` | `UnresolvedHostException` (Runtime) | `noAddress` | a host without addresses |
| WH-4162 | `ConnectFailed` | `ConnectFailedException` (Runtime) | `withError` | no connection to any address |
| WH-4163 | `TlsFailed` | `TlsFailedException` (Runtime) | `handshake` | a handshake that failed, or a certificate that does not check out |
| WH-4164 | `ConnectionLost` | `ConnectionLostException` (Runtime) | `beforeResponse` | the connection closed before the response head |
| WH-4165 | `TimedOut` | `DeliveryTimeoutException` (DeadlineExceeded) | `after` | the deadline of the attempt passed |
| WH-4166 | `MalformedResponse` | `MalformedResponseException` (Protocol) | `statusLine`, `statusCode`, `headerLine` | a status line or a header line that is not HTTP/1.1 |
| WH-4167 | `ResponseTooLarge` | `ResponseTooLargeException` (Protocol) | `beyond` | response heads over 16 KiB |
| WH-4180 | `UnsuccessfulStatus` | `DeliveryFailedException` (Runtime) | `status` | a status outside 2xx that asks for nothing more |
| WH-4181 | `Throttled` | `EndpointThrottledException` (ResourceExhausted) | `status` | 429, 502 or 504 |
| WH-4182 | `EndpointGone` | `EndpointGoneException` (NotFound) | `gone` | 410 Gone |

```php
use KaririCode\Webhook\Core\Delivery\EndpointUrl;
use KaririCode\Webhook\Exception\WebhookCode;
use KaririCode\Webhook\Exception\WebhookException;

try {
    EndpointUrl::parse('http://hooks.example.com/in');
} catch (WebhookException $e) {
    var_dump($e->errorCode === WebhookCode::InvalidUrl);   // bool(true)
    echo $e->getMessage(), "\n";   // [WH_4122] An endpoint URL must be https:// with a host, ...: the scheme must be https.
}
```

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and
ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record,
measured on the CI run of the revision, is
[QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | WH 4100–4199 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map). The wire format
follows the [Standard Webhooks specification](https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md).

## Compatibility

The 57 public types tagged `@api` are covered: within 3.x, a release does
not remove or rename a type, a public method, a public property, a
constant or an enum case, and does not change a signature in a way that
breaks a caller (KaririCode Specification 4.6 §32.3). The 4 types tagged
`@internal` are implementation: other packages do not use them, and they
may change in any release. The promise also covers the codes of
`WebhookCode`, the wire format, and the outcome each answer leads to.
Message texts, the delays the jitter draws and the `User-Agent` text are
not part of it
([ADR-006](docs/adr/ADR-006-scope-and-the-compatibility-promise.md)).

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`): `devkit.php` pins them, `devkit.lock` locks what they install,
and they run the configs committed at the root; nothing is in
`require-dev`. Install kcode 1.14.0 once, on PHP 8.4, then:

```bash
composer install    # the runtime dependencies, from composer.lock
kcode init          # the toolchain pinned in devkit.php, into .kcode/
composer check      # every gate CI runs, in order
composer security   # validate, audit of both locks, secret scan
composer sbom       # CycloneDX 1.5 to sbom.cdx.json
```

| Composer script | Runs | Checks |
|---|---|---|
| `cs-check`, `cs-fix` | `kcode cs:fix --check`, `kcode cs:fix` | PER Coding Style 3.0 |
| `phpstan` | `kcode run phpstan analyse` | PHPStan at level max, no baseline |
| `psalm` | `kcode run psalm` | Psalm at error level 1, no baseline |
| `complexity` | `kcode complexity` | the budgets of Spec §13 |
| `perf-audit` | `kcode perf:audit` | the loops of Spec §13.3 |
| `test`, `test-unit`, `test-integration`, `test-conformance` | `kcode test` | every suite, or one |
| `mutation` | `kcode run infection` | MSI and covered MSI of at least 80% |
| `check` | the scripts above, in CI order | every gate |
| `security` | `composer audit` of both locks, `kcode secret:scan` | advisories and secrets |
| `sbom` | `kcode sbom` | a CycloneDX 1.5 SBOM |
| `assure` | `kcode assure` | the gates of `check` and the dependency audit, as one decision |

The integration suite starts a PHP HTTPS server in a child process and
makes a self-signed certificate for each run; it needs `proc_open`, a
loopback interface and nothing else. `kcode spec:check` checks
`composer.json` and the root configs against the Specification,
`kcode docs:examples:run` runs the PHP examples of this README, and
`kcode docs:verify`, `docs:lint` and `docs:references` check the
documentation, its links and their anchors.

## Documentation

- [SPEC-001: kariricode/webhook 2.0.0](docs/spec/SPEC-001-webhook.md)
- [Architecture decision records](docs/adr) (7)
- [QD-V480-COMPLIANCE: kariricode/webhook](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/webhook](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/webhook](docs/quality/QD-V460-COMPLIANCE.md)
- [KaririCode\Webhook — Documentation](docs/README.md)

## Security

A forged or replayed webhook fails verification: the signature binds the
id, the time and the exact body, the comparison takes constant time, and
an old timestamp is refused. A sender cannot be turned against its own
network: every address of the host is checked, the connection goes to a
checked one, TLS verifies the host name, and redirects are not followed
(ASVS 5.0 V1.3.6, V12.3.2). Secrets never reach a dump, a log or a stack
trace. See [SECURITY.md](SECURITY.md) for the threat model.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/webhook/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
