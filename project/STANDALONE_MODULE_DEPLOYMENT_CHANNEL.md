# Standalone Symcon module deployment channel

**Status:** Historical version 8 design and qualification record. This is
not an installation recommendation or evidence of current ownership.
For current work see [route selection](SYMCON_CHANGE_WORKFLOW.md).
Preserve outstanding transaction and recovery obligations.

## Shared-impact inventory

The changed API is the existing forced-command deployment protocol. Its source
owner is `Invoke-SaefDeploymentGateway.ps1`; the initializer installs that file
and writes its protected local policy. `saef-deploy` is the only repository
client. The deterministic package builders, retention tool, restart
coordinator, runtime health probe and optional source mirror are direct
consumers of the current manifest/state layout.

The first effective live owner is the installed, hash-pinned Windows gateway,
not a PHP helper, bootstrap guard or later module. Known consumers are the SAEF
runtime-fileset deployments and their generated helper closure. Standalone
module publication is separate repository tooling and does not contact a live
installation.

No helper API, PHP autoload boundary or application runtime is changed. The
separately authorized channel installation restarted only OpenSSH; it did not
restart Symcon, activate a module or alter an active observation or pilot.
Before any later live channel update, active pilots and restart constraints
must be inventoried again.

Command-free regression coverage includes the original runtime-fileset package,
chunk-client reconstruction, strict command grammar, source checksums,
forbidden shell patterns and a deterministic synthetic standalone-module
package. Windows syntax, ACL, real SSH negotiation and adapter transaction
tests passed before the version-8 installation and remain mandatory for later
channel changes.

## Package contract

For new POSIX-local preparation, prefer the
[version 2 storage plan](../templates/artifacts/MODULE_PACKAGE_PLAN_V2.example.json)
and [private lifecycle contract](../templates/artifacts/README.md#local-package-builders).
The following version 1 plan remains supported for existing consumers; neither
mode changes the Windows deployment archive contract or installed paths.

Create a private plan from
`deployments/symcon/windows/standalone-module-deployment-plan.example.json` and
an adapter-owned transaction contract from
`standalone-module-transaction.example.json`. Then build locally:

```console
php tools/build-symcon-module-deployment-package.php \
  private/standalone-module-deployment-plan.local.json
```

The builder requires a matching `library.json` GUID, rejects links and unsafe
paths, canonicalizes the transaction JSON and produces a deterministic ZIP.
Its manifest binds deployment and target identities, every module file, a
canonical package identity and the exact transaction-contract hash.

The existing client transfers the result unchanged:

```console
deployments/symcon/windows/saef-deploy <private-alias> stage \
  private/standalone-module-candidate.local.zip
```

The gateway identifies the deployment kind inside the verified manifest. The
remote grammar and 4096-byte ordered Base64 transport are unchanged.

## Server-local target binding

An administrator creates a private target file from
`standalone-module-targets.example.json`. Each target provides only:

- a stable public target ID;
- an adapter profile;
- the expected module-library GUID;
- the reviewed adapter path; and
- the private adapter-policy path.

The initializer parses the adapter, hashes both dependencies and writes the
hashes into the protected channel policy. The supplied file paths never enter a
package or status response. Omitting `-StandaloneModuleTargetsPath` creates an
empty allowlist and disables standalone-module activation.

Adding or changing a target is a deployment-channel mutation. Run the
initializer in `-PreflightOnly` mode first and authorize the later installation
separately. Installing repository channel version 8 restarts only OpenSSH; it
does not activate a module or restart Symcon.

## Adapter invocation and result

The gateway starts the pinned adapter with fixed argument names and
server-derived values:

- operation `preflight` or `activate`;
- staged manifest and candidate paths;
- staged transaction-contract path;
- pinned private adapter-policy path;
- loopback RPC URI and DPAPI credential path; and
- private bounded status path.

The adapter must atomically write a version-1 status record containing
`timestampUtc`, `operation`, `deploymentId`, `manifestSha256`,
`packageIdentitySha256`, `outcome`, `activationAttempted`,
`rollbackAttempted` and `rollbackSucceeded`. Preflight accepts only `passed`
without a mutation attempt. Activation accepts only `activated`, `rolled_back`
or `manual_recovery_required` with consistent rollback facts.

An adapter must additionally enforce its private contract for unique Symcon
ownership, positive object types, configuration hash, module/library identity,
protected ACL, reparse-point rejection, writer locks and leases, state schema,
targeted reload, health checks and rollback retention. These responsibilities
cannot be inferred by the generic gateway.

A target adapter may admit a degraded instance only through a private,
one-shot recovery binding. The binding must name the exact source package
identity, candidate deployment ID, candidate package identity, degraded source
status and healthy target status. It must not broaden the normal healthy-status
allowlist. Preflight must still prove unchanged configuration, no pending
changes, exact ownership and normal quiescence. Activation may permit only the
bound status transition; rollback must restore and prove the original package,
status and state. The binding becomes inert when the active-package trust
anchor no longer equals its source identity, so the existing post-activation
reseal closes it without a new channel verb or adapter-policy self-mutation.

Recovery evidence belongs to the adapter transaction. Fixed `postflight`,
`inspect` and post-success `rollback` operations must classify legacy normal
transactions conservatively and require complete, consistent recovery evidence
for a recovery transaction. A target-specific recovery does not authorize a
service restart, provider contact, publication or retention deletion.

Adapter-owned writable roots are a prerequisite, not a side effect of module
preflight. Channel policy therefore defines a protected adapter-state root
that is pairwise disjoint from both the generic deployment-state root and the
managed-fileset root. Each target owns one child below it; adapter transaction
directories must never share the generic one-deployment-to-one-fileset
namespace.

The generic gateway and the adapter must fail closed when such a root is
absent; neither may infer or create a private path while checking a candidate.
A target-specific initializer may provision an absent root in a separate
mutation gate only after a hash-bound read-only preflight. It must validate
path separation and the complete existing parent chain, coordinate with the
adapter's own mutex, create exactly one configured leaf, apply a protected
least-authority ACL, verify the result and roll back only the empty leaf that it
created. Existing roots must not be silently re-ACL'd. A legacy root migration
must additionally acquire the channel mutex first, preserve a bounded byte-
exact tree identity, update the target-policy hash atomically and prove the
generic deployment inventory is clean afterward.

## Approval and rollback boundaries

The gates remain distinct:

1. build and local package verification;
2. live `probe`;
3. inactive `stage`;
4. read-only module `preflight`;
5. explicit `activate`;
6. independent postflight; and
7. separately authorized retention cleanup.

A scope-bound coordinator may present gates 1 through 6 as one conscious
**Jetzt anwenden** action only when its short-lived proof binds the complete
plan, target, adapter, operation sequence, starting identities, user and host.
The internal phases, fresh preflight, lock order, independent postflight and
automatic rollback remain distinct and observable. See
`project/SCOPE_BOUND_DEPLOYMENT_APPROVAL.md`.

Allowlist changes, service restarts, provider contact, publication and
retention deletion are outside that approval. Standalone-module artifacts that
span adapter state, channel deployment state and managed filesets remain
protected until `project/STANDALONE_MODULE_CROSS_ROOT_RETENTION.md` is
implemented and separately qualified.

One approval must name the exact package and phase. Channel installation does
not authorize module activation. Module activation does not authorize
publication, cache deletion, state reset, rollback-artifact removal or channel
upgrade.

The existing generic paired-retention tool recognizes standalone-module state
but rejects it as a deletion candidate. Cleanup must be implemented and proven
by the same target adapter that understands active and rollback package/state
references; it cannot be inferred from directory pairing alone.

When candidate and rollback state schemas differ, rollback means quiescing all
writers, snapshotting the fresh state, applying the reviewed adapter-owned
conversion and switching state plus package consistently. Restoring a stale
backup is not rollback.

## Current boundary

This work implements the provider-neutral package, transport, staging,
allowlist and adapter-dispatch contracts. It deliberately introduces no map
abstraction and contains no module-specific paths, ObjectIDs, configuration or
state converter.

The installed channel reports both `runtime-fileset` and `standalone-module`
as supported deployment kinds. Independent macOS and Windows postflight checks
confirmed channel version 8, the unchanged five-command boundary, alias-complete
public-key-only SSH handling and bounded rejection of invalid target contracts.
The initial channel installation staged, preflighted and activated no
standalone-module package. The later OwnTracks pilot target, package and
activation are recorded by that case study's separate gates.

The first repository adapter is the OwnTracks Position Map profile
under `deployments/symcon/windows/adapters/`. It keeps its five runtime locks,
lease inspection, format-2 state snapshot and retention logic local to that
module; it is not a generic helper. Windows transaction verification, private
target binding, installation, package preflight, activation and postflight were
each handled as separate gates. Further activation, state migration and
retention cleanup remain separately controlled operations.

The MediaCarousel profile is the second repository-only adapter candidate. It
reuses the existing package and dispatch boundary but keeps exact instance
configuration, package ownership and targeted `MC_ReloadModule()` semantics in
its target adapter. It is not allowlisted or installed, and the existing
Git-managed live module tree must not be adopted without a separate reversible
ownership-migration gate. Its cross-root retention remains disabled rather
than being duplicated as target-local cleanup logic.
