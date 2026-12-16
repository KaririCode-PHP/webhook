# ADR-002 — A Message Encoded Once

**Status:** Accepted
**Date:** 2026-12-16

## Context

The signature covers the body byte for byte, and a delivery may be tried
ten times over three days, perhaps by another process that read the
message back from storage. If the body were encoded again for each
attempt, a change of key order, of float formatting or of escaping between
two encodings would change the bytes: harmless for the receiver's JSON
parser, fatal for the receiver's signature check. Standard Webhooks
recommends a JSON payload of three fields, `type` (dot-delimited,
hierarchical), `timestamp` (ISO 8601) and `data`, kept small, usually under
20 KB, with a link for large content. The id must be the same on every
attempt, since receivers use it to drop duplicates.

## Decision

- `WebhookMessage` holds the id, the type, the time of the event, the data
  and the payload. The payload is encoded when the message is built and
  never again: `{"type":…,"timestamp":…,"data":{…}}`, in that order, with
  the time in UTC as `2026-12-16T12:00:00.250000Z`, slashes and Unicode
  unescaped, and zero fractions kept (`10.0`).
- `create()` builds a message for a new event; without an id it draws
  `msg_` and 32 hex digits from 16 random bytes. `fromPayload()` reads
  back a payload a sender built, keeping its bytes: the payload of a stored
  attempt, or the body of a verified webhook.
- The rules: the id is 1 to 256 printable ASCII characters without the
  space or the dot (ADR-001); the type is 1 to 128 characters of
  dot-separated segments of letters, digits, `_` and `-`; the data is a
  JSON object, so an array with keys, and JSON must be able to encode it;
  the payload is at most 1 MiB. Each rule has its code (WH_4100–4104).
- `fromPayload()` accepts any object with a valid type, an RFC 3339 date-time
  for a calendar date that exists, and an object as data; other fields are
  kept in the bytes and ignored.

## Consequences

- An application stores `$message->id` and `$message->payload` and sends
  exactly that on every attempt, whatever process makes it.
- The data of a message read back is an array: JSON objects become arrays,
  and keys that look like integers become integers, as PHP's `json_decode`
  does. The payload stays the source of truth.
- The 1 MiB cap stops a runaway payload before it is signed and sent; it
  is far above the guidance, so a sender that is merely large still works.

## Alternatives Considered

- **Encode on each attempt.** Rejected for the reason above.
- **Accept any JSON value as data.** Rejected: the specification shows an
  object, receivers index into it, and a list or a scalar at the top of
  `data` is almost always a bug of the sender.
- **No size limit, or 20 KB.** Rejected: no limit lets one bad event fill
  a queue and a receiver; 20 KB is guidance, not a rule of the contract.

## References

- Standard Webhooks specification, "Payload structure" and "Payload size":
  https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
- RFC 8259 — The JavaScript Object Notation (JSON) Data Interchange Format.
- RFC 3339 — Date and Time on the Internet: Timestamps.
- ADR-001 (why the id has no dot).
