# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 3.x | yes |
| < 3.0 | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/webhook/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Threat model

The package runs on both ends of a webhook: in a sender that posts to URLs
its customers gave it, and in a receiver whose URL anyone can post to. It
defends these things:

| Threat | Defence |
|---|---|
| A forged request reaches the receiver's handler (CWE-345) | the request must carry a v1 signature of its id, time and exact body under the endpoint's secret (WH_4140–4145) |
| A captured request is posted again later (CWE-294) | a timestamp more than the tolerance, 5 minutes by default, from the receiver's clock is refused (WH_4142, WH_4143); within it, the id lets the application drop what it already handled |
| A timing attack recovers a signature byte by byte (CWE-208) | candidates are compared with `hash_equals()`, in constant time |
| Two different messages sign the same bytes | an id may not contain the dot that separates the parts of the signed content (WH_4100, WH_4141) |
| A customer's URL points the sender at its own network: loopback, private ranges, the cloud's metadata service (CWE-918) | `https://` only; every address of the host must be public or in a range the application allows, checked before a connection opens (WH_4122, WH_4160) |
| A name resolves to a public address when checked and to a private one when used (DNS rebinding) | the host is resolved once, and the connection goes to the address that was checked, with TLS bound to the host name |
| A public endpoint redirects the sender inward | redirects are never followed; a 3xx is a failed attempt |
| An address written to slip past a check: `127.1`, `2130706433`, `0x7f.1`, `::ffff:127.0.0.1`, `::ffff:0:127.0.0.1`, NAT64 of a private address | names that end in a number are refused when the URL is parsed; IPv4-mapped, -compatible and -translated addresses are not public, nor is any IPv6 address outside 2000::/3; NAT64 addresses are judged by their IPv4 part |
| Someone on the path reads or changes a delivery, or poses as the endpoint (CWE-295, CWE-319) | TLS 1.2 or 1.3, the chain and the host name verified, with no option to turn it off; a private authority goes in `caFile` |
| A hostile endpoint holds the sender: silence, a slow answer, an endless head (CWE-400) | one deadline bounds the attempt, 15 seconds by default (WH_4165); at most 16 KiB of heads are read, and never the body (WH_4167) |
| Secrets end up in a log, a dump, a cache or a stack trace (CWE-532) | a `Secret` keeps its bytes in a `SensitiveParameterValue`, refuses serialization, and leaves only through `reveal()`; messages never carry a secret, a URL, a host or an address |
| Header injection into the request (CWE-113) | header names must be tokens and values one line of printable ASCII; the framing headers are the sender's (WH_4105) |

Out of scope, by design:

- Who may register an endpoint, and how many messages go to it: the
  application's (ASVS 5.0 V2.4.1 for anti-automation).
- The record of handled ids that stops a replay within the tolerance: the
  application's (ADR-003).
- Where secrets are kept: the application stores them in its secret store
  and passes them in (ASVS 5.0 V13.3.1).
- An egress proxy in front of the sender, which Standard Webhooks advises
  as a second layer: the application's network, or a `Sender` of its own.
- What the receiver does with the data once verified: it is input from a
  trusted sender, and is validated like any input.

## ASVS 5.0 requirement map

The package declares level 1; rows above it are listed because the package
exists for them. ASVS verifies applications, so each row names what the package
does and what stays with the application. The requirement text is
summarized here; the authoritative wording is in
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0), chapters
V1, V11, V12 and V13.

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.3.6 untrusted data is validated against an allowlist of protocols, domains, paths and ports before the application calls another service, against SSRF | 2 | allows only `https://`, a strict host and port; refuses every address that is not public unless its range is allowed; connects only to checked addresses; follows no redirect | keep the list of endpoints a customer registered, and name a private range only when webhooks go there | `EndpointUrlTest`, `AddressPolicyTest`, `StreamSenderTest::anyRefusedAddressOfTheNameStopsTheAttempt`, `HttpsDeliveryTest::anyAnswerIsReturnedAsItIs` |
| V11.2.3 cryptography offers at least 128 bits of security | 2 | secrets of 24 to 64 bytes (192 to 512 bits), 32 by default | — | `SecretTest::aSecretIsTwentyFourToSixtyFourBytes` |
| V11.2.4 cryptographic operations are constant-time, without short-circuit comparisons | 3 | compares signatures with `hash_equals()` | — | `VerifierTest` |
| V11.4.1 only approved hash functions are used, HMAC included | 1 | HMAC-SHA256 | — | `SecretTest::signsTheReferenceTestVector` |
| V11.5.1 random values come from a CSPRNG with at least 128 bits of entropy | 2 | `random_bytes()` for secrets (256 bits by default) and message ids (128 bits) | — | `SecretTest::generateDrawsThirtyTwoBytesByDefault`, `WebhookMessageTest::createDrawsARandomIdWhenNoneIsGiven` |
| V12.1.1 only TLS 1.2 and 1.3 are enabled | 1 | asks for TLS 1.2 or 1.3 on every connection | keep OpenSSL current | `HttpsDeliveryTest::postsTheRequestOverVerifiedTlsAndReadsTheStatus`, `HttpsDeliveryTest::anEndpointWithTls11AndNothingNewerFailsTheHandshake` |
| V12.3.1 outbound connections use TLS with no fallback to plain text | 2 | `https://` only, with no fallback | — | `EndpointUrlTest`, `HttpsDeliveryTest::anEndpointWithoutTlsFailsTheHandshake` |
| V12.3.2 TLS clients validate the server's certificate | 2 | verifies the chain and the host name on every connection, with no switch to turn it off | — | `HttpsDeliveryTest::aCertificateTheTrustStoreDoesNotKnowFailsTheHandshake`, `HttpsDeliveryTest::aCertificateForAnotherNameFailsTheHandshake` |
| V12.3.4 a private certificate is trusted only through its own authority | 2 | trusts a private authority only through `caFile` | pass the authority of the internal endpoints, not a bundle that trusts everything | `HttpsDeliveryTest::postsTheRequestOverVerifiedTlsAndReadsTheStatus` |
| V13.2.4 an allowlist defines the external resources the application may reach | 2 | guards the network ranges an endpoint may reach | keep the allowlist of endpoints itself: the URLs customers registered | `AddressPolicyTest` |
| V13.3.1 secrets are kept in a secrets manager, never in code or build artifacts | 2 | takes secrets as values and never logs or serializes them | store them in a secrets manager and pass them in | `SecretTest::theBytesStayOutOfDumps`, `SecretTest::aSecretCannotBeSerialized` |

## Supply chain

- Runtime dependencies: `kariricode/exception`, the family bases and the
  code table, which builds on `kariricode/contract` alone; `psr/clock`, an
  interface; and `ext-openssl`.
- `composer.lock` and `devkit.lock` are committed. `composer security`
  validates the manifest, audits the runtime lock and the toolchain lock
  (`.kcode/composer.lock`) for advisories, scans the tree for secrets and
  runs the fail-closed tests (alone: `kcode test --group=fail-closed`).
- `composer sbom` writes a CycloneDX document; CI keeps it as a build
  artifact.
- CI installs kcode with a verified checksum, pins every action by its full
  commit SHA and runs the dependency review on pull requests.
- Release tags are created and signed by the maintainer (Specification 4.11.0
  §32.2).
