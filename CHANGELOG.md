# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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

[1.0.0]: https://github.com/KaririCode-PHP/webhook/releases/tag/v1.0.0
