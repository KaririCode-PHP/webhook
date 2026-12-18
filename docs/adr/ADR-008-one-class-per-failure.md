# ADR-008 — One Final Class per Failure

**Status:** Accepted; amends ADR-007 (the block, the families and the codes stay)
**Date:** 2026-12-18

## Context

ADR-007 put the 32 codes of block 4100–4199 on eleven exceptions: five of
them served several codes each, `WebhookConfigurationException` nine,
`InvalidMessageException` and `VerificationFailedException` six,
`ConnectionFailedException` four and `HttpProtocolException` two, and every
constructor took the code. Five named constructors carried part of their
message as text: `invalidData($reason)`, `invalidPayload($rule)`,
`invalidUrl($rule)`, `invalidSchedule($rule)` and `malformed($part)`; the
first wrote the message of the JSON encoder into the message.

KaririCode Specification 4.8.1 §8.4 asks for one final class per failure
whose private constructor fixes its code (E-073), one named constructor per
rule with no parameter that carries the text of the message (E-074), and
messages that never repeat a dependency's text (E-047).

## Decision

- Each `WebhookCode` case has one final class whose private constructor
  fixes it: 27 new classes for the codes of the five shared exceptions,
  beside the five that already had one code, whose constructors no longer
  take it either.
- Each rule has a named constructor in a fixed text:
  `InvalidUrlException::notHttps()`, `holdsCredentials()`,
  `malformedHost()`, `portOutOfRange()`, `tooLong($maximum)`;
  `InvalidPayloadException::notJson()`, `typeNotAString()`,
  `timestampNotADate()`; `MalformedResponseException::statusLine()`,
  `statusCode()`, `headerLine()`; `InvalidScheduleException::delayOutOfRange()`
  and `jitterOutOfRange()`; `InvalidDataException::notAnObject()` and
  `notEncodable()`, which keeps the encoder's failure as the previous
  exception instead of its text.
- What varies is typed data on the failure: `$header`, `$limit`,
  `$minimum`, `$maximum`, `$attempts`, `$tolerance`, `$error`.
- `InvalidMessageException`, `WebhookConfigurationException`,
  `VerificationFailedException`, `ConnectionFailedException` and
  `HttpProtocolException` stay as interfaces of `WebhookException`, so a
  `catch` of them keeps working.

## Consequences

- `catch` of the names of 2.x keeps working; the named constructors of 2.x
  and `new` do not. The README maps each code to its class.
- The message of data JSON cannot encode no longer says why; the previous
  exception does.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the shared classes and a constructor per code | a class fixes one code (E-073) |
| One class per rule | the code names the failure; its rules share its code and its data |
| Keep the rule texts and check them against a list | the caller would still write part of the message (E-074) |

## References

- KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074.
- ADR-007 (the block, the families and the codes).
