# ADR-006 — Scope and the Compatibility Promise

**Status:** Accepted
**Date:** 2026-12-16

## Context

A webhook platform has many parts: the signature, the delivery, retries,
a store of messages, endpoints and their subscriptions, a portal where
customers manage them, metrics, replays. A first release that takes them
all on freezes too much too early. KaririCode Specification 4.6.0 §32.3
asks each public type to carry one tier (`@api`, `@experimental`,
`@internal`) and the README to say what a version number promises, and
§17.4 asks for the limits, each with the record that tracks it.

## Decision

- 1.0.0 holds the wire contract and the secrets (ADR-001), the message
  (ADR-002), the verifier (ADR-003), the guarded sender (ADR-004), and the
  dispatcher with its outcomes and schedule (ADR-005).
- Left out, each with where it belongs:
  - the asymmetric v2a scheme: a later minor release (ADR-001);
  - storing messages and scheduling attempts: the application's queue or
    table, such as kariricode/queue, around `Dispatcher`;
  - endpoints, subscriptions and filters by event type, disabling an
    endpoint: the application;
  - a record of the ids a receiver handled: the application (ADR-003);
  - proxies, connection pools, HTTP/2: a `Sender` of the application
    (ADR-004);
  - metrics and logs: the application, from `DeliveryResult`, whose
    failure carries a code.
- The runtime depends on `ext-openssl`, `kariricode/exception` and
  `psr/clock` only; no other KaririCode package, no PSR but the clock.
- 30 types are `@api`; `SystemClock`, `Deadline`, `HttpStream` and
  `AddressRange` are `@internal`. No type is `@experimental`.
- Within 1.x, a release does not remove or rename an `@api` type, a public
  method, a public property, a constant or an enum case, does not change
  a signature in a way that breaks a caller, and does not change the wire
  format, the codes of `WebhookCode`, or the outcome an answer leads to.
  It may change message texts, the delays the jitter draws, the
  `User-Agent` text and `@internal` types.

## Consequences

- Applications can build the rest of a webhook platform on a contract
  that will not move under them within 1.x.
- A 1.x release may add a type, a method, a code at the next free number
  of its range, or a new outcome only through a new method, never by
  changing what an existing answer leads to.
- `SpecConformanceTest` checks the tiers, that no `@api` signature exposes
  an `@internal` type, and the imports.

## Alternatives Considered

- **A full webhook service in the package.** Rejected: storage, a portal
  and metrics are the application's, and differ from one to the next.
- **Everything `@internal` but the dispatcher and the verifier.**
  Rejected: an application that needs its own sender, resolver or clock
  must be able to implement the interfaces and build the values.

## References

- KaririCode Specification 4.6.0 §17.4 (limits) and §32.3 (tiers).
- Semantic Versioning 2.0.0: https://semver.org/
- Standard Webhooks specification:
  https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
