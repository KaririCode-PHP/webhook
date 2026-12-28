# KaririCode\Webhook — Documentation

Where each decision about `kariricode/webhook` is written down, and how to verify it. The package follows KaririCode Specification 4.11.0 and ARFA 1.3 level 1, implements the Standard Webhooks v1 contract, and sends over HTTPS (RFC 9110, RFC 9112) with TLS verified and a guard against server-side request forgery.

## Architecture

```text
   sender                                                    receiver
   ──────                                                    ────────
   WebhookMessage::create(type, data, time)   ADR-002        raw body + headers
       │ payload encoded once                                    │
       ▼                                                         ▼
   ┌───────────────────────────────────────┐            ┌──────────────────────────────┐
   │ Dispatcher::deliver()                 │  ADR-005   │ Verifier::verify()           │  ADR-003
   │   Signer: id · timestamp · v1,…  ─────┼── wire ───▶│   headers · tolerance · v1   │
   │   RetrySchedule · Outcome             │  ADR-001   │   hash_equals, every secret  │
   └──────────┬────────────────────────────┘            └──────────────┬───────────────┘
              │ Sender                                                  ▼
   ┌──────────▼────────────────────────────┐            VerifiedWebhook ─▶ message()
   │ StreamSender                          │  ADR-004
   │   EndpointUrl: https only, strict     │
   │   Resolver ─▶ AddressPolicy, all addresses checked
   │   tcp to a checked address · TLS 1.2+ · peer_name = host
   │   HttpStream: POST · 1xx skipped · ≤ 16 KiB of heads · one deadline
   └───────────────────────────────────────┘
   errors → WebhookException: one class per code on nine families, [WH_41xx]  (ADR-007, ADR-008)
   outcomes → delivered · retry · throttled · endpoint gone · dead-lettered  (ADR-005)
```

## Documents

| Document | Question it answers |
|---|---|
| [ADR-001](adr/ADR-001-the-standard-webhooks-v1-contract.md) | Which wire contract the package speaks, how a signature is made, what a secret is and how it rotates |
| [ADR-002](adr/ADR-002-a-message-encoded-once.md) | Why the payload is encoded once, and what an id, a type and the data may be |
| [ADR-003](adr/ADR-003-verification-before-anything-else.md) | What the verifier checks, in which order, and what it leaves to the application |
| [ADR-004](adr/ADR-004-sending-without-reaching-inward.md) | How the sender keeps a customer's URL from reaching the sender's network, and how an attempt is bounded |
| [ADR-005](adr/ADR-005-outcomes-and-the-retry-schedule.md) | Which outcome each answer leads to, and when the next attempt comes |
| [ADR-006](adr/ADR-006-scope-and-the-compatibility-promise.md) | What the package leaves out, and what a release may not change |
| [ADR-007](adr/ADR-007-exceptions-and-the-wh-code-block.md) | Which family each exception belongs to, and how the WH block is laid out |
| [ADR-008](adr/ADR-008-one-class-per-failure.md) | Why each code has its own final class and each rule its own named constructor, and which names a catch keeps |
| [SPEC-001](spec/SPEC-001-webhook.md) | Normative behaviour: the types, the wire contract, the message, verification, sending, outcomes |
| [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) | Gate results of 3.1.0 against Specification 4.11.0 |
| [QD-V480](quality/QD-V480-COMPLIANCE.md) | Specification 4.8.1 gate evidence, with its status |
| [QD-V460](quality/QD-V460-COMPLIANCE.md) | Specification 4.6.0 gate evidence, with its status |
| [SECURITY](../SECURITY.md) | How to report a vulnerability; the threat model and the ASVS map |

## ARFA 1.3 — declared level 1

| Principle | Status | Evidence |
|---|---|---|
| P1 Immutable State | met | every class but the exceptions is `final readonly`; the dispatcher, the sender and the verifier keep no state between calls, as SpecConformanceTest checks |
| P2 Reactive Flow | level 2 | not in this package: an attempt is one blocking exchange; a queue around `Dispatcher` makes delivery asynchronous |
| P3 Adaptive Context | level 2 | not in this package |
| P4 Protocol Agnosticism | met | the message, the signer and the verifier know no transport; HTTPS lives behind `Sender`, and another transport implements it |
| P5 Continuous Observability | not applicable | recommended at level 1; the package exports no telemetry, but every result carries its outcome, status and coded failure for the application to record |

## Layout

```text
kariricode-webhook/
├── src/
│   ├── WebhookMessage.php, Secret.php, Signer.php, Verifier.php, VerifiedWebhook.php, SystemClock.php
│   ├── Core/
│   │   ├── Delivery/     Dispatcher, DeliveryResult, Outcome, RetrySchedule, Endpoint, EndpointUrl,
│   │   │                 Sender, StreamSender, WebhookRequest, WebhookResponse, HttpStream, Deadline
│   │   └── Network/      AddressPolicy, AddressRange, Resolver, SystemResolver
│   └── Exception/        WebhookCode, WebhookException, five interfaces and 32 exceptions
├── tests/
│   ├── Unit/             one test class per part; the exchange over socket pairs; the dispatcher against scripted answers
│   ├── Integration/      the sender against a PHP HTTPS server in a child process, well and badly behaved
│   ├── Conformance/      the Specification rules over src/, §30, §31 and the code block registry
│   └── Support/          the test server, its certificate, a scripted sender, a fixed resolver and clock
└── docs/                 ADRs, SPEC-001, the quality record
```
