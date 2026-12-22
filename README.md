# Symcon AI Engineering Framework

The Symcon AI Engineering Framework (SAEF) is a structured engineering
knowledge base for professional, AI-assisted IP-Symcon development.

SAEF is not a prompt collection. It combines engineering principles,
architecture decisions, standards, reusable knowledge, reference
implementations, helper libraries, implementation prompts and agent
instructions into a consistent development framework.

## Goals

SAEF helps engineers and AI coding agents create Symcon solutions that are:

- reliable,
- maintainable,
- reusable,
- reviewable,
- safe for real installations,
- compatible with AI-assisted development.

## Repository Structure

| Path | Purpose |
| --- | --- |
| `project/` | Project charter and framework-level project documents |
| `principles/` | Engineering and AI principles |
| `adr/` | Architecture Decision Records |
| `standards/` | Stable engineering, documentation, PHP and testing standards |
| `drafts/` | Larger artifacts currently under development and review |
| `knowledge/` | Reusable engineering knowledge and design guidance |
| `helpers/` | Reusable PHP helper functions for IP-Symcon engineering patterns |
| `templates/` | Reusable script and artifact templates |
| `case-studies/` | Sanitized engineering evidence from concrete projects |
| `references/` | Complete reference implementations |
| `prompts/` | Reusable implementation prompts for SAEF development workflows |
| `glossary/` | Shared terminology |
| `private/` | Local-only private overlay, excluded from Git |

## Start Here

For humans:

1. `project/AI_PROJECT.md`
2. `ARCHITECTURE.md`
3. `principles/ENGINEERING_PRINCIPLES.md`
4. `standards/README.md`
5. `knowledge/README.md`
6. `references/README.md`

For AI coding agents:

1. `AGENTS.md`
2. `project/AI_PROJECT.md`
3. `ARCHITECTURE.md`
4. Relevant standards, ADRs, knowledge articles and reference implementations

## Current Core Artifacts

For current work, [verify ownership](project/SYMCON_CHANGE_WORKFLOW.md)
and use native Symcon MCP for routine maintenance of scripts and own modules.
Use [library updates](project/SYMCON_MODULE_INSTALLATION.md) for Git/Store
libraries. Do not propose the legacy Windows deployment channel for new work
or as a fallback.

- `AGENTS.md`
- `ARCHITECTURE.md`
- `project/AI_PROJECT.md`
- `project/SYMCON_MCP_SCRIPT_READBACK.md`
- `project/NATIVE_MCP_CAPABILITIES_20261017.md`
- `project/SYMCON_CHANGE_WORKFLOW.md`
- `adr/ADR-0012-use-risk-tiered-symcon-change-workflows.md`
- `templates/CHANGE_RECORD.md`
- `project/WORKSTREAM_COORDINATION.md`
- `templates/README.md`
- `standards/HTML_PRESENTATION_STANDARDS.md`
- `templates/html-presentation/README.md`
- `templates/module/README.md`
- `templates/workstream/README.md`
- `case-studies/README.md`
- `tools/repository/check-workstream-handover.sh`
- `project/COMPOSER_TOOLCHAIN_OWNERSHIP.md`
- `project/SECURE_CHILD_PROCESS_EXECUTION.md`
- `project/CULTURE_INVARIANT_SECURITY_CONTRACTS.md`
- `project/SYSTEM_FUNCTIONS_CANDIDATE_INVENTORY.md`
- `project/SYSTEM_FUNCTIONS_MIGRATION_WAVE_1.md`
- `project/SYSTEM_FUNCTIONS_MIGRATION_WAVE_2.md`
- `project/SYSTEM_FUNCTIONS_PILOT_DEPLOYMENT_PLAN.md`
- `project/SAEF_SYMCON_BUNDLE_BUILD_DESIGN.md`
- `project/SAEF_V0_2_PUBLIC_API_AUDIT.md`
- `project/SAEF_V0_2_CHANGE_INVENTORY.md`
- `project/SAEF_V0_2_RELEASE_READINESS.md`
- `project/SAEF_V0_3_SCOPE.md`
- `project/SAEF_V0_3_RELEASE_READINESS.md`
- `project/SAEF_V0_4_SCOPE.md`
- `project/SAEF_V0_4_REPOSITORY_RECONCILIATION.md`
- `project/SAEF_V0_4_PUBLIC_API_AUDIT.md`
- `project/SAEF_V0_4_RELEASE_READINESS.md`
- `project/SAEF_V0_5_INVENTORY.md`
- `project/SAEF_V0_5_REPOSITORY_RECONCILIATION.md`
- `project/SAEF_V0_5_SCOPE.md`
- `project/SAEF_V0_5_PUBLIC_API_AUDIT.md`
- `project/SAEF_V0_5_RELEASE_READINESS.md`
- `project/SAEF_V0_6_INVENTORY.md`
- `project/SAEF_V0_6_SHARED_STATISTICS_RECONCILIATION.md`
- `adr/ADR-0005-generate-symcon-helper-bundles.md`
- [Passive script libraries: Registry, Statistics, Diagnostics, Wait and Events](project/SAEF_SYMCON_BUNDLE_BUILD_DESIGN.md#isolated-script-libraries-format-2)
- `bundles/symcon/ensure-variable.bundle.json`
- `principles/ENGINEERING_PRINCIPLES.md`
- `principles/AI_PRINCIPLES.md`
- `standards/SYMCON_STANDARDS.md`
- `helpers/diagnostics/ConfigurationHash.php`
- `helpers/diagnostics/Registry.php`
- `helpers/diagnostics/Statistics.php`
- `helpers/diagnostics/ErrorRingBuffer.php`
- `knowledge/EK-001-state-machines.md`
- `knowledge/EK-002-retry-mechanisms.md`
- `knowledge/EK-003-archive-processing.md`
- `knowledge/EK-004-internal-state-management.md`
- `knowledge/EK-005-idempotent-configuration.md`
- `knowledge/EK-006-runtime-diagnostics.md`
- `knowledge/EK-007-managed-runtime-mirrors.md`
- `adr/ADR-0006-managed-symcon-runtime-mirrors.md`
- `adr/ADR-0011-use-bounded-powershell-child-processes.md`
- `tools/publish-symcon-module.php`
- `deployments/symcon/publication/README.md`
- `adr/ADR-0008-use-manifest-driven-module-publication.md`
- `case-studies/media-carousel/README.md`
- `dist/symcon/saef-media-carousel-module/`
- `references/RI-001-idempotent-configuration-script.md`
- `references/RI-002-runtime-diagnostics-internal-state.md`
- `prompts/IMPLEMENT_REFERENCE.md`

### Historical Windows deployment references

These records and tools explain earlier deployments and recovery obligations.
They are not instructions to restore access or restart an old deployment.
Existing ownership, recovery and retention constraints still apply.

- `project/SCOPE_BOUND_DEPLOYMENT_APPROVAL.md`
- `project/CHANNEL_V8_ONE_CLICK_THREAT_MODEL.md`
- `project/CHANNEL_V8_ONE_CLICK_WINDOWS_QUALIFICATION.md`
- `project/STANDALONE_MODULE_CROSS_ROOT_RETENTION.md`
- `project/SAEF_V0_6_DEPLOYMENT_CHANNEL_USABILITY_GOAL.md`
- `project/SAEF_DEPLOYMENT_CHANNEL_SECURITY_GATE.md`
- `project/STANDALONE_MODULE_DEPLOYMENT_CHANNEL.md`
- `adr/ADR-0007-use-restricted-windows-deployment-channel.md`
- `adr/ADR-0009-use-target-bound-standalone-module-deployment.md`
- `adr/ADR-0010-use-scope-bound-one-click-deployment-approval.md`
- `deployments/symcon/windows/Invoke-SaefDeploymentGateway.ps1`
- `deployments/symcon/windows/Invoke-SaefRuntimeMirror.ps1`
- `deployments/symcon/windows/Invoke-SaefScopeBoundApprovalRunner.ps1`
- `deployments/symcon/windows/Invoke-SaefScopeBoundApprovalWindowsQualification.ps1`
- `deployments/symcon/windows/Initialize-SaefScopeBoundApprovalProfile.ps1`
- `deployments/symcon/windows/SaefRuntimeSourceMirror.php`
- `deployments/symcon/windows/saef-deploy`
- `tools/apply-approved-symcon-deployment.php`
- `tools/build-symcon-module-deployment-package.php`

## Private Data

Private installation data must never be committed.

This includes:

- credentials,
- tokens,
- private IP addresses,
- hostnames,
- personal IP-Symcon ObjectIDs,
- private MQTT topics,
- local system descriptions.

Private data belongs only in:

- `private/`
- `*.local.*`
- `.env*`

## Development Status

Current Symcon changes select a risk-tiered route: direct bounded changes,
isolated development, or planned high-impact operations. Native MCP tools
reduce routine transport overhead; backup, explicit scope, validation and
independent readback remain required. Existing installed deployment contracts
are unchanged. See [the workflow](project/SYMCON_CHANGE_WORKFLOW.md).

SAEF is an operational pre-1.0 engineering platform under active development.

The repository contains the project foundation, initial engineering knowledge
articles, reusable helpers, templates and reference implementations.

`standards/SYMCON_STANDARDS.md` is the current stable draft Symcon Reference
Standard for SAEF (`Stable Draft 1.0`). The earlier draft remains available in
`drafts/SYMCON_STANDARDS.md` for comparison.

Versions `v0.2.0` through `v0.5.0` are published and immutable. Their dated
scope and release-readiness documents remain historical evidence. Version
`v0.5.0` adds bounded latest-command-wins MQTT behavior, reproducible
workstream coordination, target-bound Channel-v8 deployment, scope-bound
one-click approval, secure Windows child execution and the admitted case-study
evolution.

Current `main` starts the post-v0.5 development line. The initial v0.6
inventory admits no work automatically: operational observations, retention
and later case-study changes require fresh evidence and their own explicit
gates. The v0.6 deployment-channel usability goal was deferred. See
`project/SAEF_V0_6_INVENTORY.md` and
`project/SAEF_V0_6_DEPLOYMENT_CHANNEL_USABILITY_GOAL.md` for that history.
A repository-only reconciliation closed the stale Shared Statistics
deferral without another live activation or restart.

### Historical release evidence

The v0.5 MQTT runtime fileset was activated. Its two owners were migrated through
the one-use transaction, and a supervised rapid-command scenario independently
confirmed supersession without a new failure while restoring the starting
device state. GitHub issue 1 is closed with the sanitized terminal report on
the published release revision.

OwnTracks completed the first separately gated Windows qualification, profile
installation and one-click live activation. MediaCarousel completed its
reversible package-ownership migration and independent postflight. Navimow
exercised the standalone publisher and controlled module-update path through
mowing analytics, the HTML SDK map and physical iPad validation. Open-Meteo
completed bounded calibration-evidence retention and deployed its refined
calibration policy; its passive analysis backlog continues without blocking
the framework release. These operational results do not authorize another
target, publication, live mutation or cleanup. See the v0.5 inventory, scope,
API audit and release-readiness documents for the exact boundary.

The Diagnostics helper set covers configuration hashes, Registry metadata,
Statistics and bounded error ring buffers; `RI-002` demonstrates their
composition. The restricted deployment channel used a hash-pinned OpenSSH
forced command on Windows. Version 8 was qualified for runtime filesets and
separately approved standalone module profiles, initially OwnTracks.
That evidence grants no current installation or deployment authority.

The v0.5 release also contains a repository-complete scope-bound approval
path for channel version 8. It turns one reviewed standalone-module plan into
one explicit **Jetzt anwenden** action while retaining qualification, fresh
preflight, server lock ordering, independent postflight, automatic rollback
and crash reconciliation as separate internal phases. Exact Windows
PowerShell 5.1 qualification, protected profile installation and each live
target activation remain independent gates. OwnTracks is the first reference
profile; Media Carousel is a later reuse target. Standalone-module cross-root
retention now has a repository implementation with OwnTracks as its first
contract, but remains operationally disabled pending exact Windows PowerShell
5.1 qualification and a separate channel installation. Permanent
backup/quarantine deletion is not implemented.

The v0.5 release adds a shared internal Windows child-process
contract for hash-pinned PowerShell children. It provides explicit timeout,
combined output bounds and process-tree termination, and keeps approval
capabilities out of ordinary child command lines. The exact contract passed
Windows PowerShell 5.1 qualification, was installed with protected backup and
postflight, and was then exercised by the OwnTracks approval profile. The
channel retained version 8 with the same five remote verbs. Every later source
generation or target still requires its own exact qualification and
installation gate.

## Licensing

Unless a file or third-party notice states otherwise, original SAEF repository
content is available under the
[PolyForm Noncommercial License 1.0.0](LICENSE).

Free use includes:

- personal study, research, experiments and hobby projects without anticipated
  commercial application;
- charitable and other noncommercial organizations;
- educational institutions;
- public research organizations;
- public safety, health and environmental protection organizations;
- government institutions.

A separate written commercial license is required for:

- any use by a for-profit business, including purely internal use;
- use by a sole proprietor or freelancer in a professional context;
- paid consulting, installation, integration, training or support;
- commercial hosting, distribution, resale or incorporation into a paid
  product or service.

An otherwise eligible noncommercial or public organization may use SAEF free of
charge. A commercial contractor working for that organization still requires
its own commercial license.

See [COMMERCIAL-LICENSE.md](COMMERCIAL-LICENSE.md) for the commercial licensing
policy. SAEF is source-available software and is not OSI-approved open source,
because commercial use is restricted.

Third-party material is not relicensed under SAEF terms. Its original notices
and licenses continue to apply.

This overview is provided for orientation and does not replace the license
terms. In case of a conflict, `LICENSE` controls the public license grant. A
commercial license exists only through a separate written agreement.
