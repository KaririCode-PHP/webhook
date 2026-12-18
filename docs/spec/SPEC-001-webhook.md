# SPEC-001 — kariricode/webhook 2.0.0

**Status:** Accepted
**Date:** 2026-12-16
**Specification:** KaririCode Specification 4.6.0, ARFA 1.3 level 1

The normative behaviour of the package. "MUST" and "MUST NOT" are used as in
RFC 2119; each rule names the test class that checks it.

## 1. Scope

The package signs and verifies webhooks on the Standard Webhooks v1
contract, and delivers them over HTTPS with a guard against server-side
request forgery, outcomes and a retry schedule. It does not store
messages, schedule attempts, manage endpoints or speak v2a (ADR-006).

## 2. Types

| Type | Tier | Role |
|---|---|---|
| `WebhookMessage` | `@api` | an event: id, type, time, data, and the payload encoded once |
| `Secret` | `@api` | a `whsec_` key of 24 to 64 bytes that signs with HMAC-SHA256 |
| `Signer` | `@api` | the three webhook headers of an attempt |
| `Verifier` | `@api` | checks a received webhook |
| `VerifiedWebhook` | `@api` | what verification returns: id, time of the attempt, raw payload |
| `SystemClock` | `@internal` | the PSR-20 clock used by default |
| `Core\Delivery\Dispatcher` | `@api` | one attempt and its outcome |
| `Core\Delivery\DeliveryResult` | `@api` | outcome, attempt, status, retryAt, failure |
| `Core\Delivery\Outcome` | `@api` | Delivered, Retry, Throttled, EndpointGone, DeadLettered |
| `Core\Delivery\RetrySchedule` | `@api` | delays between attempts, with jitter |
| `Core\Delivery\Endpoint` | `@api` | a URL and its secrets |
| `Core\Delivery\EndpointUrl` | `@api` | a strict `https://` URL |
| `Core\Delivery\Sender` | `@api` | transmits an attempt |
| `Core\Delivery\StreamSender` | `@api` | the sender over PHP sockets, guarded |
| `Core\Delivery\WebhookRequest` | `@api` | the URL, the headers and the body of an attempt |
| `Core\Delivery\WebhookResponse` | `@api` | the final status and Retry-After |
| `Core\Delivery\HttpStream` | `@internal` | one HTTP/1.1 exchange within a deadline |
| `Core\Delivery\Deadline` | `@internal` | the end of an attempt on the monotonic clock |
| `Core\Network\AddressPolicy` | `@api` | which addresses a webhook may reach |
| `Core\Network\Resolver` | `@api` | host name to addresses |
| `Core\Network\SystemResolver` | `@api` | the resolver of the system |
| `Core\Network\AddressRange` | `@internal` | a CIDR range |
| `Exception\WebhookCode` | `@api` | the codes 4100–4199 |
| `Exception\WebhookException` | `@api` | the marker every exception implements |
| 32 exceptions and the five interfaces of the blocks in `Exception\` | `@api` | §8 |

Every class is final and, apart from the exceptions, readonly
(SpecConformanceTest).

## 3. The wire contract

3.1. A request MUST carry `webhook-id`, the message's id; `webhook-timestamp`,
the time of the attempt in Unix seconds; and `webhook-signature`, one
`v1,<signature>` per secret of the endpoint, separated by single spaces,
where the signature is the base64 of HMAC-SHA256, keyed with the secret's
bytes, over `{id}.{timestamp}.{payload}` (SignerTest, VerifierTest).

3.2. A secret MUST be 24 to 64 bytes; its text form is `whsec_` followed by
the base64 of the bytes, and the prefix MAY be absent on input. Text that
is not strict base64 MUST be refused (SecretTest).

3.3. The bytes of a secret MUST NOT appear in `var_dump()`, `print_r()`,
`var_export()` or a stack trace, and a secret MUST NOT serialize
(SecretTest).

3.4. The Standard Webhooks reference test vector MUST verify (SecretTest,
VerifierTest).

## 4. The message

4.1. An id MUST be 1 to 256 printable ASCII characters other than the space
and the dot; a type MUST be 1 to 128 characters of dot-separated segments
of `[A-Za-z0-9_-]` (WebhookMessageTest).

4.2. The data MUST be an array with keys, or empty, that JSON encodes; the
payload MUST be `{"type":…,"timestamp":…,"data":{…}}` with the time in UTC
as `Y-m-d\TH:i:s.u\Z`, and at most 1 MiB (WebhookMessageTest).

4.3. The payload MUST be encoded once, when the message is built, and be
what every attempt signs and sends (WebhookMessageTest, DispatcherTest).

4.4. `fromPayload()` MUST keep the bytes it is given, and MUST refuse a
payload that is not a JSON object with a valid type, an RFC 3339 date-time
of a date that exists, and an object as data (WebhookMessageTest).

## 5. Verification

5.1. The three headers MUST be present, matched without regard to case;
a list value counts by its first string; a value over 8 KiB MUST be
refused (VerifierTest).

5.2. The id MUST follow 4.1; the timestamp MUST be decimal digits without
a sign or a leading zero, within 64 bits (VerifierTest).

5.3. A timestamp more than the tolerance before or after the clock MUST be
refused; the tolerance is 300 seconds by default, from 1 to 3600
(VerifierTest).

5.4. The signature header is split on spaces; an entry's version is the
text before its first comma. Entries whose version is not `v1` MUST be
skipped; one `v1` entry that matches one secret, compared in constant
time, MUST accept the request (VerifierTest).

5.5. The timestamp MUST be checked before the signatures (VerifierTest).

## 6. Sending

6.1. An endpoint URL MUST be `https://`, at most 2048 bytes, without
credentials or a fragment, with a host that is a DNS name whose last label
is not a number, a strict dotted-quad IPv4 address or a bracketed IPv6
address, a port of 1 to 65535, and a path and query of printable ASCII
with valid percent-encoding (EndpointUrlTest).

6.2. The host MUST be resolved once per attempt, and every address MUST
pass the address policy before a connection opens; an IP literal MUST NOT
be resolved (StreamSenderTest).

6.3. The policy MUST permit an address in an allowed range, and otherwise
only an address PHP's global-range filter accepts that is not multicast,
192.88.99.0/24, fec0::/10, 64:ff9b:1::/48, 3fff::/20 or 5f00::/16; an
address in 64:ff9b::/96 MUST be judged by its embedded IPv4 address
(AddressPolicyTest).

6.4. The connection MUST go to a checked address, with TLS 1.2 or 1.3, the
chain and the host name verified, SNI for names only (HttpsDeliveryTest).

6.5. The request MUST be one HTTP/1.1 POST with Host, Content-Length and
`Connection: close`; redirects MUST NOT be followed; 1xx heads MUST be
skipped; at most 16 KiB of heads MUST be read, and the body never
(HttpStreamTest, HttpsDeliveryTest).

6.6. One deadline MUST bound connecting, the handshake, writing and
reading; 15 seconds by default, above 0 and at most 30 (HttpStreamTest,
HttpsDeliveryTest, StreamSenderTest).

## 7. Outcomes

7.1. 2xx MUST deliver; 410 MUST end with `EndpointGone`; 429, 502 and 504
MUST be `Throttled`; any other status, and any exchange that got no
answer, MUST be `Retry`; a refused address MUST be `DeadLettered` at once;
a failure on the last attempt MUST be `DeadLettered` (DispatcherTest).

7.2. The next attempt MUST come after the schedule's delay for the attempt
that failed, lengthened by a Retry-After header up to the longest delay of
the schedule, never shortened (DispatcherTest).

7.3. The default schedule MUST be 5, 300, 1800, 7200, 18000, 36000, 50400,
72000 and 86400 seconds, each moved by up to 20% either way
(RetryScheduleTest).

## 8. Errors

Codes 4100–4199, prefix WH; the layout, the exceptions and their families
are in ADR-007 and the README (ExceptionsTest, CodeBlockRegistryTest). Every
failure is one final class whose private constructor fixes its code, and
every rule has its own named constructor (ADR-008);
`InvalidMessageException`, `WebhookConfigurationException`,
`VerificationFailedException`, `ConnectionFailedException` and
`HttpProtocolException` are interfaces that take the failures of their
block. A message never repeats a URL, a secret, a received value or the
text of a dependency (E-047).

## 9. Conformance

`SpecConformanceTest` checks over `src/`: strict types and one type per
file, the tiers, that no `@api` signature exposes an `@internal` type,
final and readonly classes, names, no zero-argument getters, setters,
serializers or magic methods, no static or public writable state, typed
constants, named arguments in every call of three or more (§30),
exceptions on their family bases built by named constructors, no `@` or
debug calls, the five docblock criteria, the ADR and SPEC
references, the ADR sections, the runtime dependencies and the imports.
