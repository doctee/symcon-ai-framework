<?php

declare(strict_types=1);

/**
 * GENERATED FILE — DO NOT EDIT.
 *
 * Canonical SAEF sources:
 * - helpers/common/Validation.php
 * - helpers/object/EnsureVariable.php
 * - helpers/diagnostics/Statistics.php
 *
 * Source input SHA-256: 7e0b1e7d139a60ec417afec5eb348e7ab32039584704e0b5c1e73c4cb343a039
 * SAEF version: 0.5.0
 * Builder version: 1.1.0
 * SPDX-License-Identifier: PolyForm-Noncommercial-1.0.0
 * License: https://polyformproject.org/licenses/noncommercial/1.0.0/
 */

$saefBundleConflicts = [];

foreach ([
    'SAEF_ScriptStatistics_EnsureStatisticsVariables',
    'SAEF_ScriptStatistics_EnsureVariable',
    'SAEF_ScriptStatistics_GetStatisticVariableType',
    'SAEF_ScriptStatistics_IncrementStatistic',
    'SAEF_ScriptStatistics_SetStatisticTimestamp',
    'SAEF_ScriptStatistics_ValidateIdent',
    'SAEF_ScriptStatistics_ValidateModuleGuid',
    'SAEF_ScriptStatistics_ValidateMutableObject',
    'SAEF_ScriptStatistics_ValidateObjectName',
    'SAEF_ScriptStatistics_ValidateParentObject',
    'SAEF_ScriptStatistics_ValidateScriptType',
    'SAEF_ScriptStatistics_ValidateVariableType',
] as $saefBundleFunction) {
    if (function_exists($saefBundleFunction)) {
        $saefBundleConflicts[] = 'function ' . $saefBundleFunction;
    }
}

foreach ([
    'SAEF_SCRIPTSTATISTICS_HELPER_ENSURE_VARIABLE',
    'SAEF_SCRIPTSTATISTICS_HELPER_STATISTICS',
    'SAEF_SCRIPTSTATISTICS_HELPER_VALIDATION',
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

if (!defined('SAEF_SCRIPTSTATISTICS_HELPER_VALIDATION')) {
    define('SAEF_SCRIPTSTATISTICS_HELPER_VALIDATION', true);

    function SAEF_ScriptStatistics_ValidateParentObject(int $parentID): void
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
    function SAEF_ScriptStatistics_ValidateMutableObject(int $objectID, ?int $expectedObjectType = null): void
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

    function SAEF_ScriptStatistics_ValidateIdent(string $ident): void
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

    function SAEF_ScriptStatistics_ValidateVariableType(int $type): void
    {
        if (!in_array($type, [0, 1, 2, 3], true)) {
            throw new InvalidArgumentException('Invalid variable type: ' . $type);
        }
    }

    function SAEF_ScriptStatistics_ValidateObjectName(string $name): void
    {
        if ($name === '') {
            throw new InvalidArgumentException('Object name must not be empty.');
        }
    }

    function SAEF_ScriptStatistics_ValidateModuleGuid(string $moduleGuid): void
    {
        if (!preg_match('/^\{[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}\}$/', $moduleGuid)) {
            throw new InvalidArgumentException('Invalid module GUID: ' . $moduleGuid);
        }

        if (!in_array($moduleGuid, IPS_GetModuleList(), true)) {
            throw new RuntimeException('Module GUID is not available in this installation: ' . $moduleGuid);
        }
    }

    function SAEF_ScriptStatistics_ValidateScriptType(int $scriptType): void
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



if (!defined('SAEF_SCRIPTSTATISTICS_HELPER_ENSURE_VARIABLE')) {
    define('SAEF_SCRIPTSTATISTICS_HELPER_ENSURE_VARIABLE', true);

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
    function SAEF_ScriptStatistics_EnsureVariable(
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
        SAEF_ScriptStatistics_ValidateParentObject($parentID);
        SAEF_ScriptStatistics_ValidateIdent($ident);
        SAEF_ScriptStatistics_ValidateObjectName($name);
        SAEF_ScriptStatistics_ValidateVariableType($type);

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
            SAEF_ScriptStatistics_ValidateMutableObject($variableID, 2);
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

        SAEF_ScriptStatistics_ValidateMutableObject($variableID, 2);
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
 * SAEF Helper: Statistics
 *
 * Provides small script-owned diagnostic statistics variables.
 *
 * Related SAEF artifacts:
 * - RS-001 Symcon Engineering Standards
 * - EK-004 Internal State Management
 */



if (!defined('SAEF_SCRIPTSTATISTICS_HELPER_STATISTICS')) {
    define('SAEF_SCRIPTSTATISTICS_HELPER_STATISTICS', true);

    /**
     * Ensures statistic variables below a parent object.
     *
     * Object creation and type compatibility checks are delegated to
     * SAEF_EnsureVariable(). Existing type conflicts are not repaired silently.
     *
     * Expected definition shape:
     *
     * [
     *     'ident' => 'EXECUTIONS',
     *     'name' => 'Executions',
     *     'type' => 1,
     *     'profile' => '',
     *     'position' => 10,
     *     'icon' => null,
     * ]
     *
     * @param int   $parentID    Parent object ID.
     * @param array $definitions Statistic variable definitions.
     * @param bool  $updateExistingPresentation Whether names, positions and icons are managed after creation.
     *
     * @return array<string, int> Variable IDs indexed by Ident.
     *
     * @throws InvalidArgumentException On incomplete or invalid definitions.
     * @throws RuntimeException On incompatible existing objects or invalid profiles.
     */
    function SAEF_ScriptStatistics_EnsureStatisticsVariables(
        int $parentID,
        array $definitions,
        bool $updateExistingPresentation = true
    ): array {
        $variableIDs = [];

        foreach ($definitions as $definition) {
            if (!is_array($definition)) {
                throw new InvalidArgumentException('Statistic definition must be an array.');
            }

            foreach (['ident', 'name', 'type'] as $requiredKey) {
                if (!array_key_exists($requiredKey, $definition)) {
                    throw new InvalidArgumentException('Statistic definition is missing key: ' . $requiredKey);
                }
            }

            $ident = $definition['ident'];
            $name = $definition['name'];
            $type = $definition['type'];

            if (!is_string($ident) || !is_string($name) || !is_int($type)) {
                throw new InvalidArgumentException('Statistic definition ident and name must be strings; type must be integer.');
            }

            $profile = $definition['profile'] ?? '';
            $position = $definition['position'] ?? null;
            $icon = $definition['icon'] ?? null;

            if (!is_string($profile)) {
                throw new InvalidArgumentException('Statistic definition profile must be a string.');
            }

            if ($position !== null && !is_int($position)) {
                throw new InvalidArgumentException('Statistic definition position must be an integer or null.');
            }

            if ($icon !== null && !is_string($icon)) {
                throw new InvalidArgumentException('Statistic definition icon must be a string or null.');
            }

            $variableIDs[$ident] = SAEF_ScriptStatistics_EnsureVariable(
                $parentID,
                $ident,
                $name,
                $type,
                $profile,
                null,
                $position,
                $icon,
                $updateExistingPresentation
            );
        }

        return $variableIDs;
    }

    /**
     * Increments an integer or float statistic variable.
     *
     * Only the provided variable is changed. Boolean and string variables are
     * rejected because they do not have counter semantics.
     *
     * @param int       $variableID Statistic variable ID.
     * @param int|float $increment  Increment value.
     *
     * @return int|float Updated statistic value.
     *
     * @throws InvalidArgumentException If the variable or increment is invalid.
     * @throws RuntimeException If the variable type, stored value or arithmetic result is invalid.
     */
    function SAEF_ScriptStatistics_IncrementStatistic(int $variableID, int|float $increment = 1): int|float
    {
        if (is_float($increment) && !is_finite($increment)) {
            throw new InvalidArgumentException('Statistic increment must be finite: ' . $variableID);
        }

        $variableType = SAEF_ScriptStatistics_GetStatisticVariableType($variableID);

        if (!in_array($variableType, [1, 2], true)) {
            throw new RuntimeException('Statistic variable must be integer or float: ' . $variableID);
        }

        $semaphoreName = 'SAEF_STATISTIC_' . $variableID;
        $semaphoreTimeoutMilliseconds = 1000;
        if (!IPS_SemaphoreEnter($semaphoreName, $semaphoreTimeoutMilliseconds)) {
            throw new RuntimeException('Statistic variable is busy: ' . $variableID);
        }

        try {
            if ($variableType === 1) {
                if (!is_int($currentValue = GetValue($variableID))) {
                    throw new RuntimeException('Integer statistic variable must contain an integer: ' . $variableID);
                }

                if (is_float($increment)) {
                    if (floor($increment) !== $increment) {
                        throw new InvalidArgumentException(
                            'Integer statistic increment must be a finite whole number: ' . $variableID
                        );
                    }

                    if ($increment < PHP_INT_MIN || $increment >= PHP_INT_MAX) {
                        throw new InvalidArgumentException('Integer statistic increment is out of range: ' . $variableID);
                    }

                    $increment = (int)$increment;
                }

                if (
                    ($increment > 0 && $currentValue > PHP_INT_MAX - $increment)
                    || ($increment < 0 && $currentValue < PHP_INT_MIN - $increment)
                ) {
                    throw new RuntimeException('Integer statistic increment would overflow: ' . $variableID);
                }

                $updatedValue = $currentValue + $increment;
                SetValue($variableID, $updatedValue);

                return $updatedValue;
            }

            $currentValue = GetValue($variableID);
            if (!is_int($currentValue) && !is_float($currentValue)) {
                throw new RuntimeException('Float statistic variable must contain a numeric value: ' . $variableID);
            }

            $updatedValue = (float)$currentValue + (float)$increment;
            if (!is_finite($updatedValue)) {
                throw new RuntimeException('Float statistic increment must produce a finite value: ' . $variableID);
            }

            SetValue($variableID, $updatedValue);

            return $updatedValue;
        } finally {
            IPS_SemaphoreLeave($semaphoreName);
        }
    }

    /**
     * Sets an integer timestamp statistic variable.
     *
     * If no timestamp is provided, the current Unix timestamp is used.
     *
     * @param int      $variableID Statistic timestamp variable ID.
     * @param int|null $timestamp  Unix timestamp.
     *
     * @throws InvalidArgumentException If the variable does not exist.
     * @throws RuntimeException If the variable type is not integer.
     */
    function SAEF_ScriptStatistics_SetStatisticTimestamp(int $variableID, ?int $timestamp = null): void
    {
        $variableType = SAEF_ScriptStatistics_GetStatisticVariableType($variableID);

        if ($variableType !== 1) {
            throw new RuntimeException('Statistic timestamp variable must be integer: ' . $variableID);
        }

        SetValue($variableID, $timestamp ?? time());
    }

    /**
     * Returns the Symcon variable type for a statistic variable.
     *
     * @internal Compatibility implementation detail; use the public statistics APIs.
     *
     * @param int $variableID Statistic variable ID.
     *
     * @return int Variable type.
     */
    function SAEF_ScriptStatistics_GetStatisticVariableType(int $variableID): int
    {
        if ($variableID <= 0 || !IPS_VariableExists($variableID)) {
            throw new InvalidArgumentException('Statistic variable does not exist: ' . $variableID);
        }

        $variable = IPS_GetVariable($variableID);

        return $variable['VariableType'];
    }
}
