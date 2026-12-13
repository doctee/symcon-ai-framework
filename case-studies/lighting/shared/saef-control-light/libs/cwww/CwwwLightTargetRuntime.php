<?php
declare(strict_types=1);

namespace SAEF\ControlLightModule\Cwww;

use InvalidArgumentException;
use RuntimeException;

require_once __DIR__ . '/CwwwLightAdapter.php';
require_once __DIR__ . '/helpers/common/Validation.php';
require_once __DIR__ . '/helpers/object/EnsureVariable.php';
require_once __DIR__ . '/helpers/object/EnsureEvent.php';

/**
 * Candidate I/O boundary. Reconciliation is explicit, never part of dispatch.
 * All IDs refer to independently adopted resources, never facade variables.
 * ControlLight retains alarm policy and confirmation. Its wrapper must call
 * assertReady before run (including the already-confirmed shortcut).
 */
final class CwwwLightTargetRuntime
{
    private const TYPES = ['raw' => 3, 'command' => 3, 'online' => 0,
        'ready' => 0, 'state' => 0, 'brightness' => 1, 'colorTemperature' => 1];
    private const OWNED = ['ready' => 'available', 'state' => 'state',
        'brightness' => 'brightness', 'colorTemperature' => 'color_temp_kelvin'];
    private const MAX_HEARTBEAT_BYTES = 512;

    /** @param array<string, int> $ids An optional heartbeat is one non-retained, receive-only JSON variable. */
    public function __construct(
        private int $ownerScriptID,
        private array $ids,
        private CwwwLightAdapter $adapter
    ) {
        $this->validate();
    }

    /**
     * Explicit installation phase, after transport ownership has been verified.
     * Does not create/change MQTT instances or touch existing facade objects.
     * New receive events stay inactive until separately approved activation.
     * @param array<string, mixed> $external Unvalidated installation configuration.
     * @return array<string, int>
     */
    public static function reconcile(int $ownerScriptID, array $external): array
    {
        \SAEFCL_CWWW_ValidateMutableObject($ownerScriptID, 3);
        if (count($external) !== 3) {
            throw new InvalidArgumentException('Invalid CWWW transport bindings.');
        }
        $ids = [];
        foreach (['raw' => 3, 'command' => 3, 'online' => 0] as $key => $type) {
            $id = $external[$key] ?? null;
            if (!is_int($id) || $id <= 0) {
                throw new InvalidArgumentException('Missing positive CWWW transport ID.');
            }
            \SAEFCL_CWWW_ValidateMutableObject($id, 2);
            if (\IPS_GetVariable($id)['VariableType'] !== $type) {
                throw new RuntimeException('CWWW transport type mismatch.');
            }
            $ids[$key] = $id;
        }
        if (count(array_unique($ids)) !== 3) {
            throw new InvalidArgumentException('CWWW transport bindings must be distinct.');
        }
        $output = \IPS_GetVariable($ids['command']);
        if ($output['VariableCustomAction'] !== 0 || $output['VariableAction'] <= 0) {
            throw new RuntimeException('CWWW output action unavailable.');
        }
        // Preflight all occupied Idents before changing any existing resources.
        foreach (self::OWNED as $key => $ident) {
            $existing = @\IPS_GetObjectIDByIdent($ident, $ownerScriptID);
            if ($existing !== false) {
                \SAEFCL_CWWW_ValidateMutableObject($existing, 2);
                $metadata = \IPS_GetVariable($existing);
                if (
                    $metadata['VariableType'] !== self::TYPES[$key] || $metadata['VariableAction'] !== 0
                    || $metadata['VariableCustomAction'] !== ($key === 'ready' ? 0 : $ownerScriptID)
                ) {
                    throw new RuntimeException('Occupied CWWW Ident is not owned: ' . $ident);
                }
            }
        }
        foreach (['raw' => 0, 'online' => 1] as $key => $triggerType) {
            $existing = @\IPS_GetObjectIDByIdent('EV_CWWW_' . strtoupper($key), $ownerScriptID);
            if ($existing !== false) {
                \SAEFCL_CWWW_ValidateMutableObject($existing, 4);
                $event = \IPS_GetEvent($existing);
                if (
                    $event['EventType'] !== 0 || $event['EventActive'] !== false
                    || $event['TriggerType'] !== $triggerType || $event['TriggerVariableID'] !== $external[$key]
                    || $event['EventActionID'] !== SAEFCL_CWWW_RUN_AUTOMATION_ACTION_GUID
                    || $event['EventActionParameters'] !== []
                ) {
                    throw new RuntimeException('CWWW event is active or has ownership/configuration drift.');
                }
            }
        }
        foreach (self::OWNED as $key => $ident) {
            $ids[$key] = \SAEFCL_CWWW_EnsureVariable(
                $ownerScriptID,
                $ident,
                $ident,
                self::TYPES[$key],
                '',
                $key === 'ready' ? null : $ownerScriptID,
                null,
                null,
                false
            );
        }
        if (!\SetValue($ids['ready'], false)) {
            throw new RuntimeException('Unable to invalidate CWWW readiness.');
        }
        foreach (['raw' => 0, 'online' => 1] as $key => $triggerType) {
            \SAEFCL_CWWW_EnsureTriggeredScriptEvent(
                $ownerScriptID,
                'EV_CWWW_' . strtoupper($key),
                'CWWW ' . $key,
                $ownerScriptID,
                $ids[$key],
                $triggerType,
                false,
                null,
                true,
                false
            );
        }
        return $ids;
    }

    /** @param array<string, mixed> $context Validated script dispatch, not an installer. */
    public function handle(array $context): void
    {
        $variableID = $context['VARIABLE'] ?? null;
        if (!is_int($variableID) || $variableID <= 0) {
            throw new InvalidArgumentException('Missing CWWW event/action variable.');
        }
        if (($context['SENDER'] ?? null) === 'Variable') {
            $this->receive($variableID);
        } elseif (($context['SENDER'] ?? null) === 'Action' && array_key_exists('VALUE', $context)) {
            $this->dispatch($variableID, $context['VALUE']);
        } else {
            throw new InvalidArgumentException('Unsupported CWWW invocation.');
        }
    }

    /** Only a raw update admits data; observed offline invalidates readiness. */
    public function receive(int $sourceVariableID): void
    {
        if (isset($this->ids['heartbeat'])) {
            $this->receiveWithHeartbeat($sourceVariableID);
            return;
        }
        if (!in_array($sourceVariableID, [$this->ids['raw'], $this->ids['online']], true)) {
            throw new InvalidArgumentException('Unexpected CWWW receive source.');
        }
        $this->locked(function () use ($sourceVariableID): void {
            // An online handler may run after a raw handler has already committed
            // feedback. Online alone must neither admit data nor revoke that commit.
            if ($sourceVariableID === $this->ids['online'] && \GetValue($this->ids['online']) === true) {
                return;
            }
            $this->write('ready', false);
            if ($sourceVariableID === $this->ids['online'] || \GetValue($this->ids['online']) !== true) {
                return;
            }
            // Read after locking; never replay an older event VALUE.
            $payload = \GetValue($this->ids['raw']);
            if (!is_string($payload)) {
                throw new RuntimeException('CWWW raw value is not a string.');
            }
            $feedback = $this->adapter->initialFeedback($payload);
            // Validate everything first. Publish power last; ready is the commit marker.
            foreach (['brightness', 'colorTemperature', 'state'] as $key) {
                $this->write($key, $feedback[$key]);
            }
            if (\GetValue($this->ids['raw']) !== $payload || \GetValue($this->ids['online']) !== true) {
                return; // Newer data is pending; never loop or claim the old packet current.
            }
            $this->write('ready', true);
        });
    }

    private function receiveWithHeartbeat(int $sourceVariableID): void
    {
        if (!in_array($sourceVariableID, [$this->ids['raw'], $this->ids['online'], $this->ids['heartbeat']], true)) {
            throw new InvalidArgumentException('Unexpected CWWW receive source.');
        }
        $this->locked(function () use ($sourceVariableID): void {
            $onlineSince = $this->onlineSince();
            if ($onlineSince === null) {
                $this->write('ready', false);
                return;
            }
            if ($sourceVariableID === $this->ids['online']) {
                // Online alone cannot admit cached data. Do not undo a newer commit.
                if (\GetValue($this->ids['ready']) === true && $this->updated('ready') <= $onlineSince) {
                    $this->write('ready', false);
                }
                return;
            }
            $sample = $this->currentSample($onlineSince);
            if ($sample === null || $this->ids[$sample['source']] !== $sourceVariableID) {
                return; // Pre-online data, or heartbeat after primary feedback resumed.
            }
            try {
                $feedback = $this->sampleFeedback($sample);
            } catch (InvalidArgumentException $error) {
                $this->write('ready', false);
                throw $error;
            }
            if ($this->updated('ready') > $onlineSince && \GetValue($this->ids['ready']) === true) {
                $matches = true;
                foreach ($feedback as $key => $value) {
                    $matches = $matches && \GetValue($this->ids[$key]) === $value;
                }
                if ($matches) {
                    return;
                }
            }
            $this->write('ready', false);
            foreach (['brightness', 'colorTemperature', 'state'] as $key) {
                $this->write($key, $feedback[$key]);
            }
            if ($this->onlineSince() === $onlineSince && $this->currentSample($onlineSince) === $sample) {
                $this->write('ready', true);
            }
        });
    }

    private function onlineSince(): ?int
    {
        $id = $this->ids['online'];
        $changed = \IPS_GetVariable($id)['VariableChanged'];
        if ($changed <= 0 || \GetValue($id) !== true || \IPS_GetVariable($id)['VariableChanged'] !== $changed) {
            return null;
        }
        return $changed;
    }

    private function updated(string $key): int
    {
        return \IPS_GetVariable($this->ids[$key])['VariableUpdated'];
    }

    /** @return array{source: 'raw'|'heartbeat', updated: int, payload: string}|null */
    private function currentSample(int $onlineSince): ?array
    {
        // Symcon timestamps have second resolution. An equal timestamp is not proof of order.
        $rawUpdated = $this->updated('raw');
        $source = $rawUpdated > $onlineSince ? 'raw' : 'heartbeat';
        $updated = $source === 'raw' ? $rawUpdated : $this->updated('heartbeat');
        if ($updated <= $onlineSince) {
            return null;
        }
        $payload = \GetValue($this->ids[$source]);
        if (!is_string($payload)) {
            throw new RuntimeException('CWWW MQTT feedback is not a string.');
        }
        if ($this->updated($source) !== $updated || $this->updated('raw') !== $rawUpdated) {
            return null;
        }
        return ['source' => $source, 'updated' => $updated, 'payload' => $payload];
    }

    /** @param array{source: 'raw'|'heartbeat', updated: int, payload: string} $sample
     *  @return array{brightness: int, colorTemperature: int, state: bool}
     */
    private function sampleFeedback(array $sample): array
    {
        if ($sample['source'] === 'raw') {
            return $this->adapter->initialFeedback($sample['payload']);
        }
        if (strlen($sample['payload']) > self::MAX_HEARTBEAT_BYTES) {
            throw new InvalidArgumentException('Oversized CWWW heartbeat.');
        }
        try {
            $heartbeat = json_decode($sample['payload'], false, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new InvalidArgumentException('Invalid CWWW heartbeat JSON.', 0, $error);
        }
        if (!$heartbeat instanceof \stdClass) {
            throw new InvalidArgumentException('Invalid CWWW heartbeat.');
        }
        $feedback = $this->adapter->feedback([
            'state' => $heartbeat->state ?? null,
            'brightness' => $heartbeat->brightness ?? null,
            'color_mode' => 'cwww',
            'color' => ['c' => $heartbeat->c ?? null, 'w' => $heartbeat->w ?? null],
        ]);
        if (!isset($feedback['state'], $feedback['brightness'], $feedback['colorTemperature'])) {
            throw new InvalidArgumentException('Incomplete CWWW heartbeat.');
        }
        return [
            'brightness' => (int) $feedback['brightness'],
            'colorTemperature' => (int) $feedback['colorTemperature'],
            'state' => (bool) $feedback['state'],
        ];
    }

    public function assertReady(): void
    {
        $this->locked(fn() => $this->requireReady());
    }

    /** No target/facade write, retry or wait on dispatch; only MQTT command output. */
    public function dispatch(int $targetVariableID, mixed $value): void
    {
        $capability = null;
        foreach (['state', 'brightness', 'colorTemperature'] as $key) {
            if ($this->ids[$key] === $targetVariableID) {
                $capability = $key;
                break;
            }
        }
        if ($capability === null) {
            throw new InvalidArgumentException('Unexpected CWWW action variable.');
        }
        $payload = json_encode($this->adapter->command($capability, $value), JSON_THROW_ON_ERROR);
        $this->locked(function () use ($payload): void {
            $this->requireReady();
            if (!\RequestAction($this->ids['command'], $payload)) {
                throw new RuntimeException('CWWW command transport rejected request.');
            }
        });
    }

    private function requireReady(): void
    {
        if (\GetValue($this->ids['online']) !== true) {
            // Remember offline even when a command observes it before its event.
            $this->write('ready', false);
            throw new RuntimeException('CWWW target offline or not initialized.');
        }
        if (\GetValue($this->ids['ready']) !== true) {
            throw new RuntimeException('CWWW target offline or not initialized.');
        }
        if (isset($this->ids['heartbeat'])) {
            $onlineSince = $this->onlineSince();
            $sample = $onlineSince === null ? null : $this->currentSample($onlineSince);
            if ($onlineSince === null || $sample === null || $this->updated('ready') <= $onlineSince) {
                throw new RuntimeException('CWWW target offline or not initialized.');
            }
            foreach ($this->sampleFeedback($sample) as $key => $value) {
                if (\GetValue($this->ids[$key]) !== $value) {
                    throw new RuntimeException('CWWW feedback processing is pending.');
                }
            }
            if ($this->onlineSince() !== $onlineSince || $this->currentSample($onlineSince) !== $sample) {
                throw new RuntimeException('CWWW feedback changed during readiness check.');
            }
            return;
        }
        $raw = \GetValue($this->ids['raw']);
        if (!is_string($raw)) {
            throw new RuntimeException('CWWW raw value is not a string.');
        }
        foreach ($this->adapter->initialFeedback($raw) as $key => $value) {
            if (\GetValue($this->ids[$key]) !== $value) {
                throw new RuntimeException('CWWW feedback processing is pending.');
            }
        }
    }

    private function write(string $key, bool|int $value): void
    {
        // Ownership/type validation also precedes each write, not only construction.
        $this->validate();
        if (!\SetValue($this->ids[$key], $value)) {
            throw new RuntimeException('CWWW feedback write failed: ' . $key);
        }
    }

    private function locked(callable $operation): void
    {
        $this->validate();
        $lock = 'SAEF_CWWW_TARGET_' . $this->ownerScriptID;
        if (!\IPS_SemaphoreEnter($lock, 1000)) {
            throw new RuntimeException('CWWW target lock timed out.');
        }
        try {
            $this->validate();
            $operation();
        } finally {
            if (!\IPS_SemaphoreLeave($lock)) {
                throw new RuntimeException('CWWW target lock release failed.');
            }
        }
    }

    private function validate(): void
    {
        \SAEFCL_CWWW_ValidateMutableObject($this->ownerScriptID, 3);
        $types = self::TYPES;
        if (array_key_exists('heartbeat', $this->ids)) {
            $types['heartbeat'] = 3;
        }
        if (count($this->ids) !== count($types) || count(array_unique($this->ids)) !== count($types)) {
            throw new InvalidArgumentException('CWWW bindings must be complete and distinct.');
        }
        foreach ($types as $key => $type) {
            $id = $this->ids[$key] ?? null;
            if (!is_int($id) || $id <= 0 || $id === $this->ownerScriptID) {
                throw new InvalidArgumentException('Invalid CWWW binding: ' . $key);
            }
            \SAEFCL_CWWW_ValidateMutableObject($id, 2);
            $variable = \IPS_GetVariable($id);
            if ($variable['VariableType'] !== $type) {
                throw new RuntimeException('CWWW binding type mismatch: ' . $key);
            }
            if (isset(self::OWNED[$key])) {
                $object = \IPS_GetObject($id);
                if ($object['ParentID'] !== $this->ownerScriptID || $object['ObjectIdent'] !== self::OWNED[$key]) {
                    throw new RuntimeException('CWWW target ownership mismatch: ' . $key);
                }
                if ($key !== 'ready' && $variable['VariableCustomAction'] !== $this->ownerScriptID) {
                    throw new RuntimeException('CWWW target action ownership mismatch.');
                }
                if ($variable['VariableAction'] !== 0 || ($key === 'ready' && $variable['VariableCustomAction'] !== 0)) {
                    throw new RuntimeException('CWWW feedback must be script-owned.');
                }
            }
            if ($key === 'command' && ($variable['VariableCustomAction'] !== 0 || $variable['VariableAction'] <= 0)) {
                throw new RuntimeException('CWWW output requires a native MQTT variable action.');
            }
        }
    }
}
