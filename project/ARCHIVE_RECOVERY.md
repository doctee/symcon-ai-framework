# Archive recovery workflow

This is the archive-specific part of the planned high-impact route in the
[change workflow](SYMCON_CHANGE_WORKFLOW.md), under RS-001.19 and RS-001.20.
It applies before the first historical write, including a partial deletion,
a migration into an occupied destination, a retention change or a rebuild.
Read-only monitoring can collect evidence but cannot authorize a change.

## Scope and holds

Inventory each archive and variable identity, owner, unit, consumers, logging,
counter options, rules, timezone, first and last times, validity, cutover and
open writes. Record the intended change, precise intervals and expected
differences per stage. Include surviving source rows and existing destinations.
The [Archive Control contract](https://www.symcon.de/de/llms/modules/archive-control.md)
takes a variable ID for reaggregation. A narrow edit can expose its full history.

Maintain a private register by archive and variable ID, including valid rows.
Before importing history or replacing a source, record a hold on the affected
destination for subsequent rebuilds. Record reason, evidence, owner and review
date. Flag manual fills, conversions, earlier aggregates, corrections and
non-reproducible peaks. Missing provenance, disabled logging, orphaned identities,
unresolved retention effects or unclear status require review. No expiry by age,
name change, ID reuse, valid flag or successful backup. A hold permits inspection
and preservation. Release requires a separate documented operator decision for
the exact identity and scope, recovery proof and retained decision history.
Re-read the register and target identity immediately before execution. Release
does not authorize an operation. Retain the hold after any one-off exception.

## Evidence sequence

1. Preserve configuration and acquire the agreed writer boundary. Freeze a common
   inclusive cutoff, account for late arrivals, active periods, clock changes and
   the next retention run. Capture the full accessible raw history and hour, day,
   week, month and year streams from their own earliest timestamps. Preserve
   duplicates, order, extrema, timestamps and precision. Check pagination
   boundaries. An API error, unavailable level or truncated page is not empty data.
2. Keep a second verified copy in an independent failure domain under the
   [storage contract](../standards/ARTIFACT_STORAGE_STANDARDS.md). Re-read the
   source separately. Exercise recovery away from production. If raw replay
   cannot reproduce the original aggregates, prove an appropriate native restore
   or stop. Record owner, holds, hashes, storage verification, test and recovery
   instructions. A dry run or a readable export alone is insufficient.
3. Pin the reviewed plan and policy, verify the baseline, obtain explicit execution
   approval and recheck locks, configuration and tail. Do one approved step at
   a time. Compare an independent capture immediately after the edit, after
   confirmed rebuild completion and after effective retention. Capture each
   checkpoint even for a skipped phase and document why unchanged. Never infer
   completion from a successful start. Account for each retained time/value,
   duplicate, boundary, counter delta, peak and downstream total. Reconcile
   new readings separately. Stop on drift or unexpected loss before another
   change. Preserve evidence and resolve an ambiguous write before any retry.
4. Retain the original and recovery copies until separate closure. Do not repair
   automatically, relax retention or delete evidence on a successful check.

## Offline evidence check

Run from the private plan directory with Python 3 and the absolute path to
`tools/archive/verify.py`. Use `inspect DIRECTORY` to validate a snapshot and
reconstruct its streams in disposable SQLite. This tests readability only.
Run `before PLAN SHA256`, then `changed`, `rebuilt` and `retained` with the
same independently pinned plan hash. Each command checks all preceding stages.
A nonzero exit blocks progression. Use the checker for compatible exports or
provide equivalent independently reviewed evidence for other formats. Never
populate expected differences from the observed result to make a run pass.

The private plan contains the path `policy`, its `policyHash` and a nonempty
`series` list. Policy JSON maps decimal archive keys to objects mapping held
variable keys to reasons. Export from the current authoritative register.
Each series uses integer `archive` and `id`, status `reviewed`, evidence references
`decision`, `recoveryTest`, `independentStorage`, `cutover` and four stage objects.
Each stage names a distinct `capture` directory. The first includes the
`inspect` summary hash as `sha256`, a byte-preserved `copy` directory and a fresh
`reread` directory. Later stages include a `reason` and an `expected` object.
Omitted summary fields must stay identical to the previous stage. For changed
fields use the entire independently predicted field, including count, endpoints
and ordered stream digest. Keep the original manifest and blocks immutable.

Each directory contains `manifest.json` with archive, path, inclusive end,
verification time (verified), before (Archive Control metadata) and levels.
Each level (raw, hour, day, week, month, year) declares count, first and last
(null for empty), and parts in newest-first order mapping level-N.json.gz
to SHA-256 of uncompressed JSON rows. Use an explicit empty array block for
a genuinely empty level. Preserve query-relative raw Duration on disk but
exclude it from equivalence. See the [synthetic test](../tools/archive/test_verify.py).

The checker cannot establish that the inventory is exhaustive, a reference
is truthful, media are independent, a writer is paused or a native restore
works. The operator must verify those facts and review the predicted
differences before pinning. The tool has no Symcon connection or write path.
