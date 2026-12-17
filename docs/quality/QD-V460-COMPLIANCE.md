# QD-V460-COMPLIANCE: kariricode/webhook

Quality record against KaririCode Specification 4.6.0 (§29.4), written from
measured runs: the CI run of `main` at `261a6510d6ba18e34d5c454defdc73cab38af600`
(2026-12-17), [run 49969082811](https://github.com/KaririCode-PHP/webhook/actions/runs/49969082811), on PHP 8.4.28 with KaririCode Devkit
1.8.0 (`kcode.phar`, SHA-256
`ceb1ad0875cf3ddeea85d073d5339d8b768903a0b3b40a8b9b3ce059338d025d`) and the
tools locked in `devkit.lock`. The component version is 2.0.0, released
from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.6.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 62 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 130 methods within the §13 budgets of the Specification 4.6.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 34 file(s) in 34 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `kcode perf:cachegrind` | the declared benchmarks against their baseline | none declared: the README states no performance number | not applicable |
| Tests | `composer test` | every suite passes; failOn* set | 454 tests, 3159 assertions (unit, integration, conformance) | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 99%, mutation code coverage 100%, 7 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (8 passed, 0 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 7 examples: 5 passed, 0 failed, 2 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the complexity baseline
(`tools/complexity-baseline.json`) and the `perf:audit` baseline are empty.

The three escaped mutants change nothing the tests can observe without the
internet: one removes a cast of `inet_ntop()` on an address
`filter_var()` already validated, which always returns a string
(`EndpointUrl`); two touch the AAAA records of `SystemResolver`, which a
hermetic test cannot produce, since `dns_get_record()` reads DNS and not
the hosts file. The six mutants killed by a timeout loop forever or never
reach the deadline, which the suites detect.

## Lowest dependencies

`composer update --prefer-lowest` resolves kariricode/contract 2.14.1,
kariricode/exception 2.1.3 and psr/clock 1.0.0; the suites pass on them
(454 tests). CI repeats this on PHP 8.5.

## Interoperability and the network

The unit suite checks the test vector of the Standard Webhooks reference
libraries in both directions: `Secret` signs it, and `Verifier` accepts it
and refuses it with one digit of the body changed. The exchange is tested
over socket pairs: response heads well and badly formed, 1xx interim
heads, the 16 KiB limit, a peer that hangs up, a peer that stays silent.
The integration suite sends through a PHP HTTPS server in a child process,
with a certificate made for each run, and checks that the request arrives
as written and verifies on the server's side; that redirects are returned,
not followed; that a slow answer and a handshake that never ends each run
out the deadline; and that a server without TLS, an untrusted certificate,
a certificate for another name, a closed port, a hang-up, a reply that is
not HTTP and an over-long head each end in their own code. The address
guard is tested over 50 addresses of the special-purpose registries.

## Reproduction

CI repeats every row above on each push to `main` and on pull requests
([run 49969082811](https://github.com/KaririCode-PHP/webhook/actions/runs/49969082811)).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.
- Interoperability with other implementations over the network: the wire
  format is checked against the reference test vector, not against a
  running sender or receiver of another library.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
