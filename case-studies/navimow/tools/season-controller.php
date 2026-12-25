<?php

declare(strict_types=1);

/** Installation binding supplies positive IDs; this file never creates objects or moves the mower. */
function navimowSeasonController(array $config, array $request): void
{
    foreach (['state', 'mode', 'info', 'supply', 'rawSupply', 'power', 'online', 'vehicle', 'lastStatus'] as $key) {
        if (
            !isset($config[$key]) || !is_int($config[$key]) || $config[$key] <= 0
            || !IPS_VariableExists($config[$key])
        ) {
            throw new RuntimeException('Invalid variable binding: ' . $key);
        }
    }
    foreach (['account', 'device', 'batteryMonitor'] as $key) {
        if (
            !isset($config[$key]) || !is_int($config[$key]) || $config[$key] <= 0
            || !IPS_InstanceExists($config[$key])
        ) {
            throw new RuntimeException('Invalid instance binding: ' . $key);
        }
        if (IPS_HasChanges($config[$key])) {
            throw new RuntimeException('Pending instance configuration: ' . $key);
        }
    }
    if (!isset($config['powerScript']) || $config['powerScript'] <= 0 || !IPS_ScriptExists($config['powerScript'])) {
        throw new RuntimeException('Invalid power script.');
    }
    if (!function_exists('NAVAC_GetSeasonStatus')) {
        throw new RuntimeException('Season interface unavailable.');
    }
    $readLabel = static function (array $state) use ($config): string {
        $status = json_decode(NAVAC_GetSeasonStatus($config['account'], $config['state']), true, 8, JSON_THROW_ON_ERROR);
        if (
            ($state['version'] ?? null) !== 1 || !is_string($status['label'] ?? null)
            || ($status['mode'] ?? null) !== ($state['mode'] ?? null)
            || ($status['since'] ?? null) !== ($state['since'] ?? null)
            || ($status['applied'] ?? null) !== ($state['applied'] ?? null)
        ) {
            throw new RuntimeException('Invalid or changed season state.');
        }
        return $status['label'];
    };
    $lock = 'NavimowSeason:' . $config['state'];
    if (!IPS_SemaphoreEnter($lock, 3000)) {
        throw new RuntimeException('Season transition busy; no change.');
    }
    try {
        $state = json_decode(GetValueString($config['state']), true, 16, JSON_THROW_ON_ERROR);
        $label = $readLabel($state);
        $mode = $state['mode'];
        $requested = null;
        $actionSender = in_array($request['SENDER'] ?? '', ['WebFront', 'Action'], true);
        $maintenance = false;
        if (array_key_exists('maintenance', $config)) {
            $id = $config['maintenance'];
            if (!is_int($id) || $id <= 0 || !IPS_VariableExists($id) || !is_bool(GetValue($id))) {
                throw new RuntimeException('Invalid station maintenance binding.');
            }
            if ($actionSender && ($request['VARIABLE'] ?? null) === $id) {
                if (!is_bool($request['VALUE'] ?? null)) {
                    throw new RuntimeException('Invalid maintenance action.');
                }
                // Disarm before releasing; never turn a stored OFF into a new edge.
                if (!IPS_SetScriptTimer($config['powerScript'], 0)) {
                    throw new RuntimeException('Station timer could not be stopped.');
                }
                SetValueBoolean($id, $request['VALUE']);
                if (GetValueBoolean($id) !== $request['VALUE']) {
                    throw new RuntimeException('Maintenance action failed.');
                }
                $actionSender = false;
            }
            $maintenance = GetValueBoolean($id);
        }
        if ($actionSender) {
            if (($request['VARIABLE'] ?? null) !== $config['mode'] || !is_int($request['VALUE'] ?? null)) {
                throw new RuntimeException('Invalid season action.');
            }
            $requested = [0 => 'season', 1 => 'winter', 2 => 'commissioning'][$request['VALUE']] ?? null;
            if ($requested === null) {
                throw new RuntimeException('Invalid requested mode.');
            }
        }
        if ($requested !== null && ($requested !== $mode || !$state['applied'])) {
            if ($requested === 'season') {
                if ($mode !== 'commissioning' || !isset($state['commissioningAt'])) {
                    throw new RuntimeException('Zuerst Wiederinbetriebnahme waehlen.');
                }
                $freshSince = max(time() - 300, $state['commissioningAt']);
                if (
                    !GetValueBoolean($config['rawSupply']) || !GetValueBoolean($config['online'])
                    || GetValueInteger($config['vehicle']) !== 2
                    || GetValueInteger($config['lastStatus']) < $freshSince
                    || IPS_GetVariable($config['power'])['VariableUpdated'] < $freshSince
                    || GetValueFloat($config['power']) < 2.0
                ) {
                    throw new RuntimeException('Freigabe fehlt: frischer Dockstatus und Stationsleistung erforderlich.');
                }
            }
            $state['mode'] = $requested;
            $state['applied'] = false;
            $state['changedAt'] = time();
            if ($requested === 'winter' && $mode !== 'winter') {
                $state['since'] = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
            }
            if ($requested === 'commissioning') {
                $state['commissioningAt'] = time();
            }
            SetValueString($config['state'], json_encode($state, JSON_THROW_ON_ERROR));
            $mode = $requested;
        }
        // Only explicit actions reconcile configuration; periodic checks never silently repair it.
        if ($requested !== null) {
            if (isset($config['legacyAction'])) {
                $action = $config['legacyAction'];
                $link = $config['legacyActionLink'] ?? null;
                if (
                    !is_int($action) || $action <= 0 || !IPS_VariableExists($action)
                    || !is_int($link) || $link <= 0 || !IPS_LinkExists($link)
                    || IPS_GetLink($link)['TargetID'] !== $action
                    || !is_int($state['legacyActionBefore'] ?? null)
                    || !is_bool($state['legacyLinkHiddenBefore'] ?? null)
                ) {
                    throw new RuntimeException('Legacy action binding or baseline missing.');
                }
                IPS_SetVariableCustomAction($action, $mode === 'season'
                    ? $state['legacyActionBefore'] : VARIABLE_ACTION_DISABLED);
                IPS_SetHidden($link, $mode === 'season' ? $state['legacyLinkHiddenBefore'] : true);
            }
            $settings = json_decode(IPS_GetProperty($config['batteryMonitor'], 'DeviceSettings'), true, 64, JSON_THROW_ON_ERROR);
            $matches = array_keys(array_filter($settings, static fn (array $row): bool =>
                ($row['Instance'] ?? null) === $config['batterySource']));
            if (count($matches) !== 1 || !is_bool($state['batteryExcludedBefore'] ?? null)) {
                throw new RuntimeException('Battery binding or restore baseline missing.');
            }
            $index = $matches[0];
            $excluded = $mode === 'season' ? $state['batteryExcludedBefore'] : true;
            if ($settings[$index]['Excluded'] !== $excluded) {
                $settings[$index]['Excluded'] = $excluded;
                IPS_SetProperty($config['batteryMonitor'], 'DeviceSettings', json_encode($settings, JSON_THROW_ON_ERROR));
                IPS_ApplyChanges($config['batteryMonitor']);
                $readback = json_decode(IPS_GetProperty($config['batteryMonitor'], 'DeviceSettings'), true, 64, JSON_THROW_ON_ERROR);
                if ($readback !== $settings) {
                    throw new RuntimeException('Battery configuration readback failed.');
                }
            }
            if ($mode !== 'season') {
                IPS_SetScriptTimer($config['powerScript'], 0);
            }
            foreach (['account', 'device'] as $key) {
                if (IPS_GetProperty($config[$key], 'SeasonStateVariable') !== (string) $config['state']) {
                    throw new RuntimeException('Season binding mismatch: ' . $key);
                }
            }
            $state['applied'] = true;
            SetValueString($config['state'], json_encode($state, JSON_THROW_ON_ERROR));
            $label = $readLabel($state);
            IPS_ApplyChanges($config['account']);
            IPS_ApplyChanges($config['device']);
            NAVDV_RefreshLocalMap($config['device']);
        }
        SetValueInteger($config['mode'], ['season' => 0, 'winter' => 1, 'commissioning' => 2][$mode]);
        SetValueBoolean($config['supply'], $mode !== 'season' || $maintenance || GetValueBoolean($config['rawSupply']));
        SetValueString($config['info'], $label !== '' ? $label : 'Saisonbetrieb');
    } catch (Throwable $exception) {
        if (
            isset($state) && is_array($state) && isset($requested) && $requested !== null
            && ($state['mode'] ?? null) === $requested
        ) {
            $state['applied'] = false;
            SetValueString($config['state'], json_encode($state, JSON_THROW_ON_ERROR));
        }
        SetValueString($config['info'], 'Wintersteuerung: ' . $exception->getMessage());
        throw $exception;
    } finally {
        IPS_SemaphoreLeave($lock);
    }
}
