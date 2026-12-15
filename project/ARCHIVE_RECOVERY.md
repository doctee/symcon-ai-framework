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
   source separately. Preserve the native files as described below as well as
   the API export. Check recovery evidence offline. A separate test server is
   optional. If raw replay cannot reproduce the original aggregates, keep the
   hold until a viable recovery path has been reviewed. Record owner, holds,
   hashes, storage verification, test and recovery instructions. A dry run or a readable export alone is insufficient.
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

## Native archive files

Before changing a populated series, preserve all original monthly data files,
statistics and all five aggregate files from a consistent, read-only snapshot.
Retain the matching configuration, variable identity, Symcon version, capture
time and writer boundary in the private record. The original files preserve
historical peaks that a rebuild from compacted data may lose. Never replace
files under a running service. Neither file comparison nor a successful raw
import proves that a full instance will restart with those aggregates intact.

Use Python 3.9+ on private storage with restrictive permissions. For the
observed Symcon 10.0 numeric CSV layout, invoke the offline verifier with
`capture-native 10.0 FROZEN_DB API_BEFORE NEW_DIRECTORY`. FROZEN_DB is the
snapshot's db directory. API_BEFORE is the matching export described below.
The destination must be new and outside the input. Preserve incomplete runs
for review. A successful capture emits the SHA-256 of native.json and keeps
original relative paths under db. Copy the complete directory independently
and verify the returned bytes. Never put backups in served or runtime folders.

Add `version` (string), `native`, `nativeCopy` (both directory paths) and
`nativeSha256` to each before proof before pinning the plan. The checker
compares monthly counts and sizes with statistics, checks raw timestamp and
value sequences including ties, and matches aggregate timestamps, extrema,
their times and Avg against the API. Statistics may omit the open month at the cutoff. At most one
such file is accepted within the local calendar boundary, subject to the same
full API comparison. It verifies both copies against the
pinned manifest. This version-specific offline check assumes ascending numeric
rows, one per line. Stop for another layout, unavailable level or mismatch
and review the evidence separately. Do not edit the source or rebuild it to
make the check pass. A previously empty destination requires independent
absence evidence instead of fabricated files. Existing pinned plans remain
unchanged and need a new reviewed plan for a new operation.

A scheduled external backup should include the complete db snapshot and
matching configuration, retain consistent generations and verify reads at
the destination. Record the last successful generation and alert on missing
coverage or failed verification. A periodic copy may predate the change.
Reconcile all intervening writes before relying on it for a specific operation.

## Offline evidence check

Run from the private plan directory with Python 3.9+ and the absolute path to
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
