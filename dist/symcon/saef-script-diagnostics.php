<?php

declare(strict_types=1);

/**
 * GENERATED FILE — DO NOT EDIT.
 *
 * Canonical SAEF sources:
 * - helpers/diagnostics/ConfigurationHash.php
 * - helpers/common/Validation.php
 * - helpers/object/EnsureVariable.php
 * - helpers/diagnostics/ErrorRingBuffer.php
 *
 * Source input SHA-256: 1222f592e7950890062d32f1a643430e6fbc729967d5ca3d8749a7db8d4d89ad
 * SAEF version: 0.5.0
 * Builder version: 1.1.0
 * SPDX-License-Identifier: PolyForm-Noncommercial-1.0.0
 * License: https://polyformproject.org/licenses/noncommercial/1.0.0/
 */

$saefBundleConflicts = [];

foreach ([
    'SAEF_ScriptDiagnostics_AppendErrorRingBufferEntry',
    'SAEF_ScriptDiagnostics_ClearErrorRingBuffer',
    'SAEF_ScriptDiagnostics_CreateConfigurationHash',
    'SAEF_ScriptDiagnostics_CreateIgnoredConfigurationKeyMap',
    'SAEF_ScriptDiagnostics_EnsureErrorRingBufferVariable',
    'SAEF_ScriptDiagnostics_EnsureVariable',
    'SAEF_ScriptDiagnostics_NormalizeConfigurationForHash',
    'SAEF_ScriptDiagnostics_NormalizeConfigurationHashValue',
    'SAEF_ScriptDiagnostics_ReadErrorRingBuffer',
    'SAEF_ScriptDiagnostics_ValidateErrorRingBufferCapacity',
    'SAEF_ScriptDiagnostics_ValidateErrorRingBufferVariable',
    'SAEF_ScriptDiagnostics_ValidateIdent',
    'SAEF_ScriptDiagnostics_ValidateModuleGuid',
    'SAEF_ScriptDiagnostics_ValidateMutableObject',
    'SAEF_ScriptDiagnostics_ValidateObjectName',
    'SAEF_ScriptDiagnostics_ValidateParentObject',
    'SAEF_ScriptDiagnostics_ValidateScriptType',
    'SAEF_ScriptDiagnostics_ValidateVariableType',
] as $saefBundleFunction) {
    if (function_exists($saefBundleFunction)) {
        $saefBundleConflicts[] = 'function ' . $saefBundleFunction;
    }
}

foreach ([
    'SAEF_SCRIPTDIAGNOSTICS_ERROR_RING_BUFFER_MAX_CAPACITY',
    'SAEF_SCRIPTDIAGNOSTICS_HELPER_CONFIGURATION_HASH',
    'SAEF_SCRIPTDIAGNOSTICS_HELPER_ENSURE_VARIABLE',
    'SAEF_SCRIPTDIAGNOSTICS_HELPER_ERROR_RING_BUFFER',
    'SAEF_SCRIPTDIAGNOSTICS_HELPER_VALIDATION',
] as $saefBundleConstant) {
    if (defined($saefBundleConstant)) {
        $saefBundleConflicts[] = 'constant ' . $saefBundleConstant;
    }
}

if ($saefBundleConflicts !== []) {
    throw new RuntimeException('SAEF bundle namespace conflict: ' . implode(', ', $saefBundleConflicts));
}

unset($saefBundleConflicts, $saefBundleFunction, $saefBundleConstant);
/**
 * SAEF Helper: ConfigurationHash
 *
 * Creates stable hashes for configuration arrays.
 *
 * Related SAEF artifacts:
 * - RS-001 Symcon Engineering Standards
 * - EK-004 Internal State Management
 * - EK-005 Idempotent Configuration
 */

if (!defined('SAEF_SCRIPTDIAGNOSTICS_HELPER_CONFIGURATION_HASH')) {
    define('SAEF_SCRIPTDIAGNOSTICS_HELPER_CONFIGURATION_HASH', true);

    /**
     * Normalizes a configuration array for stable hash creation.
     *
     * The function removes ignored keys recursively and sorts all arrays by key.
     * This keeps the resulting structure stable for identical configuration data,
     * even when associative keys were inserted in a different order.
     *
     * @param array $configuration Configuration data to normalize.
     * @param array $ignoreKeys    Key names to remove recursively, for example timestamp, lastRun or runtime.
     *
     * @return array Normalized configuration data.
     */
    function SAEF_ScriptDiagnostics_NormalizeConfigurationForHash(array $configuration, array $ignoreKeys = []): array
    {
        $ignoredKeyMap = SAEF_ScriptDiagnostics_CreateIgnoredConfigurationKeyMap($ignoreKeys);

        return SAEF_ScriptDiagnostics_NormalizeConfigurationHashValue($configuration, $ignoredKeyMap);
    }

    /**
     * Creates a stable SHA-256 hash for a configuration array.
     *
     * The configuration is normalized before hashing. Ignored keys are removed
     * recursively, and arrays are sorted recursively by key.
     *
     * @param array $configuration Configuration data to hash.
     * @param array $ignoreKeys    Key names to remove recursively, for example timestamp, lastRun or runtime.
     *
     * @return string Stable SHA-256 hash.
     *
     * @throws JsonException If the normalized configuration cannot be encoded as JSON.
     */
    function SAEF_ScriptDiagnostics_CreateConfigurationHash(array $configuration, array $ignoreKeys = []): string
    {
        $normalizedConfiguration = SAEF_ScriptDiagnostics_NormalizeConfigurationForHash($configuration, $ignoreKeys);
        $encodedConfiguration = json_encode(
            $normalizedConfiguration,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return hash('sha256', $encodedConfiguration);
    }

    /**
     * Builds a lookup map for ignored configuration keys.
     *
     * @internal Compatibility implementation detail; use the public hash APIs.
     *
     * @param array $ignoreKeys Key names to ignore.
     *
     * @return array<string, bool>
     */
    function SAEF_ScriptDiagnostics_CreateIgnoredConfigurationKeyMap(array $ignoreKeys): array
    {
        $ignoredKeyMap = [];

        foreach ($ignoreKeys as $key) {
            if (!is_string($key) && !is_int($key)) {
                throw new InvalidArgumentException('ignoreKeys must contain only string or integer keys.');
            }

            $ignoredKeyMap[(string)$key] = true;
        }

        return $ignoredKeyMap;
    }

    /**
     * Normalizes a configuration value recursively.
     *
     * @internal Compatibility implementation detail; use the public hash APIs.
     *
     * @param mixed               $value         Configuration value.
     * @param array<string, bool> $ignoredKeyMap Ignored key lookup map.
     *
     * @return mixed Normalized value.
     */
    function SAEF_ScriptDiagnostics_NormalizeConfigurationHashValue(mixed $value, array $ignoredKeyMap): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $normalized = [];

        foreach ($value as $key => $childValue) {
            if (isset($ignoredKeyMap[(string)$key])) {
                continue;
            }

            $normalized[$key] = SAEF_ScriptDiagnostics_NormalizeConfigurationHashValue($childValue, $ignoredKeyMap);
        }

        ksort($normalized);

        return $normalized;
    }
}

/**
 * SAEF Common Helper: Validation
 *
 * Shared validation functions for SAEF helper files.
 */

if (!defined('SAEF_SCRIPTDIAGNOSTICS_HELPER_VALIDATION')) {
    define('SAEF_SCRIPTDIAGNOSTICS_HELPER_VALIDATION', true);

    function SAEF_ScriptDiagnostics_ValidateParentObject(int $parentID): void
    {
        if ($parentID <= 0 || !IPS_ObjectExists($parentID)) {
            throw new InvalidArgumentException('Parent object does not exist: ' . $parentID);
        }
    }

    /**
     * Rejects the root object and validates a concrete mutation target.
     *
     * Object ID 0 is the IP-Symcon root category. Failed lookups and creation
     * calls can be coerced to 0 in weakly typed caller code, so every object
     * mutator must validate its target before the first write.
     */
    function SAEF_ScriptDiagnostics_ValidateMutableObject(int $objectID, ?int $expectedObjectType = null): void
    {
        if ($objectID <= 0) {
            throw new InvalidArgumentException('Mutable object ID must be greater than zero.');
        }
        if (!IPS_ObjectExists($objectID)) {
            throw new RuntimeException('Mutable object does not exist: ' . $objectID);
        }
        if ($expectedObjectType === null) {
            return;
        }

        $object = IPS_GetObject($objectID);
        if (($object['ObjectType'] ?? null) !== $expectedObjectType) {
            throw new RuntimeException(sprintf(
                'Mutable object %d has type %s, expected %d.',
                $objectID,
                (string) ($object['ObjectType'] ?? 'missing'),
                $expectedObjectType
            ));
        }
    }

    function SAEF_ScriptDiagnostics_ValidateIdent(string $ident): void
    {
        if ($ident === '') {
            throw new InvalidArgumentException('Ident must not be empty.');
        }

        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $ident)) {
            throw new InvalidArgumentException(
                'Ident must start with a letter or underscore and contain only letters, digits and underscores: ' . $ident
            );
        }
    }

    function SAEF_ScriptDiagnostics_ValidateVariableType(int $type): void
    {
        if (!in_array($type, [0, 1, 2, 3], true)) {
            throw new InvalidArgumentException('Invalid variable type: ' . $type);
        }
    }

    function SAEF_ScriptDiagnostics_ValidateObjectName(string $name): void
    {
        if ($name === '') {
            throw new InvalidArgumentException('Object name must not be empty.');
        }
    }

    function SAEF_ScriptDiagnostics_ValidateModuleGuid(string $moduleGuid): void
    {
        if (!preg_match('/^\{[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}\}$/', $moduleGuid)) {
            throw new InvalidArgumentException('Invalid module GUID: ' . $moduleGuid);
        }

        if (!in_array($moduleGuid, IPS_GetModuleList(), true)) {
            throw new RuntimeException('Module GUID is not available in this installation: ' . $moduleGuid);
        }
    }

    function SAEF_ScriptDiagnostics_ValidateScriptType(int $scriptType): void
    {
        if (!in_array($scriptType, [0, 1], true)) {
            throw new InvalidArgumentException('Invalid script type: ' . $scriptType);
        }
    }
}

/**
 * SAEF Helper: EnsureVariable
 *
 * Idempotently creates or updates a variable below a known parent object.
 *
 * This helper is intentionally stricter than many private helper libraries:
 * - existing objects with the same Ident must be variables,
 * - existing variables must have the expected variable type,
 * - profiles and action scripts are validated before assignment,
 * - user data is preserved by never deleting/recreating an existing variable.
 *
 * Related SAEF artifacts:
 * - RS-001 Symcon Engineering Standards
 * - EK-004 Internal State Management
 * - EK-005 Idempotent Configuration
 * - RI-001 Idempotent Configuration Script
 */



if (!defined('SAEF_SCRIPTDIAGNOSTICS_HELPER_ENSURE_VARIABLE')) {
    define('SAEF_SCRIPTDIAGNOSTICS_HELPER_ENSURE_VARIABLE', true);

    /**
     * Ensures that a variable exists below a parent object.
     *
     * @param int         $parentID Parent object ID.
     * @param string      $ident    Stable technical Ident.
     * @param string      $name     User-facing variable name.
     * @param int         $type     Variable type: 0 bool, 1 int, 2 float, 3 string.
     * @param string      $profile  Optional custom or standard profile name.
     * @param int|null    $actionID Optional custom action script ID.
     * @param int|null    $position Optional object position.
     * @param string|null $icon     Optional object icon.
     * @param bool        $updateExistingPresentation Whether name, position and icon are managed after creation.
     *
     * @return int Variable ID.
     *
     * @throws InvalidArgumentException On invalid configuration.
     * @throws RuntimeException On incompatible existing object or invalid profile/action.
     */
    function SAEF_ScriptDiagnostics_EnsureVariable(
        int $parentID,
        string $ident,
        string $name,
        int $type,
        string $profile = '',
        ?int $actionID = null,
        ?int $position = null,
        ?string $icon = null,
        bool $updateExistingPresentation = true
    ): int {
        SAEF_ScriptDiagnostics_ValidateParentObject($parentID);
        SAEF_ScriptDiagnostics_ValidateIdent($ident);
        SAEF_ScriptDiagnostics_ValidateObjectName($name);
        SAEF_ScriptDiagnostics_ValidateVariableType($type);

        if ($profile !== '' && !IPS_VariableProfileExists($profile)) {
            throw new RuntimeException('Variable profile does not exist: ' . $profile);
        }

        if ($actionID !== null && !IPS_ScriptExists($actionID)) {
            throw new RuntimeException('Action script does not exist: ' . $actionID);
        }

        $existingID = @IPS_GetObjectIDByIdent($ident, $parentID);

        $created = $existingID === false;
        if ($created) {
            $variableID = IPS_CreateVariable($type);
            SAEF_ScriptDiagnostics_ValidateMutableObject($variableID, 2);
            IPS_SetParent($variableID, $parentID);
            IPS_SetIdent($variableID, $ident);
        } else {
            $object = IPS_GetObject($existingID);

            if ($object['ObjectType'] !== 2) {
                throw new RuntimeException(sprintf(
                    'Object with Ident "%s" below parent %d exists but is not a variable.',
                    $ident,
                    $parentID
                ));
            }

            $variableID = $existingID;
            $variable = IPS_GetVariable($variableID);

            if ($variable['VariableType'] !== $type) {
                throw new RuntimeException(sprintf(
                    'Variable "%s" has type %d, expected %d. Refusing to recreate variable to preserve history and links.',
                    $ident,
                    $variable['VariableType'],
                    $type
                ));
            }
        }

        SAEF_ScriptDiagnostics_ValidateMutableObject($variableID, 2);
        if ($created || $updateExistingPresentation) {
            IPS_SetName($variableID, $name);

            if ($position !== null) {
                IPS_SetPosition($variableID, $position);
            }

            if ($icon !== null) {
                IPS_SetIcon($variableID, $icon);
            }
        }

        if ($profile !== '') {
            IPS_SetVariableCustomProfile($variableID, $profile);
        }

        if ($actionID !== null) {
            IPS_SetVariableCustomAction($variableID, $actionID);
        }

        return $variableID;
    }
}

/**
 * SAEF Helper: ErrorRingBuffer
 *
 * Stores a bounded script-owned error history as JSON in a string variable.
 *
 * Related SAEF artifacts:
 * - RS-001 Symcon Engineering Standards
 * - EK-004 Internal State Management
 */



if (!defined('SAEF_SCRIPTDIAGNOSTICS_HELPER_ERROR_RING_BUFFER')) {
    define('SAEF_SCRIPTDIAGNOSTICS_HELPER_ERROR_RING_BUFFER', true);

    /**
     * Maximum number of error entries kept in one ring buffer.
     */
    if (!defined('SAEF_SCRIPTDIAGNOSTICS_ERROR_RING_BUFFER_MAX_CAPACITY')) {
        define('SAEF_SCRIPTDIAGNOSTICS_ERROR_RING_BUFFER_MAX_CAPACITY', 100);
    }

    /**
     * Ensures that an error ring buffer string variable exists below a parent object.
     *
     * Object creation and type compatibility checks are delegated to
     * SAEF_EnsureVariable(). The variable stores a bounded JSON array of small
     * error metadata entries. Discovery payloads or large data sets must not be
     * stored in error ring buffers.
     *
     * @param int         $parentID Parent object ID.
     * @param string      $ident    Stable technical Ident.
     * @param string      $name     User-facing variable name.
     * @param int|null    $position Optional object position.
     * @param string|null $icon     Optional object icon.
     * @param bool        $updateExistingPresentation Whether name, position and icon are managed after creation.
     *
     * @return int Error ring buffer variable ID.
     */
    function SAEF_ScriptDiagnostics_EnsureErrorRingBufferVariable(
        int $parentID,
        string $ident,
        string $name,
        ?int $position = null,
        ?string $icon = null,
        bool $updateExistingPresentation = true
    ): int {
        return SAEF_ScriptDiagnostics_EnsureVariable(
            $parentID,
            $ident,
            $name,
            3,
            '',
            null,
            $position,
            $icon,
            $updateExistingPresentation
        );
    }

    /**
     * Reads an error ring buffer from a string variable.
     *
     * Empty values are treated as an empty error history. Invalid JSON fails
     * loudly so corrupted diagnostic state does not go unnoticed.
     *
     * @param int $variableID Error ring buffer variable ID.
     *
     * @return array<int, array<string, mixed>> Error entries.
     *
     * @throws InvalidArgumentException If the variable does not exist.
     * @throws RuntimeException If the variable or stored bounded-entry structure is incompatible.
     */
    function SAEF_ScriptDiagnostics_ReadErrorRingBuffer(int $variableID): array
    {
        SAEF_ScriptDiagnostics_ValidateErrorRingBufferVariable($variableID);

        $value = GetValue($variableID);

        if ($value === null || $value === '') {
            return [];
        }

        if (!is_string($value)) {
            throw new RuntimeException('Error ring buffer variable does not contain a string value: ' . $variableID);
        }

        $trimmedValue = trim($value);

        if ($trimmedValue === '') {
            return [];
        }

        try {
            $entries = json_decode($trimmedValue, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Error ring buffer variable contains invalid JSON: ' . $variableID . ' (' . $exception->getMessage() . ')',
                0,
                $exception
            );
        }

        if (!is_array($entries)) {
            throw new RuntimeException('Error ring buffer JSON must decode to an array: ' . $variableID);
        }

        if (!array_is_list($entries)) {
            throw new RuntimeException('Error ring buffer JSON must be a list: ' . $variableID);
        }

        if (count($entries) > SAEF_SCRIPTDIAGNOSTICS_ERROR_RING_BUFFER_MAX_CAPACITY) {
            throw new RuntimeException(
                'Error ring buffer exceeds maximum capacity: ' . $variableID
            );
        }

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                throw new RuntimeException('Error ring buffer entries must be arrays: ' . $variableID);
            }

            if (
                !isset($entry['timestamp'], $entry['message'], $entry['context'])
                || !is_int($entry['timestamp'])
                || !is_string($entry['message'])
                || $entry['message'] === ''
                || !is_array($entry['context'])
            ) {
                throw new RuntimeException('Error ring buffer entry has an invalid structure: ' . $variableID);
            }
        }

        return $entries;
    }

    /**
     * Appends an error entry and trims the buffer to the configured capacity.
     *
     * The newest entry is appended at the end of the returned array. Context is
     * intended for small diagnostic metadata only.
     *
     * @param int    $variableID Error ring buffer variable ID.
     * @param string $message    Error message.
     * @param int    $capacity   Maximum number of entries to keep.
     * @param array  $context    Small diagnostic context metadata.
     *
     * @return array<int, array<string, mixed>> Updated error entries.
     *
     * @throws InvalidArgumentException If message or capacity is invalid.
     * @throws RuntimeException If the variable is incompatible or contains invalid JSON.
     * @throws JsonException If the buffer cannot be encoded as JSON.
     */
    function SAEF_ScriptDiagnostics_AppendErrorRingBufferEntry(
        int $variableID,
        string $message,
        int $capacity = 20,
        array $context = []
    ): array {
        if ($message === '') {
            throw new InvalidArgumentException('Error ring buffer message must not be empty.');
        }

        SAEF_ScriptDiagnostics_ValidateErrorRingBufferCapacity($capacity);

        $entries = SAEF_ScriptDiagnostics_ReadErrorRingBuffer($variableID);
        $entries[] = [
            'timestamp' => time(),
            'message' => $message,
            'context' => $context,
        ];

        $entries = array_slice($entries, -$capacity);

        $encodedEntries = json_encode(
            $entries,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        SetValue($variableID, $encodedEntries);

        return $entries;
    }

    /**
     * Clears an error ring buffer.
     *
     * @param int $variableID Error ring buffer variable ID.
     *
     * @throws InvalidArgumentException If the variable does not exist.
     * @throws RuntimeException If the variable is incompatible.
     */
    function SAEF_ScriptDiagnostics_ClearErrorRingBuffer(int $variableID): void
    {
        SAEF_ScriptDiagnostics_ValidateErrorRingBufferVariable($variableID);

        SetValue($variableID, '[]');
    }

    /**
     * Validates that an object is a string variable usable as an error ring buffer.
     *
     * @internal Compatibility implementation detail; use the public ring buffer APIs.
     *
     * @param int $variableID Error ring buffer variable ID.
     */
    function SAEF_ScriptDiagnostics_ValidateErrorRingBufferVariable(int $variableID): void
    {
        if ($variableID <= 0 || !IPS_VariableExists($variableID)) {
            throw new InvalidArgumentException('Error ring buffer variable does not exist: ' . $variableID);
        }

        $variable = IPS_GetVariable($variableID);

        if ($variable['VariableType'] !== 3) {
            throw new RuntimeException('Error ring buffer variable must be a string variable: ' . $variableID);
        }
    }

    /**
     * Validates ring buffer capacity.
     *
     * @internal Compatibility implementation detail; use the public ring buffer APIs.
     *
     * @param int $capacity Maximum number of entries.
     */
    function SAEF_ScriptDiagnostics_ValidateErrorRingBufferCapacity(int $capacity): void
    {
        if ($capacity <= 0) {
            throw new InvalidArgumentException('Error ring buffer capacity must be greater than zero.');
        }

        if ($capacity > SAEF_SCRIPTDIAGNOSTICS_ERROR_RING_BUFFER_MAX_CAPACITY) {
            throw new InvalidArgumentException(
                'Error ring buffer capacity must not exceed ' . (string)SAEF_SCRIPTDIAGNOSTICS_ERROR_RING_BUFFER_MAX_CAPACITY . '.'
            );
        }
    }
}
