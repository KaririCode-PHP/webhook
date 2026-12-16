# ADR-005 — Outcomes and the Retry Schedule

**Status:** Accepted
**Date:** 2026-12-16

## Context

An endpoint is often down for minutes or hours: a deploy, an expired
certificate, a full disk. A sender that gives up at the first failure
loses events; one that retries at once, or on a fixed short interval,
hammers a broken endpoint and spends its retries before anyone can fix it.
Standard Webhooks counts only 2xx as success, a timeout or a reset as a
failure, a redirect as a failure, asks the sender to disable an endpoint
that answers 410 Gone, to throttle on 429, 502 and 504, and to respect
Retry-After; it recommends exponential backoff with random jitter over
several days, and gives an example schedule. A dispatcher that also kept
the queue would tie the package to one store.

## Decision

- `Dispatcher::deliver(message, endpoint, attempt)` makes one attempt and
  returns a `DeliveryResult`: the `Outcome`, the attempt, the status, the
  time of the next attempt and the failure, with its code. It throws only
  for an attempt the schedule does not have (WH_4127); a failure of the
  delivery is a result, not an exception.
- Each attempt is signed afresh with its own time and every secret of the
  endpoint (ADR-001), and sent with `content-type: application/json`.
- The answer decides the outcome:

  | Answer | Outcome | Failure |
  |---|---|---|
  | 2xx | `Delivered` | none |
  | 410 | `EndpointGone` | `EndpointGoneException` (WH_4182) |
  | 429, 502, 504 | `Throttled`, or `DeadLettered` after the last attempt | `EndpointThrottledException` (WH_4181) |
  | any other status | `Retry`, or `DeadLettered` after the last attempt | `DeliveryFailedException` (WH_4180) |
  | no answer: refused connection, TLS, timeout, lost connection, not HTTP | `Retry`, or `DeadLettered` after the last attempt | the exception of the sender |
  | a refused address | `DeadLettered` at once | `AddressRejectedException` (WH_4160) |

- `RetrySchedule` holds the delays between attempts. The default is the
  example of the specification: 5 seconds, 5 minutes, 30 minutes, 2, 5,
  10, 14, 20 and 24 hours, each after the failure before it, so 10
  attempts over about 75.5 hours. Each delay moves by up to 20% of itself
  either way, in whole seconds, drawn from a `Random\Randomizer`; a
  schedule may set its own delays (1 second to 7 days each) and jitter
  (0 to 50%), or no delay at all.
- Retry-After, as delay-seconds or an IMF-fixdate, lengthens the next
  delay up to the longest delay of the schedule; it never shortens it, and
  an unreadable one is ignored.
- The dispatcher keeps no state: the application stores the message, the
  attempt and `retryAt`, and calls `deliver()` again then.

## Consequences

- A queue worker reads its job, calls `deliver()`, and acts on the
  outcome with one `match`, as the README shows; the same code works with
  any queue or table.
- `Throttled` tells the application to send less to that endpoint, which
  only the application can do, since it sees every message to it.
- An endpoint that keeps failing is not disabled by the package; the
  specification's advice to notify the owner and disable it after days of
  failures belongs to the application's table of endpoints.
- A seeded randomizer makes the delays reproducible in tests.

## Alternatives Considered

- **Retries inside `deliver()`.** Rejected: a worker would sleep for hours,
  and a restart would lose the attempt.
- **Svix's shorter published schedule** (8 attempts over about 27 hours).
  Not the default: the specification's example spans more than three
  days, which gives an owner a weekend to fix an endpoint; an application
  that prefers the shorter one passes its delays.
- **Treat 4xx as final.** Rejected: the specification retries every
  failure but 410, and a 401 or a 404 is often a deploy in progress.

## References

- Standard Webhooks specification, "Delivery success and failure" and
  "Deliverability and reliability":
  https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
- Svix documentation, "Retry Schedule": https://docs.svix.com/retries
- RFC 9110 §10.2.3 (Retry-After), §5.6.7 (HTTP-date), §15.5.11 (410 Gone).
- RFC 6585 §4 (429 Too Many Requests).
