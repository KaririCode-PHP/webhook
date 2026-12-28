# QD-V4110-COMPLIANCE: kariricode/webhook

Quality record of version 3.1.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`1de340678`](https://github.com/KaririCode-PHP/webhook/commit/1de340678052072cc246e94f0588f3d1f2fa5185),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 91 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 166 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 61 files, 0 findings, 0 accepted | pass |
| Instruction counts | `kcode perf:cachegrind` | required on the request path or with a stated performance number (§13.4) | none declared: the README states no performance number, and a receiver verifies only on its webhook endpoint, while delivery runs in a worker (E-078) | not applicable |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 490 tests, 3,454 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.60% (500 of 502), domain 99.27% (272 of 274); branches: 92.73% (625 of 674), domain 90.87% (388 of 427) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 99%, 802 mutants, 7 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 31 tests, 318 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 219 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 62 run, 2 illustrative | pass |

## Reproduction

[CI run 52393570325](https://github.com/KaririCode-PHP/webhook/actions/runs/52393570325) ran every check above except coverage,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`1de340678052072cc246e94f0588f3d1f2fa5185`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier review compared the README, SECURITY.md, SPEC-001 and the decision records with the code, and its corrections are in place. This review read every change since then and the whole 3.1.0 section of the changelog: the version, the supported versions and the required kariricode/exception ^3.0 agree in all documents, and one sentence of the README that still named Exception 2.1.3 was corrected. |
| G3: a manual review for P0 issues | Accepted, no P0 | Earlier reviews found no critical defect; the last one compared the address policy with the IANA registries over 2.7 million addresses and found no difference. No code under src/ has changed since then. This review found no use of the exception classes that Exception 3.0 replaced, tried 40 special addresses and malformed values on the policy again, and ran the 219 fail-closed tests and the 53 exception tests with Exception 3.0.1: all passed. |
| G4: the declared levels have evidence | Accepted | Earlier reviews checked rows of the ASVS 5.0 level 1 map against the code and the tests they name, and asked for a test that shows the refusal of TLS 1.1, which is there. Neither the map nor the code has changed since. This review ran the 31 conformance tests, which check the ARFA 1.3 level 1 rules and the declarations in composer.json: all passed. |

The decision covers the commits after that revision as well: they add one correction of documents in the reviewer's own words and this record,
and change nothing else.

This review did not repeat the complete test suite, static analysis or mutation testing, and no webhook was sent over a real IPv6 network. The address guard belongs to StreamSender: a sender of your own must refuse internal addresses itself. A refused address is given up at once, without a retry, even when a wrong DNS answer caused it. A receiver can get the same message more than once, so drop repeats by the webhook-id.
