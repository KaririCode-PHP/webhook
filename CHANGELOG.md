# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Security

- `AddressPolicy` refuses every IPv6 address outside 2000::/3, except NAT64 of a
  public IPv4 address. It permitted IPv4-translated addresses, such as
  `::ffff:0:127.0.0.1`, which reach a private network where a stateless
  IPv4/IPv6 translator runs, and unallocated ones, such as `4000::1`. A range
  that you allow stays allowed.

### Dependencies

- Accept published Exception 3.x alongside the existing 2.x range.

### Changed

- Adopt the admitted KaririCode DevKit 1.14.0 and its first-party cognitive complexity checks (Specification 4.10.1, E-099), replacing the abandoned external rule. CI PHAR pins and the tool lock are updated; the analysis scope and complexity limits are unchanged.
- `composer security` also runs the new `fail-closed` test group: forged
  signatures, internal addresses, hostile URLs and answers, bad certificates and
  TLS 1.1.
- `composer.json` declares the error code range, WH 4100–4199.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101). *Limits* says that the address
  guard belongs to `StreamSender` and that a message may arrive twice.
- The docblock of `Sender` says that a sender of your own gets an unchecked URL
  and must refuse internal addresses itself.

## [3.0.1] — 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [3.0.0] — 2026-12-18

Conformance with KaririCode Specification 4.8.1: one final class per
failure and one named constructor per rule (ADR-008). Codes, families and
messages keep their meaning, except for data JSON cannot encode.

### Changed

- **Breaking:** each `WebhookCode` case has its own final class, whose
  private constructor fixes the code: 27 classes replace the shared
  `InvalidMessageException` (4100–4105), `WebhookConfigurationException`
  (4120–4128), `VerificationFailedException` (4140–4145),
  `ConnectionFailedException` (4161–4164) and `HttpProtocolException`
  (4166–4167), which become interfaces of `WebhookException`, so a `catch`
  of them keeps working. The five classes with one code no longer take it
  in their constructor. The README maps every code to its class and named
  constructors.
- **Breaking:** no named constructor takes a part of its message:
  `invalidUrl($rule)`, `invalidPayload($rule)`, `invalidSchedule($rule)`,
  `invalidData($reason)` and `malformed($part)` split into one named
  constructor per rule, such as `InvalidUrlException::notHttps()`.
- **Breaking:** data JSON cannot encode raises
  `InvalidDataException::notEncodable()`, whose message no longer repeats
  the encoder's: the `JsonException` is the previous exception (E-047).
- What varies is typed data on the failure: `$header`, `$limit`,
  `$minimum`, `$maximum`, `$attempts`, `$tolerance`, `$error`.
- Tests carry `#[Test]` and no `test` prefix (§19.8); `ExceptionShapeTest`
  and `TestNamesTest` check §8.4 and §19.8.

### Added

- Devkit 1.9.0 in CI, pinned by its SHA-256.

## [2.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 1.x | 2.0 |
  |---|---|
  | `KaririCode\Webhook\Delivery\` | `KaririCode\Webhook\Core\Delivery\` |
  | `KaririCode\Webhook\Network\` | `KaririCode\Webhook\Core\Network\` |

- The tests mirror the new folders.
- The lock moves to kariricode/exception 2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31 on every run; the §30 rule moves out of
  `SpecConformanceTest` into `NamedArgumentsTest.php`, where every package
  keeps it.

## [1.0.1] — 2026-12-16

### Fixed

- Every method call, static call and `new` with three or more arguments
  names them, as Specification 4.6.0 §30 asks: 27 calls in the dispatcher,
  the sender, the verifier, the message, the endpoint URL, the delivery
  result and two exceptions. No behaviour changes.
- `SpecConformanceTest` checks the rule over `src/`, with the PHP parser
  the toolchain installs.

## [1.0.0] — 2026-12-16

First release, on the Standard Webhooks contract.

### Added

- `WebhookMessage`: an event with an id, a type, a time and data, its JSON
  payload encoded once and sent byte for byte on every attempt; `create()`
  draws an id, `fromPayload()` reads a stored or received payload back.
- `Secret`: `whsec_` keys of 24 to 64 bytes, generated from the CSPRNG,
  hidden from dumps, stack traces and serialization; v1 signatures with
  HMAC-SHA256.
- `Signer`: the headers `webhook-id`, `webhook-timestamp` and
  `webhook-signature`, one signature per secret, for rotation.
- `Verifier` and `VerifiedWebhook`: the three headers, a tolerance of 300
  seconds by default, v1 signatures compared in constant time; the
  reference test vector verifies.
- `Delivery\StreamSender`: HTTPS only, the host resolved once and every
  address checked by `Network\AddressPolicy`, the connection to a checked
  address with TLS verified against the host name, no redirects, one
  deadline of 15 seconds by default, response heads only.
- `Delivery\Dispatcher`, `DeliveryResult`, `Outcome` and `RetrySchedule`:
  one attempt and what to do next, on the Standard Webhooks example
  schedule of 10 attempts over about 75 hours with jitter, 410 Gone,
  throttling on 429, 502 and 504, and Retry-After.
- `Exception\WebhookCode` and ten exceptions on the family bases of
  kariricode/exception, block 4100–4199 under the prefix WH.

[2.0.0]: https://github.com/KaririCode-PHP/webhook/compare/v1.0.1...v2.0.0
[1.0.1]: https://github.com/KaririCode-PHP/webhook/releases/tag/v1.0.1
[1.0.0]: https://github.com/KaririCode-PHP/webhook/releases/tag/v1.0.0
