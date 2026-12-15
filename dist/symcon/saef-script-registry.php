<?php

declare(strict_types=1);

/**
 * GENERATED FILE — DO NOT EDIT.
 *
 * Canonical SAEF sources:
 * - helpers/common/Validation.php
 * - helpers/object/EnsureVariable.php
 * - helpers/diagnostics/Registry.php
 *
 * Source input SHA-256: 5e145ec2c1ce8f60727ceff8d4e04f77231efb0c47d14f6a463ed3e2274b6c53
 * SAEF version: 0.5.0
 * Builder version: 1.1.0
 * SPDX-License-Identifier: PolyForm-Noncommercial-1.0.0
 * License: https://polyformproject.org/licenses/noncommercial/1.0.0/
 */

$saefBundleConflicts = [];

foreach ([
    'SAEF_ScriptRegistry_EnsureRegistryVariable',
    'SAEF_ScriptRegistry_EnsureVariable',
    'SAEF_ScriptRegistry_ReadRegistry',
    'SAEF_ScriptRegistry_UpdateRegistryEntry',
    'SAEF_ScriptRegistry_ValidateIdent',
    'SAEF_ScriptRegistry_ValidateModuleGuid',
    'SAEF_ScriptRegistry_ValidateMutableObject',
    'SAEF_ScriptRegistry_ValidateObjectName',
    'SAEF_ScriptRegistry_ValidateParentObject',
    'SAEF_ScriptRegistry_ValidateRegistryVariable',
    'SAEF_ScriptRegistry_ValidateScriptType',
    'SAEF_ScriptRegistry_ValidateVariableType',
    'SAEF_ScriptRegistry_WriteRegistry',
] as $saefBundleFunction) {
    if (function_exists($saefBundleFunction)) {
        $saefBundleConflicts[] = 'function ' . $saefBundleFunction;
    }
}

foreach ([
    'SAEF_SCRIPTREGISTRY_HELPER_ENSURE_VARIABLE',
    'SAEF_SCRIPTREGISTRY_HELPER_REGISTRY',
    'SAEF_SCRIPTREGISTRY_HELPER_VALIDATION',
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
 * SAEF Common Helper: Validation
 *
 * Shared validation functions for SAEF helper files.
 */

if (!defined('SAEF_SCRIPTREGISTRY_HELPER_VALIDATION')) {
    define('SAEF_SCRIPTREGISTRY_HELPER_VALIDATION', true);

    function SAEF_ScriptRegistry_ValidateParentObject(int $parentID): void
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
    function SAEF_ScriptRegistry_ValidateMutableObject(int $objectID, ?int $expectedObjectType = null): void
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

    function SAEF_ScriptRegistry_ValidateIdent(string $ident): void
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

    function SAEF_ScriptRegistry_ValidateVariableType(int $type): void
    {
        if (!in_array($type, [0, 1, 2, 3], true)) {
            throw new InvalidArgumentException('Invalid variable type: ' . $type);
        }
    }

    function SAEF_ScriptRegistry_ValidateObjectName(string $name): void
    {
        if ($name === '') {
            throw new InvalidArgumentException('Object name must not be empty.');
        }
    }

    function SAEF_ScriptRegistry_ValidateModuleGuid(string $moduleGuid): void
    {
        if (!preg_match('/^\{[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}\}$/', $moduleGuid)) {
            throw new InvalidArgumentException('Invalid module GUID: ' . $moduleGuid);
        }

        if (!in_array($moduleGuid, IPS_GetModuleList(), true)) {
            throw new RuntimeException('Module GUID is not available in this installation: ' . $moduleGuid);
        }
    }

    function SAEF_ScriptRegistry_ValidateScriptType(int $scriptType): void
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



if (!defined('SAEF_SCRIPTREGISTRY_HELPER_ENSURE_VARIABLE')) {
    define('SAEF_SCRIPTREGISTRY_HELPER_ENSURE_VARIABLE', true);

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
    function SAEF_ScriptRegistry_EnsureVariable(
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
        SAEF_ScriptRegistry_ValidateParentObject($parentID);
        SAEF_ScriptRegistry_ValidateIdent($ident);
        SAEF_ScriptRegistry_ValidateObjectName($name);
        SAEF_ScriptRegistry_ValidateVariableType($type);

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
            SAEF_ScriptRegistry_ValidateMutableObject($variableID, 2);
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

        SAEF_ScriptRegistry_ValidateMutableObject($variableID, 2);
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
 * SAEF Helper: Registry
 *
 * Stores small internal registry metadata as JSON in a script-owned string variable.
 *
 * Related SAEF artifacts:
 * - RS-001 Symcon Engineering Standards
 * - EK-004 Internal State Management
 * - EK-005 Idempotent Configuration
 */



if (!defined('SAEF_SCRIPTREGISTRY_HELPER_REGISTRY')) {
    define('SAEF_SCRIPTREGISTRY_HELPER_REGISTRY', true);

    /**
     * Ensures that a registry string variable exists below a parent object.
     *
     * The registry variable is script-owned internal state. Its value stores a
     * small JSON object with metadata required by the owning automation.
     *
     * @param int         $parentID Parent object ID.
     * @param string      $ident    Stable technical Ident.
     * @param string      $name     User-facing variable name.
     * @param int|null    $position Optional object position.
     * @param string|null $icon     Optional object icon.
     * @param bool        $updateExistingPresentation Whether name, position and icon are managed after creation.
     *
     * @return int Registry variable ID.
     */
    function SAEF_ScriptRegistry_EnsureRegistryVariable(
        int $parentID,
        string $ident,
        string $name,
        ?int $position = null,
        ?string $icon = null,
        bool $updateExistingPresentation = true
    ): int {
        return SAEF_ScriptRegistry_EnsureVariable(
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
     * Reads a registry from a string variable.
     *
     * Empty values are treated as an empty registry. Invalid JSON fails loudly so
     * corrupted internal state is visible during engineering review and runtime.
     *
     * @param int $variableID Registry variable ID.
     *
     * @return array Registry data.
     *
     * @throws InvalidArgumentException If the variable does not exist.
     * @throws RuntimeException If the variable is not a string variable or contains invalid JSON.
     */
    function SAEF_ScriptRegistry_ReadRegistry(int $variableID): array
    {
        SAEF_ScriptRegistry_ValidateRegistryVariable($variableID);

        $value = GetValue($variableID);

        if ($value === null || $value === '') {
            return [];
        }

        if (!is_string($value)) {
            throw new RuntimeException('Registry variable does not contain a string value: ' . $variableID);
        }

        $trimmedValue = trim($value);

        if ($trimmedValue === '') {
            return [];
        }

        try {
            $registry = json_decode($trimmedValue, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Registry variable contains invalid JSON: ' . $variableID . ' (' . $exception->getMessage() . ')',
                0,
                $exception
            );
        }

        if (!is_array($registry)) {
            throw new RuntimeException('Registry JSON must decode to an array: ' . $variableID);
        }

        return $registry;
    }

    /**
     * Writes a registry array to a string variable as JSON.
     *
     * Registries must remain small and should contain metadata only. Discovery
     * payloads or large data sets must not be stored in registry variables.
     *
     * @param int   $variableID Registry variable ID.
     * @param array $registry   Registry data.
     *
     * @throws InvalidArgumentException If the variable does not exist.
     * @throws RuntimeException If the variable is incompatible.
     * @throws JsonException If the registry cannot be encoded as JSON.
     */
    function SAEF_ScriptRegistry_WriteRegistry(int $variableID, array $registry): void
    {
        SAEF_ScriptRegistry_ValidateRegistryVariable($variableID);

        $encodedRegistry = json_encode(
            $registry,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        SetValue($variableID, $encodedRegistry);
    }

    /**
     * Updates one registry entry and writes the registry back to the variable.
     *
     * @param int    $variableID Registry variable ID.
     * @param string $key        Registry key to update.
     * @param mixed  $value      Registry value.
     *
     * @return array Updated registry data.
     *
     * @throws InvalidArgumentException If the key is empty or the variable does not exist.
     * @throws RuntimeException If the registry variable is incompatible or contains invalid JSON.
     * @throws JsonException If the registry cannot be encoded as JSON.
     */
    function SAEF_ScriptRegistry_UpdateRegistryEntry(int $variableID, string $key, mixed $value): array
    {
        if ($key === '') {
            throw new InvalidArgumentException('Registry key must not be empty.');
        }

        $registry = SAEF_ScriptRegistry_ReadRegistry($variableID);
        $registry[$key] = $value;

        SAEF_ScriptRegistry_WriteRegistry($variableID, $registry);

        return $registry;
    }

    /**
     * Validates that an object is a string variable usable as a registry.
     *
     * @internal Compatibility implementation detail; use the public registry APIs.
     *
     * @param int $variableID Registry variable ID.
     */
    function SAEF_ScriptRegistry_ValidateRegistryVariable(int $variableID): void
    {
        if ($variableID <= 0 || !IPS_VariableExists($variableID)) {
            throw new InvalidArgumentException('Registry variable does not exist: ' . $variableID);
        }

        $variable = IPS_GetVariable($variableID);

        if ($variable['VariableType'] !== 3) {
            throw new RuntimeException('Registry variable must be a string variable: ' . $variableID);
        }
    }
}
