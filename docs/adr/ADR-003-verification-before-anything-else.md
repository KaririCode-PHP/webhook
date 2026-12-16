# ADR-003 — Verification Before Anything Else

**Status:** Accepted
**Date:** 2026-12-16

## Context

An endpoint is a public URL. Anyone may post to it, and an attacker who
captured one genuine request may post it again later. The receiver must
decide, before it acts, whether the request is the sender's and recent.
Standard Webhooks asks the receiver to check that the timestamp is within
a tolerance of its clock and that one of the listed signatures matches,
with a comparison that takes constant time; its reference libraries use a
tolerance of five minutes, and skip list entries they do not understand.
Frameworks pass headers in different shapes: a name to a string, or a name
to a list of strings, as PSR-7 `getHeaders()` does, in any letter case.

## Decision

- `Verifier::verify(payload, headers)` checks, in this order: the three
  headers are present (WH_4140) and at most 8 KiB each, the id has the form
  of ADR-002 and the timestamp is a non-negative integer without a sign or
  a leading zero (WH_4141), the timestamp is within the tolerance
  (WH_4142, WH_4143), and one v1 signature matches one secret (WH_4144
  when there is no v1 entry, WH_4145 when none matches).
- The tolerance is 300 seconds by default, from 1 second to 1 hour; it is
  checked before the signature, as the reference libraries do.
- The signature header is split on spaces; an entry is the text before its
  first comma (the version) and the rest (the signature). Entries of
  another version, without a comma or empty are skipped, so a valid v1
  signature after them still counts. Each candidate is compared with
  `hash_equals()`.
- Header names match without regard to case; a value may be a string or a
  list, whose first string counts; the first spelling of a name wins.
- The verifier returns a `VerifiedWebhook`: the id, the time of the
  attempt and the raw payload. It does not parse the payload: a provider
  may sign the Standard Webhooks way and send a payload of its own.
  `VerifiedWebhook::message()` parses it when it is a Standard Webhooks
  message (ADR-002).
- The verifier keeps no state. Dropping a delivery that arrives twice, the
  sender's retry of a request whose answer it never saw, is the
  application's, by id.

## Consequences

- A forged request, a changed body and a request replayed after the
  tolerance all fail with a code, before the application reads the body.
- A request replayed within the tolerance passes the signature: only the
  application's record of handled ids stops it, which the README shows.
- The verifier reads the body exactly as it arrived; a framework that
  decodes and encodes it again breaks verification, which the README
  states.

## Alternatives Considered

- **Parse the payload in `verify()`.** Rejected: it would refuse providers
  whose payload differs from the standard one, though their signatures are
  valid.
- **A built-in store of seen ids.** Rejected: storage is the application's
  (a table with a unique index, a cache with the tolerance as its TTL);
  a store in the package would be one more thing to configure and to scale.
- **Strict parsing of the signature header.** Rejected: the reference
  libraries skip what they do not understand, and a future version of the
  contract may add entries.

## References

- Standard Webhooks specification, "Verifying signatures":
  https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
- Standard Webhooks reference PHP library (`TOLERANCE = 5 * 60`):
  https://github.com/standard-webhooks/standard-webhooks/tree/main/libraries/php
- OWASP ASVS 5.0 V11.2.4 (constant-time comparisons).
- PHP manual, `hash_equals()`.
