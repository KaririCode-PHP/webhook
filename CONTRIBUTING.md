# Contributing

## Gates

```bash
composer install     # from composer.lock: kariricode/exception, contract, psr/clock
kcode init           # install the toolchain pinned in devkit.php into .kcode/
composer check       # cs-check, phpstan (max), psalm (1), complexity, perf-audit, the suites, mutation
composer security    # audit of the runtime and the toolchain, secret scan, fail-closed tests
composer sbom        # CycloneDX 1.5 SBOM
kcode assure --profile=fast   # while working: style, analysis, complexity, loop audit
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) installs the tools and runs this repository's configs. Install once, on PHP 8.4, the release that `.github/workflows/ci.yml` pins by version and SHA-256. Mutation testing needs pcov or Xdebug. `kcode assure --plan` prints the controls `devkit.php` selects for `kcode assure`. The integration suite starts `tests/Support/https-server.php` in a child process and makes a self-signed certificate for each run, so it needs `proc_open`, `ext-openssl` and a loopback interface.

## Code rules (KaririCode Specification 4.11.0)

- **Files.** `declare(strict_types=1)`, one type per file, PSR-4, PER Coding Style.
- **Type docblocks.** Each states the domain role, its preconditions, thread-safety and side effects, a usage example, references and an `@see` link (§17), and one tier of §32.3; an `@api` signature exposes no `@internal` type. The conformance suite checks the markers.
- **Prohibited.** Zero-argument getters, setters, `toArray()`/`fromArray()`, magic methods, static state, inheritance other than an exception's family base, error suppression with `@`.
- **Immutability.** Every class is final and readonly, but the exceptions; state lives in the application (ADR-005).
- **The wire contract.** The signed content, the header names and the payload format follow Standard Webhooks; a change that breaks the reference test vector is a defect (ADR-001, ADR-002).
- **The guard.** No option may turn off TLS verification, follow a redirect, or connect to an address the policy did not check; a new way to reach an address goes through `AddressPolicy` (ADR-004).
- **Exceptions.** Thrown only through named constructors, with a code of `WebhookCode`; a new code takes the next free number of its range (ADR-007). A message never carries a URL, a host, an address, a secret or a received value.
- **Complexity.** Cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4 (§13). `tools/complexity-baseline.json` lists accepted breaches with their reasons; it may only shrink.
- **Tests.** Every bug fix ships with a test that fails without it. Tests stay off the internet: the integration suite talks to its own server on loopback, and the resolver of the tests is fixed.

## Decisions and releases

- **ADRs** go in `docs/adr/` with Status, Date, and the sections Context, Decision, Consequences, Alternatives Considered and References, in that order.
- **Commits** follow Conventional Commits.
- **Releases** follow Semantic Versioning. Tags should be signed (`git tag -s`).
