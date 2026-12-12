# Repository findings (AI skill library audit, 2026-12)

The audit that produced the skill library found the issues below. They are recorded for future work and were
**not** changed by that task. Items marked *verified* were re-checked in the code. Others come from the audit
and should be confirmed before acting on them. Remove an entry when it is resolved, and update the skill that
mentions it.

## Versions and release


## Build and assets


## Platforms


## Themes, particles, layouts


## PHP framework


## Tests and documentation

- *Verified:* `composer phpcs` reports about 5,000 errors and 2,200 warnings in existing code (themes,
  platform classes, tools). 2,027 are the file header order: the Dazzle Software header puts
  `declare(strict_types=1);` before the file docblock, which PSR-12 does not allow. Others are long lines,
  global theme functions and legacy names. Decide whether to keep the header (and exclude that sniff) before
  fixing the rest. (On Windows, phpcs crashed on the `platforms/*/*/src` junctions until they were excluded.)
