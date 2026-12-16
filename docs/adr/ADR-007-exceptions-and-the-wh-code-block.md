# ADR-007 — Exceptions and the WH Code Block

**Status:** Accepted
**Date:** 2026-12-16

## Context

Failures of this package reach logs, queue workers and HTTP handlers that
must decide what to do: answer 401, try again later, fix a setting, stop.
kariricode/exception gives every package family bases, whose type says
whether a retry can help, and a registry of code blocks, CODE-BLOCKS.md,
where each package claims a block and a prefix before its first coded
release (registry rule 3). Specification E-047 keeps personal data and
secrets out of messages. A webhook URL often carries a token in its query,
and a received header is attacker-controlled text.

## Decision

- The package throws codes of block 4100–4199 under the prefix WH, which
  kariricode/exception 2.1.3 registers for it. `WebhookCode` is the code
  table, laid out by area:

  | Range | Area |
  |---|---|
  | 4100–4119 | a message and its request: id, type, data, size, a payload read back, a request header |
  | 4120–4139 | the configuration: secrets, the endpoint URL, ranges, timeout, tolerance, schedule, attempt, CA file |
  | 4140–4159 | verification: headers, the timestamp, signatures |
  | 4160–4179 | the HTTP exchange: a refused address, the name, the connection, TLS, the deadline, the response head |
  | 4180–4199 | the endpoint's answer: an unsuccessful status, a request to slow down, an endpoint gone |

- Every exception implements the marker `WebhookException`, is final, is
  built only through named constructors, and extends the base of its
  family:

  | Exception | Family | Retry helps |
  |---|---|---|
  | `InvalidMessageException` | Validation | no, the value must change |
  | `WebhookConfigurationException` | Configuration | no, the setting must change |
  | `VerificationFailedException` | Unauthenticated | no, the request is refused |
  | `AddressRejectedException` | PermissionDenied | no, the endpoint or the policy must change |
  | `ConnectionFailedException` | Runtime | yes |
  | `DeliveryTimeoutException` | DeadlineExceeded | yes |
  | `HttpProtocolException` | Protocol | yes, as a failed attempt |
  | `DeliveryFailedException` | Runtime | yes |
  | `EndpointThrottledException` | ResourceExhausted | yes, later and slower |
  | `EndpointGoneException` | NotFound | no, the endpoint is gone |

- Messages name the rule, the setting or the header at fault and the
  limit that applies; they never hold a URL, a host, an address, a secret,
  a received value or the bytes of a response. The status of an answer is
  kept on `DeliveryFailedException::$status` and
  `EndpointThrottledException::$status`.

## Consequences

- `Category::of()` of kariricode/exception maps each failure to a
  protocol-neutral category, so an HTTP handler answers 401 for
  `VerificationFailedException` without knowing this package.
- A log line carries `[WH_41xx]` and nothing a customer typed.
- `CodeBlockRegistryTest` checks the block and the prefix against the
  registry installed with kariricode/exception, and that every code sits
  in a range of the table above.

## Alternatives Considered

- **One exception class with many codes.** Rejected: the family is what a
  caller catches to decide on a retry.
- **The URL or the address in the message.** Rejected: both may carry a
  token, and an address a caller chose to probe the network.

## References

- kariricode/exception CODE-BLOCKS.md:
  https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
- KaririCode Specification 4.6.0, E-047.
- ADR-004 and ADR-005 of this package.
