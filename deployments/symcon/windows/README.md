# Bounded PowerShell child processes

This directory contains a local process helper and its synthetic Windows
PowerShell 5.1 qualification. It is not a deployment channel. There is no
gateway, installer, remote command or module adapter here.

- [Child process contract](../../../project/SECURE_CHILD_PROCESS_EXECUTION.md)
- [Current Symcon change workflow](../../../project/SYMCON_CHANGE_WORKFLOW.md)

The MQTT supersession qualification can receive the helper as an explicit
path with a separately verified digest. The helper is not a Symcon runtime
dependency. The two entries in `SHA256SUMS` cover only these PowerShell files.

`composer test:bounded-child-process` checks the sources offline. The Windows
CI job runs the isolated qualification against the checked-out helper. Neither
check grants production authority. Retain recovery evidence for any older
installation independently of the files present here.
