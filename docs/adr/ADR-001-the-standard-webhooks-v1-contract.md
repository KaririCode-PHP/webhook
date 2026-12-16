# ADR-001 — The Standard Webhooks v1 Contract

**Status:** Accepted
**Date:** 2026-12-16

## Context

A webhook crosses the open internet to a URL the sender was given. The
receiver needs to know that the request comes from the sender, that its
body was not changed, and that it is not an old request sent again. Each
provider used to invent its own scheme (a header name, a signed string, an
encoding), so every receiver wrote a verifier per provider. The Standard
Webhooks specification fixes one contract that both ends can implement
once: three headers, `webhook-id`, `webhook-timestamp` (Unix seconds) and
`webhook-signature`, a symmetric scheme and an asymmetric one, and a secret
format. Its reference libraries publish a test vector.

## Decision

- The package implements the symmetric scheme, v1: the signature is
  `v1,` followed by the base64 of HMAC-SHA256 over
  `{webhook-id}.{webhook-timestamp}.{payload}`, where the payload is the
  request body byte for byte.
- A secret is 24 to 64 random bytes, written `whsec_` and the base64 of
  the bytes, as the specification sets. `Secret::fromString()` also takes
  the base64 without the prefix, as some providers show it; anything that
  is not strict base64 of 24 to 64 bytes is refused (WH_4120).
  `Secret::generate()` draws 32 bytes from the CSPRNG of PHP by default.
- `webhook-signature` holds one v1 signature per secret, separated by
  spaces. The sender signs with every secret of an endpoint, so while a
  secret is rotated the receiver verifies with the old one or the new one,
  and the rotation has no gap.
- The bytes of a secret live in a `SensitiveParameterValue`: `var_dump()`,
  `print_r()`, `var_export()` and stack traces never show them, and
  `serialize()` refuses the object. `reveal()` is the one way out, named
  for what it does.
- The id must not contain a dot (ADR-002), so the signed content has one
  reading: without that rule, `a.1` at time `2` and `a` at time `1`
  followed by a payload starting with `2.` would sign the same bytes.

## Consequences

- A receiver of any Standard Webhooks provider verifies with this package,
  and a receiver built on the reference libraries verifies what this
  package sends: `SecretTest` and `VerifierTest` check the published test
  vector, and `SignerTest` checks the signed content.
- A secret is a key, not a password: it is stored by the sender to sign
  and shown once to the endpoint's owner, who stores it to verify.
- The asymmetric scheme (v2a: ed25519 over the SHA-256 of
  `endpoint_id.msg_id.timestamp.payload`) is not in 1.0.0. A receiver that
  meets only v2a signatures gets WH_4144, never a false success.

## Alternatives Considered

- **A scheme of our own, or Stripe's `t=…,v1=…` header.** Rejected: one
  contract per provider is the problem the specification solves, and its
  reference libraries exist in most languages.
- **v2a in 1.0.0.** Deferred: it needs ed25519 keys per sender, a stable
  endpoint id in the signed content and key distribution; HMAC covers the
  common case, and v2a can come in a minor release without changing v1.
- **Secrets as plain strings.** Rejected: a string ends up in a log or a
  dump the first time something fails; a type with no getter and a
  sensitive value does not.

## References

- Standard Webhooks specification, "Signature scheme", "Webhook headers"
  and "Verifying signatures":
  https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
- Standard Webhooks reference PHP library and its test vector:
  https://github.com/standard-webhooks/standard-webhooks/tree/main/libraries/php
- RFC 2104 — HMAC: Keyed-Hashing for Message Authentication.
- OWASP ASVS 5.0 V11.2.3, V11.4.1 and V11.5.1.
- PHP manual, `SensitiveParameterValue`.
