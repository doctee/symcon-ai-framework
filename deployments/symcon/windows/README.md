# State-based IP-Symcon restart coordinator for Windows

> Historical deployment procedures, not the routine maintenance path.
> Do not use the installer, gateway, approval tools or restart coordinator
> to revive a retired channel. Preserve independent users of shared tools.
> Start with [route selection](../../../project/SYMCON_CHANGE_WORKFLOW.md).
> Existing locks, recovery duties and cleanup restrictions still apply.

For the optional, extraction-tested storage layout of the existing
MediaCarousel package starter, see
[bounded Windows producer adoption](../../../templates/artifacts/WINDOWS_PRODUCER_ADOPTION.md).
This does not change installed paths or authorize an operation.

`Invoke-SaefSymconRestart.ps1` performs the restart portion of a supervised
SAEF activation transaction. It must run from an elevated PowerShell process
outside the `IPSServer` service. Do not start it through an IP-Symcon script.

The coordinator does not use fixed restart delays. It waits, in order, for:

1. the Windows service state `Stopped`;
2. the Windows service state `Running`;
3. kernel runlevel `10103`; and
4. a kernel start time newer than the preflight value.

The supplied policy permits up to 180 seconds for each Windows service state
transition and up to 900 seconds for Symcon readiness. These are upper bounds:
the next step begins immediately when the required state is observed.

## Invocation

Use placeholders or private local variables for installation-specific paths.
Never add credentials or private paths to the repository.

First run the exact reviewed file in non-activating mode. This loads the script,
validates its policy and optional hashes, checks the running Windows service and
reads the current Symcon runlevel and kernel start time. It cannot reach a
service stop or bootstrap restoration:

```powershell
$credential = Get-Credential

& .\Invoke-SaefSymconRestart.ps1 `
    -PreflightOnly `
    -RpcUri 'http://127.0.0.1:3777/api/' `
    -Credential $credential `
    -StatusPath '<private-status-directory>\restart-status.json' `
    -ActiveBootstrapPath '<active-bootstrap-path>' `
    -ExpectedActiveBootstrapSha256 '<current-active-sha256>'

$LASTEXITCODE
Get-Content -Raw '<private-status-directory>\restart-status.json'
```

Exit code `0` with status phase `preflight`, outcome `passed` and
`restartAttempted: false` is required before an activation transaction may be
authorized.

For authenticated JSON-RPC, the credential must contain the Symcon license
email address and Remote Access password. The coordinator constructs an
explicit UTF-8 HTTP Basic header because Windows PowerShell does not reliably
select Basic authentication when only `Invoke-RestMethod -Credential` is used.
Special characters are encoded as part of the Basic header and must not be
URL-escaped by the operator.

For a later, separately authorized activation, omit `-PreflightOnly` and supply
the complete rollback set:

```powershell
$credential = Get-Credential

& .\Invoke-SaefSymconRestart.ps1 `
    -RpcUri 'http://127.0.0.1:3777/api/' `
    -Credential $credential `
    -StatusPath '<private-status-directory>\restart-status.json' `
    -ActiveBootstrapPath '<active-bootstrap-path>' `
    -ExpectedActiveBootstrapSha256 '<candidate-sha256>' `
    -RollbackBootstrapPath '<rollback-bootstrap-path>' `
    -ExpectedRollbackBootstrapSha256 '<rollback-sha256>'

$LASTEXITCODE
```

Omit all three rollback parameters only when rollback is deliberately not part
of the transaction. Supplying an incomplete rollback set fails preflight.

## Outcomes

| Exit code | Meaning |
| ---: | --- |
| `0` | Requested operation passed: either preflight-only or activation restart. |
| `10` | Preflight failed; no restart was requested. |
| `20` | Activation restart failed and no rollback was configured. |
| `30` | Activation failed, but bootstrap rollback and recovery succeeded. |
| `40` | Activation and rollback recovery both failed; manual recovery is required. |

The JSON status file is replaced atomically after every phase change. It holds
only state facts, timestamps and exception types. It deliberately excludes RPC
credentials, file paths and exception messages.

Runtime-health failures additionally expose one fixed diagnostic substage such
as `source_hash`, `execution` or `result_contract`. These bounded values locate
the rejected contract without returning source, function names, paths or error
messages.

The coordinator explicitly normalizes JSON arrays returned by Windows
PowerShell 5.1 before counting required functions. This avoids treating a
deserialized function list as one nested pipeline object while preserving the
byte-exact contract hash.

## Transaction boundary

The coordinator controls service restart, readiness verification and optional
bootstrap restoration. It does not stage a fileset, select private paths,
change MQTT configuration or authorize device actions. Candidate and rollback
hashes must come from the separately reviewed private activation record.

## Restricted deployment channel

The optional deployment channel adds an operating-system-neutral SSH boundary
around the coordinator. PowerShell remains a Windows-side implementation
detail. A client can use the same protocol from macOS or an SSH terminal on
iPhone and iPad.

The channel consists of:

- `SaefChildProcess.ps1`, the internal fixed-interpreter, hash-pinned,
  timeout- and output-bounded Windows Job Object launcher;
- `Invoke-SaefChildProcessWindowsQualification.ps1`, the protected
  PowerShell 5.1 process-lifecycle qualification;
- `Invoke-SaefDeploymentGateway.ps1`, the Windows forced-command dispatcher;
- `Invoke-SaefRuntimeMirror.ps1`, the bounded post-activation mirror
  coordinator;
- `SaefRuntimeSourceMirror.php`, the hash-pinned deployment-internal mirror
  reconciler;
- `SaefRuntimeHealthProbe.php`, the inert, hash-pinned Symcon compatibility
  sentinel executed around each activation restart;
- `Invoke-SaefScopeBoundApprovalRunner.ps1`, the fixed crash-aware one-click
  state machine for opted-in standalone targets;
- `Initialize-SaefScopeBoundApprovalProfile.ps1`, the guarded installer for an
  exact qualified runner, private secret, target policy and state root;
- `Invoke-SaefScopeBoundApprovalWindowsQualification.ps1`, the protected
  Windows PowerShell 5.1 qualification gate;
- `Initialize-SaefDeploymentChannel.ps1`, the one-time guarded Windows
  bootstrap;
- `deployment-channel-policy.example.json`, the public policy shape;
- `tools/build-symcon-deployment-package.php`, the deterministic package
  builder;
- `deployment-package-plan.example.json`, the private plan shape; and
- `saef-deploy`, the POSIX client for macOS and compatible mobile terminals.

The dispatcher recognizes exactly five commands:

| Command | Side effect |
| --- | --- |
| `probe` | Validates pinned policy, DPAPI credential, active bootstrap, service state and read-only Symcon RPC readiness. |
| `stage begin|chunk|commit ...` | Transfers one bounded ZIP as ordered fixed-size chunks and stages an inactive fileset only after full hash verification. |
| `preflight <deployment-id>` | Revalidates every file, bootstrap drift and Symcon readiness without activation. |
| `activate <deployment-id>` | Requires a fresh preflight, replaces one equal-length bootstrap token and invokes the restart coordinator with rollback. |
| `status <deployment-id>` | Returns the sanitized bounded status record. |

There is no command for arbitrary PowerShell, arbitrary paths, service names,
RPC endpoints or script execution. All paths, limits, the loopback RPC URI and
the hashes of the child-process, restart and mirror artifacts come from
`deployment-channel.local.json` on the Windows host. That local file is
excluded from Git.

### Secure child processes

Runtime PowerShell children are started only through the installed and
hash-pinned `SaefChildProcess.ps1` contract. It selects Windows PowerShell
5.1, quotes a bounded argument array without a shell, captures a bounded
combined output stream and terminates the assigned Job Object on timeout or
overflow. It removes inherited SAEF-prefixed environment entries and closes
redirected standard input before applying the explicit bounded environment.
Callers still validate each child's own status and independent postflight.

The scope-bound approval envelope is transferred to the runner as
`SAEF_APPROVAL_ENVELOPE`, then validated and cleared before any adapter or
reseal process starts. Existing direct recovery invocation remains temporarily
compatible, but gateway and qualification paths do not place the capability on
a process command line.

The deployment initializer's direct `sshd.exe -t` call is a narrow bootstrap
exception: the process contract is not installed yet, and neither executable
nor arguments come from a remote command. See
`project/SECURE_CHILD_PROCESS_EXECUTION.md` and ADR-0011.

### Optional SAEF helper source mirror

The channel can maintain one visible, non-authoritative Symcon script containing
the `helpers/` source closure of the successfully activated fileset. The
filesystem fileset remains authoritative. Domain runtime sources,
installation-specific reference indexes, private configuration and ObjectIDs
are not copied into this mirror.

The generated script uses `__halt_compiler()` before the byte-exact helper
payload, has no event or action binding and is never loaded by the runtime.
Creation uses the active fileset's `SAEF_EnsureScript()`. Both currently
deployable filesets therefore include that existing helper; the mirror does not
introduce another Ensure implementation or public API.

### Recommended Symcon placement

Framework-owned runtime objects should live below a dedicated `System/SAEF`
category. Place the runtime health probe and source mirror below its `Runtime`
child; reserve sibling `Diagnostics` and `Maintenance` categories for objects
with those explicit responsibilities. The mirror parent configured in the
deployment-channel policy and its pinned local state must always match this
live parent.

System-wide MQTT owners should live below `System/Messaging/MQTT`, separated
into `Discovery Exporter`, `Runtime` and `Diagnostics` where those
responsibilities exist. Move a self-owned exporter tree only as a complete,
ID-preserving unit. Broker transports, device adapters and device-specific MQTT
objects remain with their owning system or device unless a separate ownership
analysis justifies moving them.

Enable the mirror only through the private initializer input by supplying an
existing parent object ID:

```powershell
& .\Initialize-SaefDeploymentChannel.ps1 `
    -DeploymentUser '<private-deployment-user>' `
    -PublicKeyPath '<private-ed25519-public-key-path>' `
    -RpcCredential $credential `
    -RuntimeMirrorParentID <private-existing-parent-id>
```

The initializer only records and protects this local policy; it does not create
the script. Each deployment preflight validates the parent and any previously
pinned mirror ID without mutation. After a successful activation and restart,
the channel reconciles the mirror automatically and records its script ID and
hashes only in excluded local state. Identical content is a no-op, existing
presentation is preserved, and a failed content update restores the previous
mirror.

Mirror failure, including failure to start the pinned mirror coordinator, does
not invalidate a successfully restarted runtime. Such an activation returns
exit code `0` with outcome `activated_mirror_degraded`; when the coordinator
started, its separate mirror status record provides the bounded failure stage.
Operators can repair discoverability without rolling back healthy production
code. Initial creation and later updates are therefore Symcon mutations and
remain subject to the normal reviewed deployment activation gate.

`probe` invokes the existing restart coordinator strictly in preflight-only
mode. It writes a bounded local status record but cannot stop or restart a
service, change the bootstrap or activate a fileset. A `ready` response therefore
also proves that the DPAPI credential can be decrypted by the SSH execution
identity and that authenticated loopback RPC is operational.

### Runtime compatibility gate

Every deployment plan declares a sorted, unique and bounded list of global PHP
functions that must survive the activation. A dedicated Symcon script containing
the byte-exact `SaefRuntimeHealthProbe.php` source checks that contract in a
normal script context. The restart coordinator verifies the script object type
and source hash, runs the probe before activation, runs it again after the new
kernel reaches the ready runlevel, and repeats it after any rollback restart.

The fixed contract-byte limit carries the `/*NO_ID_CHECK*/` marker so Symcon
IntegrityCheck does not interpret the five-digit byte bound as an object ID.
The marker has no runtime effect and remains part of the probe's byte-exact,
hash-pinned source contract.

Runlevel readiness alone is not functional acceptance. If the post-restart
probe finds a missing function or rejects its contract, the restart coordinator
uses the existing byte-exact bootstrap rollback and does not report the
candidate runtime as activated. The probe has no event, action or device access;
it only validates function availability and returns counts plus a contract hash.

The probe script is created once through the existing `SAEF_EnsureScript()`
helper under an explicitly selected private parent. Its resulting private object
ID is supplied as `-RuntimeHealthProbeScriptID` when installing the channel.
The initializer never invents Symcon object creation logic.

### Package contract

For new POSIX-local builds, prefer the version 2
[private storage plan](../../../templates/artifacts/RUNTIME_PACKAGE_PLAN_V2.example.json)
and [its storage contract](../../../templates/artifacts/README.md#local-package-builders).
Existing `deployment-package-plan.example.json` is the version 1 compatibility
shape, not a migration instruction. The plan
references:

- one reviewed generated fileset;
- a byte-exact snapshot of the currently active bootstrap;
- equal-byte-length current and candidate bootstrap tokens;
- the exact candidate token
  `.saef-filesets/<targetDirectoryName>/bootstrap.php` relative to the Symcon
  scripts root;
- a non-empty `requiredRuntimeFunctions` compatibility contract; and
- a private configured storage root/owner/workstream (version 2), or an exact
  private ZIP output path (version 1).

Build the package from the repository root:

```console
php tools/build-symcon-deployment-package.php private/deployment-plan.local.json
```

The builder rejects symlinks, unsafe paths, ambiguous token replacement and an
existing output. It records every file size and SHA-256 value, stores archive
entries in sorted order with fixed metadata and prints only the deployment ID,
package hash, file count and package size.

Version 2 additionally returns the private run/record paths, retains an input
plan and lifecycle receipts outside the ZIP, and rejects an additional
`outputPath`. It never changes the deployment manifest version or archive bytes
for the same candidate. No existing Windows paths or policies are changed.

The gateway independently checks:

- the transmitted ZIP hash and compressed-size limit;
- the declared positive package byte count and one active upload at a time;
- ordered 4096-byte raw chunks transported as bounded Base64 command
  arguments, without general stdin, SFTP or filesystem access;
- automatic cleanup of expired upload state and full package hash verification
  before ZIP processing;
- exact archive membership, path safety and duplicate names;
- expanded size and file-count limits enforced again while each decompressed
  stream is read;
- a bounded persistent deployment count and total managed byte budget;
- every declared file size and SHA-256 value;
- immutable target and deployment identities;
- exact agreement between the candidate bootstrap token and the managed
  fileset destination;
- the complete staged directory before preflight and activation; and
- active and candidate bootstrap hashes around the exact token replacement.

Staging never selects the fileset, restarts Symcon or executes PHP.
`stage`, `preflight` and `activate` share a host-wide non-blocking mutex, so two
sessions cannot race package accounting, bootstrap validation or activation.
The default local policy permits at most 16 staged deployments and 512 MiB of
managed files. `-MaxDeploymentCount` may set a reviewed installation-specific
limit from 1 through the unchanged hard maximum of 64. Reaching either limit
fails closed and requires either deliberate local retention cleanup or a
separately reviewed bounded policy change; no remote delete operation exists.

### Standalone module packages

Channel version 8 also accepts deterministic packages built with
`tools/build-symcon-module-deployment-package.php`. This reuses the same
`stage`, `preflight`, `activate` and `status` protocol; the SSH client and
forced-command grammar do not gain a module-specific command.

New POSIX-local plans can use the same version 2 storage mode through the
[module package plan](../../../templates/artifacts/MODULE_PACKAGE_PLAN_V2.example.json).
The Windows channel still receives only the unchanged deterministic ZIP.

The generic gateway verifies the module `library.json` identity, canonical
package hash, complete `module/` inventory and the exact
`module-transaction.json` hash. It stages the candidate below the existing
managed root without selecting or loading it.

Module activation is available only when the protected server policy contains
one matching entry in `standaloneModuleTargets`. The entry binds a target ID
and adapter profile to a local PowerShell adapter and private adapter policy,
including both hashes. A client cannot provide any of those paths. An empty
target list disables standalone-module activation.

Create the private target input from `standalone-module-targets.example.json`
and pass it only to a separately authorized initializer preflight/install:

```powershell
& .\Initialize-SaefDeploymentChannel.ps1 `
    -PreflightOnly `
    -DeploymentUser '<private-deployment-user>' `
    -StandaloneModuleTargetsPath '<private-absolute-targets-path>'
```

The adapter contract and required transaction behavior are defined in
`project/STANDALONE_MODULE_DEPLOYMENT_CHANNEL.md`. In particular, the adapter,
not the generic gateway, must prove module ownership, quiescence,
configuration/state preservation, targeted Module Control reload and either
successful postflight or rollback. The framework never guesses a state
conversion.

**Runtime retention safety hold:** `Invoke-SaefDeploymentRetentionCleanup.ps1`
now rejects every `-Apply` request before backup or deletion. This is deliberate
containment, not a completed replacement retention engine. Existing installed
copies are not changed by a repository update; retire old approved hashes and
do not execute old plans or ad-hoc deletion blocks. Native regression tests are
in `tests/deployments/runtime-retention-safety.ps1`.

Retention cleanup must preserve the one-deployment-to-one-fileset invariant.
Create a private plan from `deployment-retention-plan.example.json` and run the
cleanup script without `-Apply` first. The preflight reads every retained
`deployment.json`, rejects missing, duplicate or cross-paired mappings, scans
runtime files for candidate-fileset references, simulates removal of the exact
pairs and writes a machine-readable status. It includes module sources and
retained filesets and rejects unreadable sources. A negative text search still
returns `review_required` with exit10 and `deletionEligible=false`: dynamic
paths, external callers and live source state are not proved by a disk scan.
Neither `staged`, failed activation, nor unchanged bootstrap/adapter metadata
proves that a fileset is unused. Script wrappers can load it directly.
Deployment-only or fileset-only cleanup is intentionally unsupported.
Standalone-module candidates are also rejected here. Their three-root state is
handled only by the separately hash-pinned
`Invoke-SaefStandaloneModuleCrossRootRetention.ps1` consumer described below.
That consumer is not a new gateway verb and receives no authority from this
generic cleanup command.

Before lifting this hold, require a fresh installation-bound live consumer
inventory (including non-ControlLight adapters), dependency closure with no
unresolved paths, exact protected deployment/fileset pairs, and writer exclusion.
Recheck source hashes and closure immediately before moving anything. Preserve
verified complete backups, quarantine rather than immediately delete, then
independently verify every protected consumer path and hash. Only a separately
approved later gate may purge quarantine after an agreed observation period.
Missing scope, stale evidence or unreadable inputs block the operation.
This applies equally to manually pasted cleanup commands; a successful
`relationsVerifiedAfter` metadata comparison is not a consumer postflight.

### Standalone-module cross-root retention

`Invoke-SaefStandaloneModuleCrossRootRetention.ps1` is the local-administrator
consumer for one exact standalone-module retention decision. Its read-only
`plan` operation correlates exactly one adapter transaction directory, channel
deployment-state directory and managed-fileset directory per logical
deployment. It rejects unknown, duplicate, unpaired, active, staged,
rollback-relevant, manual-recovery, young, approval-referenced and cross-target
artifacts.

The consumer is self-bound by path and SHA-256 in the protected channel policy.
Its `apply` operation requires the exact unexpired review plan and target
confirmation, reacquires locks in channel-before-adapter order, creates a
byte-exact protected backup, then moves the complete selected unit into
same-volume quarantine. Any failure restores the moved bytes and verifies the
original inventory; an unproved restoration ends in manual recovery and keeps
both backup and quarantine. There is no permanent-delete operation.

OwnTracks is the first enabled example. Its former adapter-only apply operation
now fails closed to prevent partial cleanup. MediaCarousel remains disabled.
Before installing or using the consumer, run the exact
`Invoke-SaefStandaloneModuleCrossRootRetentionWindowsQualification.ps1` bytes
in elevated Windows PowerShell 5.1 against synthetic temporary roots. Channel
installation, production plan, apply and later backup/quarantine cleanup are
separate approvals.

### Scope-bound one-click approval

`tools/deployment/ScopeBoundApproval.php` provides the platform-neutral proof
contract for presenting one exact reviewed deployment as **Jetzt anwenden**.
`tools/apply-approved-symcon-deployment.php` is the two-step POSIX controller,
and `Invoke-SaefScopeBoundApprovalRunner.ps1` is the Windows-side state
machine. The public
shape is shown in `deployment-approval-plan.example.json`; the OwnTracks
composition with active-identity reseal is shown in
`adapters/owntracks-position-map-approval-plan.example.json`. Both examples use
non-runnable placeholder identities.

The approval does not add a gateway verb. It binds plan, target, adapter,
ordered phases, starting identities, expiry, nonce, user and host with an HMAC
whose secret stays in private protected storage. A fixed runner must map only
the known phase names to installed, hash-pinned operations. Read-only preflight
still immediately precedes activation, target locks and checks remain in the
adapter, postflight remains independent and any potentially mutating failure
must prove byte-exact rollback or stop for manual recovery.

Canonical approval keys use the PHP `SORT_STRING` / Windows
`StringComparer.Ordinal` byte-order contract. Windows qualification reproduces
one fixed PHP-derived JSON and SHA-256 vector under `en-US`, `de-DE` and
`tr-TR`; `Sort-Object` must never feed canonical JSON, a plan hash or an HMAC.

Preparation stages the package, runs the normal read-only preflight and writes
the server-generated review plan to a new owner-only `*.local.json` file:

```console
php tools/apply-approved-symcon-deployment.php \
  --ssh-alias=<private-alias> \
  --package=<private-package.zip> \
  --prepare-plan=<review-plan.local.json>
```

After that plan has been reviewed, apply requires the exact confirmation and
does not stage again:

```console
php tools/apply-approved-symcon-deployment.php \
  --ssh-alias=<private-alias> \
  --package=<private-package.zip> \
  --plan=<review-plan.local.json> \
  --secret-record=<approval-secret.local.json> \
  --approver-identity=<private-identity> \
  --execution-host-identity=<private-host-identity> \
  --confirm="Jetzt anwenden"
```

Apply obtains a fresh server plan, requires canonical equality with the
reviewed plan, submits one short-lived proof and reads status independently.
The same envelope is delivered once more only when server inspection proves
that no activation mutation began. Replay after a claimed or terminal action,
drift and every uncertain mutation fail closed.

Before live use, the exact runner, OwnTracks adapter and reseal bytes need the
separate Windows PowerShell 5.1 gate documented in
`project/CHANNEL_V8_ONE_CLICK_WINDOWS_QUALIFICATION.md`. The profile installer
then copies only those qualified bytes, applies protected ACLs, records bounded
private policy and state, and updates only the existing target allowlist entry.
It does not restart OpenSSH or Symcon and has byte-exact rollback for replaced
files and ACLs. The deployment identity receives read/traverse access on the
approval and target roots, read-only access to secret/policy/evidence files and
full control only on its bounded state leaf, so directory permissions cannot
be used to replace the HMAC secret.

Allowlist changes, OpenSSH or Symcon restarts, provider contact, publication
and retention remain outside one-click approval. Cross-root backup/quarantine
is repository-implemented but remains unavailable until exact Windows
qualification and channel installation; permanent deletion is not implemented.
See `project/STANDALONE_MODULE_CROSS_ROOT_RETENTION.md`.

### OwnTracks Position Map pilot adapter

The first repository-only target profile is documented in
`case-studies/owntracks-position-map/82-channel-v8-deployment-adapter.md` and
implemented under `deployments/symcon/windows/adapters/`. Its public policy is
an intentionally non-runnable placeholder: private positive instance IDs,
configuration and active-package hashes, protected paths and the Module Control
binding must be supplied only in excluded local configuration.

The adapter composes the existing standalone package and status contract. It
adds no remote verb. It now exposes fixed `postflight`, `inspect` and
post-success `rollback` operations for the approval runner. Its
OwnTracks-specific boundary is exactly one pinned
module instance, five runtime lock files, zero active request leases, a fresh
format-2 authoritative-state snapshot, one targeted `MC_ReloadModule` per
activation/rollback direction and adapter-owned package/state retention.
Format changes fail closed. The legacy companion retention command keeps only
its read-only inventory path; its `apply` now fails closed. Operational
retention must use the three-root consumer above and remains a later
local-administrator gate.

Normal OwnTracks health remains exactly instance status `102`. An optional
private one-shot recovery block may bind one exact source package, deployment,
candidate package and `200`-to-`102` transition. It preserves the same
configuration, ownership, quiescence, state and rollback checks and is inert
after the active-package trust anchor is resealed. Recovery state is carried
through the existing fixed postflight, inspection and rollback operations; it
adds neither a gateway verb nor a general degraded-status allowance.

The channel provisions a distinct `.saef-adapter-states` root beside, never
inside, its generic deployment-state and managed-fileset roots. A target's
private `adapterStateRoot` must be one target-owned child of that protected
root. This separation keeps adapter transaction history out of the generic
one-deployment-to-one-fileset inventory.

The adapter never creates its own transaction/rollback state root during
module `preflight` or `activate`. Provision that target-owned leaf separately
with `Initialize-SaefOwnTracksPositionMapAdapterState.ps1`. Its `preflight`
operation validates the hash-pinned private adapter policy, deployment account,
path separation, parent ACL and shared adapter mutex without creating a
directory. A separately authorized `install` operation requires the exact
confirmation phrase, creates only the configured missing leaf, applies the
same non-inheriting `SYSTEM`/Administrators/deployment-account ACL pattern as
the channel initializer and removes the still-empty leaf automatically if
post-creation verification fails. Existing roots are verified but never
rewritten by this command.

The historical initializer filename is retained for existing OwnTracks callers.
MediaCarousel must explicitly select `-AdapterProfile saef-media-carousel-v1`
and use `-Confirmation provision-saef-media-carousel-adapter-state` for install.
The private policy must bind the MediaCarousel target, library/module GUIDs,
its adapter mutex and a bounded `quiescenceTimeoutSeconds`. Profile mismatch
fails before directory creation. This composes the same reviewed provisioning,
ACL and empty-leaf rollback implementation rather than duplicating it per module.
`tests/deployments/adapter-state-profiles.ps1` qualifies both profiles through
real bounded Windows PowerShell 5.1 child processes, including unchanged default
OwnTracks calls, wrong hash/confirmation/profile rejection, post-create rollback
and preservation of existing state and ACLs. Provisioning does not register a
target: additive channel installation remains a distinct subsequent operation.

`adapters/Install-SaefMediaCarouselTarget.ps1` is the bounded operator coordinator
for those two operations. A private, externally SHA-256-bound plan binds the
deployment SID, existing channel-policy bytes, MediaCarousel policy and exact
source hashes (`channel`, `state`, `adapter`, `launcher`, `checksums`). Sources
remain at their fixed bundle paths; no plan field selects a script or command.
The coordinator imports only named, hash-bound validation/identity functions
from existing implementations, and uses `SaefChildProcess.ps1` for actual child
operations. It never runs the module adapter entry point or calls Symcon RPC.

Both child preflights and the current package identity must pass before install.
`-Operation install -Confirmation install-saef-media-carousel-target` provisions
the state leaf, rechecks the package, then applies the exact additive channel
plan and independently verifies installed hashes and existing target records.
Complete JSON is printed to the console; private child reports and rollback
evidence are retained. A source/policy mismatch stops rather than refreshing
authorization. The extracted private package must have trusted ownership and
no unexpected writers; the coordinator does not rewrite its directory ACLs.

These are deliberately two transactions, not one claimed atomic operation.
The state initializer rolls back its own still-empty new leaf on failure; the
channel initializer owns atomic policy replacement/rollback. If target addition
fails after successful state provisioning, the protected leaf remains and the
coordinator reports `review_required`. No recursive state cleanup, module
activation, provider contact, service restart or retention action is authorized
by this coordinator. Independent live postflight remains a separate evidence
step after the operator returns the console result.

Installations created before the separate adapter-state root existed must not
silently ignore the legacy directory. The target-specific
`Invoke-SaefOwnTracksPositionMapAdapterStateMigration.ps1` acquires the channel
and adapter mutexes in channel order, verifies a byte-exact bounded state-tree
identity, moves the tree on the same volume and atomically reseals the adapter-
policy hash in the channel policy. Its `preflight` is read-only; `apply`
requires an explicit confirmation and restores both policies plus the original
directory on a recoverable failure. It never reloads or activates the module.

After an activation changes the active OwnTracks package identity, the private
policy still pins the package that formed the reviewed rollback baseline.
Before a later package preflight,
Invoke-SaefOwnTracksPositionMapActiveIdentityReseal.ps1 must verify the
completed activation, active adapter record, active/staged package and retained
rollback package. Its read-only preflight computes the exact policy delta. Its
separately confirmed elevated apply changes only the active-package identity
pin and the resulting target-policy hash binding, with byte-exact rollback of
both policies. It does not reload a module, restart a service, contact Symcon
or a provider, move state, publish or clean up artifacts.

Adding these sources does not populate `standaloneModuleTargets`, install the
adapter or its state root on Windows, migrate legacy state, change a capacity
limit, or authorize a live preflight or activation.

### MediaCarousel adapter candidate

The second repository-only target profile is documented in
`case-studies/media-carousel/03-standalone-deployment-adapter.md`. It reuses the
same standalone-package and adapter-dispatch contracts without changing the
five-command gateway grammar or the active target allowlist.

Its target-specific boundary pins the exact MediaCarousel instance inventory,
every byte-exact instance configuration and the active package-tree identity.
Activation is limited to one targeted `MC_ReloadModule()` call and must restore
the previous package and any configuration drift before it may report a
successful rollback. The public policy contains only non-runnable placeholders.

The candidate does not adopt the currently Git-managed live module tree. That
ownership transition requires a fresh read-only Symcon inventory, a protected
backup and a separately authorized reversible migration. MediaCarousel also
does not enable cross-root retention. The generic contract is
repository-implemented, but this target remains disabled until its adapter
contract and the exact Windows qualification are admitted.

The repository implementation in
`case-studies/media-carousel/04-package-ownership-migration-design.md` keeps the
existing loader directory name while changing its owner through a hash-bound,
same-volume transaction. The untouched Git checkout is the rollback artifact;
the candidate comes only from the exact reviewed standalone package. The
target-specific coordinator is
`adapters/Invoke-SaefMediaCarouselModuleOwnershipMigration.ps1`; its
non-runnable policy example and immutable transaction contract use the same
filename prefix. These artifacts deliberately do not remove `.git` in place,
extend the gateway, install a target or authorize migration. Windows
PowerShell 5.1 qualification and every live gate remain outstanding.

```powershell
& .\Invoke-SaefDeploymentRetentionCleanup.ps1 `
    -PlanPath '.\deployment-retention-plan.local.json'

$LASTEXITCODE
Get-Content .\deployment-retention-cleanup-status.local.json -Raw
```

### One-time Windows boundary

Use a dedicated local Windows account and a dedicated Ed25519 SSH key. Deny
interactive and Remote Desktop logon for that account. OpenSSH Server must
already be installed and running; the initializer deliberately does not add a
Windows capability or change firewall rules.

### Adding a target to an installed channel

Use the **same initializer** with `-AddStandaloneModuleTarget`, not the original
full setup path. Full initialization is now refused when the installed policy
already contains module targets: its historical projection cannot preserve later
approval bindings. This guard also applies to full-setup preflight. Fresh setup
remains unchanged; this change does not implement a general channel upgrade.

The additive mode requires a protected existing installation, an enabled local
administrator deployment account, and a private version-1 target manifest with
**exactly one new target**. In addition to the existing source fields, that target
must supply reviewed `expectedAdapterSha256` and `expectedAdapterPolicySha256`
values. Unknown fields on the **new** target are rejected; installing its own
approval profile remains a separate qualified operation. All fields on existing
targets (including approval runner/policy bindings and future extensions) and all
other policy settings are retained. Existing target IDs or library GUIDs cannot
be replaced. An already present target directory fails closed, not as an
unverified idempotent success.

```powershell
$addition = @{
    DeploymentUser = '<existing-private-deployment-user>'
    AddStandaloneModuleTarget = $true
    InstallRoot = '<existing-private-channel-root>'
    StandaloneModuleTargetsPath = '<private-single-target-manifest>'
    ExpectedChannelPolicySha256 = '<reviewed-existing-policy-sha256>'
    ExpectedTargetManifestSha256 = '<reviewed-manifest-sha256>'
    StatusPath = '<private-directory-outside-channel>\addition-status.local.json'
}
& .\Initialize-SaefDeploymentChannel.ps1 @addition -PreflightOnly
# Review exit 0 / outcome passed and additionPlanSha256 from the status file.
# Apply only after approval of that exact plan, with the same inputs:
& .\Initialize-SaefDeploymentChannel.ps1 @addition `
    -ExpectedAdditionPlanSha256 '<reviewed-addition-plan-sha256>'
```

The gateway's global mutex excludes concurrent deployments. Preflight verifies
all existing adapter/policy and optional approval bindings, source hashes,
bounded JSON (including duplicate/case-alias rejection), plain paths and protected
ACLs. It writes only the explicitly selected status file. Apply stages the new
target, retains original policy bytes and ACL evidence, and atomically replaces
the policy only after a final drift check. Postflight checks installed bindings,
exact policy hash and its original ACL. A failure restores the original policy
atomically and retains the failed target outside the active target directory.
An external policy edit blocks automatic rollback rather than being overwritten.

There is **no RPC, Module Control reload, credential/key rewrite, gateway update,
Symcon restart or OpenSSH restart** in this mode. Adapter-owned runtime state and
module activation are not provisioned or executed here; their existing adapter
preflight and approval gates remain mandatory. This is installation-integrity
verification, not a live module health check.

Evidence stays below protected `target-additions/<operation-id>` in the channel
root. Incomplete operations block further additions pending recovery review;
at 16 retained operations, a separately approved retention decision is required.
No previous target, failed package or backup is automatically deleted. Full
setup uses the same mutex and cannot overlap additive maintenance. The Windows 5.1
qualification `tests/deployments/channel-target-addition.ps1` uses isolated
synthetic files and the original CLI; it does not touch a live installation.

### Initial setup

Copy this directory to the Windows host and verify `SHA256SUMS`. Run the
initializer from an elevated PowerShell process under an independent local
administrator account. The configured deployment account must exist, be
enabled and currently remain a local administrator because the bounded gateway
coordinates the IP-Symcon service restart. It should be denied local and Remote
Desktop logon after bootstrap.
The non-mutating preflight verifies the source checksums, parses every supplied
PowerShell runtime source, and checks Symcon, OpenSSH, loopback RPC configuration
and all paths:

```powershell
Unblock-File .\*.ps1

& .\Initialize-SaefDeploymentChannel.ps1 `
    -PreflightOnly `
    -DeploymentUser '<private-deployment-user>'

$LASTEXITCODE
Get-Content .\deployment-channel-bootstrap-status.local.json -Raw
```

Exit code `0`, outcome `passed`, `mutationAttempted: false` and
`sshdRestartAttempted: false` are required before installation. Then perform a
separate authorized installation with the public key and Symcon RPC credential:

```powershell
$credential = Get-Credential

& .\Initialize-SaefDeploymentChannel.ps1 `
    -DeploymentUser '<private-deployment-user>' `
    -PublicKeyPath '<private-ed25519-public-key-path>' `
    -RpcCredential $credential `
    -RuntimeHealthProbeScriptID <private-existing-probe-script-id>

$LASTEXITCODE
Get-Content .\deployment-channel-bootstrap-status.local.json -Raw
```

The initializer creates the private local policy, protects the gateway,
credential and state locations with Windows ACLs, installs the dedicated public
key, validates `sshd_config`, and restarts only `sshd`. It does not restart
Symcon or activate a fileset. The RPC credential uses Windows DPAPI
`LocalMachine` protection plus a non-secret format entropy value and strict file
ACLs. This allows non-interactive public-key SSH sessions to decrypt it without
an unlocked RDP profile. It is not transferable to another host and must never
enter a deployment package. Any legacy user-bound CLIXML credential is removed
only after a successful reinstall.

Credential protection is validated before the first filesystem mutation. Once
installation begins, the initializer keeps in-memory snapshots of every
replaced channel artifact and its ACL. A later failure restores those files
together with `sshd_config`, so the previously active forced-command channel
does not remain on a mixed artifact generation.

Validation failures before snapshot creation still pass an explicit empty
snapshot collection through the same cleanup path. The cleanup treats that
collection as a valid no-op while continuing to require the parameter. Early
preflight failures therefore retain the documented exit code `10`, write a
bounded failure status and never enter rollback or mutation handling.

The SAEF `Match User` block is reconciled before the first other active `Match`
block. OpenSSH keeps the first value obtained for a setting, so this ordering is
required when the deployment identity is also covered by Windows' default
`Match Group administrators` block. The same block contains the short local
account name and its `.\`-qualified spelling. Windows OpenSSH may authenticate
either spelling, while a bare-only user pattern does not reliably constrain the
qualified form. A repeated initializer run replaces and repositions exactly one
well-formed SAEF block; duplicate or partial markers fail closed.

For review, the initializer appends this bounded `Match User` shape to
`%ProgramData%\ssh\sshd_config`:

```text
Match User <private-deployment-user>,.\<private-deployment-user>
    AuthenticationMethods publickey
    PasswordAuthentication no
    PubkeyAuthentication yes
    AuthorizedKeysFile __PROGRAMDATA__/ssh/saef_deploy_authorized_keys
    PermitTTY no
    AllowTcpForwarding no
    PermitOpen none
    ForceCommand powershell.exe -NoLogo -NoProfile -NonInteractive -ExecutionPolicy Bypass -File "<private-gateway-path>"
```

`ForceCommand` is enforced by Windows OpenSSH only for non-PTY sessions;
`PermitTTY no` is therefore part of the security boundary. The initializer
validates the complete SSH configuration before restarting `sshd` and restores
the prior configuration if validation or restart fails. Windows acceptance
must additionally exercise real client negotiation for the short,
machine-qualified and `.\`-qualified account spellings; parser success and one
`sshd -T` spelling do not prove that every accepted login spelling reaches the
same block. Keep an independent administrative recovery session available
during the first test.

`ExecutionPolicy Bypass` applies only to the forced PowerShell processes. It is
needed on hosts whose machine policy otherwise blocks all scripts. It does not
change a user or machine execution policy. The executable script paths and
dependency hashes remain server-controlled, and their files are protected by
the initializer's ACLs. The gateway never accepts PowerShell source or a script
path from the SSH client.

Windows OpenSSH documents `ForceCommand`, `Match` and key-based authentication
in its server and key-management guidance. PowerShell SSH remoting is not used
because SSH-based remoting does not currently support custom endpoint
configuration or JEA:

- <https://github.com/PowerShell/Win32-OpenSSH/wiki/sshd_config>
- <https://learn.microsoft.com/windows-server/administration/openssh/openssh_keymanagement>
- <https://learn.microsoft.com/powershell/scripting/security/remoting/ssh-remoting-in-powershell>

### macOS client

Pin the Windows host key and define a private alias in `~/.ssh/config`. Keep
the hostname, username and key path out of the repository:

```text
Host saef-symcon
    HostName <private-host>
    User <private-deployment-user>
    IdentityFile <private-key-path>
    IdentitiesOnly yes
```

Then use the POSIX transport client for manual gates:

```console
deployments/symcon/windows/saef-deploy saef-symcon probe
deployments/symcon/windows/saef-deploy saef-symcon stage private/candidate.local.zip
deployments/symcon/windows/saef-deploy saef-symcon preflight saef-example-release
deployments/symcon/windows/saef-deploy saef-symcon activate saef-example-release
deployments/symcon/windows/saef-deploy saef-symcon status saef-example-release
```

The client requires strict host-key checking, batch public-key authentication,
no TTY and no forwarding. It computes the package SHA-256 locally and transfers
ordered 4096-byte chunks through the bounded forced-command protocol.

For an installed and qualified one-click profile, use the PHP controller shown
under **Scope-bound one-click approval**. The transport command remains one of
the same five gateway verbs.

### iPhone and iPad client

Use an SSH terminal that supports key authentication, host-key verification and
local files, for example Termius, Blink Shell or an equivalent managed client.
Configure the same private SSH alias and pinned host key. Copy
only the reviewed ZIP into the terminal's private file area and run the same
`saef-deploy` script or the equivalent commands:

```console
ssh -T saef-symcon probe
ssh -T saef-symcon preflight saef-example-release
ssh -T saef-symcon activate saef-example-release
ssh -T saef-symcon status saef-example-release
```

For package transfer, use the same `saef-deploy` client so the package is sent
through the ordered chunk protocol. Raw stdin upload and SFTP are intentionally
not available.

```console
./saef-deploy saef-symcon stage candidate.local.zip
```

Do not place the SSH private key, package, bootstrap snapshot, host identity or
deployment status in iCloud Drive or a shared clipboard. A browser-only or
Apple Shortcuts interface is intentionally not part of this first channel; it
would require a separately reviewed HTTPS authentication and replay-protection
design.

### Authorization boundary

Possession of the SSH key grants access only to the five dispatcher commands;
it does not itself authorize a production activation. SAEF agents must still
obtain explicit approval before `activate`. In one-click mode, one
`Jetzt anwenden` action authorizes only the exact, short-lived, identity-bound
plan; qualification, preflight, activation, postflight and rollback remain
distinct recorded phases.
