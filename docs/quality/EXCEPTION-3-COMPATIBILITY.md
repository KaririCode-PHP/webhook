# Exception 3 compatibility

Historical record. From 3.1.0 on, the package requires `kariricode/exception` ^3.0 only.

> This record was written while the change was prepared, on the revisions and versions it names.
> It is history: version 3.1.0 carries the change, and [QD-V4110-COMPLIANCE](QD-V4110-COMPLIANCE.md) holds the
> gates and the decisions of that release.

The dependency range now accepts published Exception 3.x alongside the
existing 2.x range. The exact manifest conformance assertion follows the
new range. No runtime source or benchmark is changed. The committed lock
keeps Contract 2.16.0 and Exception 2.1.10; Composer 2.11.4 regenerated its
metadata. A separate actual installation resolved Contract 2.17.3 and
Exception 3.0.0; the original dependency versions were restored afterward.

Both installations passed 481 tests / 3,438 assertions (PHP 8.4.29),
PHPStan maximum, Psalm level 1 and documentation examples (five executable,
two illustrative). The alternative locked dependency audit passed.
No instruction lane is declared under the prior E-078 disposition;
no new baseline was introduced.

DevKit 1.14.2 PHAR SHA-256:
e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637.
The local compatibility result is not independent admission. Fresh CI,
security and remaining admission evidence are required.
