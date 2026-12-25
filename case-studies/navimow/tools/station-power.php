<?php

declare(strict_types=1);

/** Private adapter binds verified IDs and the single actuator command. */
function navimowStationPower(array $config, array $request, callable $switchOn, int $now): ?bool
{
    $script = $config['powerScript'];
    $raw = $config['rawSupply'];
    $hold = $config['maintenance'];
    $source = $config['state'];
    $sender = $request['SENDER'] ?? '';
    if ($script <= 0 || ($request['SELF'] ?? null) !== $script || !IPS_ScriptExists($script)) {
        throw new RuntimeException('Invalid station script.');
    }
    $edge = $sender === 'Variable' && ($request['VARIABLE'] ?? null) === $raw
        && ($request['EVENT'] ?? null) === $config['edgeEvent'];
    $timer = $sender === 'TimerEvent';
    if (!$edge && !$timer) {
        return null;
    }
    $lock = 'NavimowSeason:' . $source;
    if (!IPS_SemaphoreEnter($lock, 3000)) {
        throw new RuntimeException('Station controller busy.');
    }
    try {
        $interval = IPS_GetScriptTimer($script);
        $armed = $interval > 0 && $interval <= 600;
        if (!IPS_SetScriptTimer($script, 0)) {
            throw new RuntimeException('Cannot disarm station timer.');
        }
        foreach ([$raw, $hold, $source] as $id) {
            if (!is_int($id) || $id <= 0 || !IPS_VariableExists($id)) {
                throw new RuntimeException('Invalid station binding.');
            }
        }
        if (IPS_GetKernelRunlevel() !== KR_READY || GetValue($hold) !== false || GetValue($raw) !== false) {
            return null;
        }
        $status = json_decode(NAVAC_GetSeasonStatus($config['account'], $source), true, 8, JSON_THROW_ON_ERROR);
        if (($status['commandsAllowed'] ?? null) !== true || ($status['mode'] ?? null) !== 'season') {
            return null;
        }
        // Never replay a queued OFF from before release, season change or restart.
        $off = IPS_GetVariable($raw)['VariableChanged'];
        $start = IPS_GetKernelStartTime();
        $barrier = max($start, IPS_GetVariable($hold)['VariableChanged'], IPS_GetVariable($source)['VariableChanged']);
        if ($start <= 0 || $off <= $barrier || $off > $now) {
            return null;
        }
        if ($edge) {
            if (($request['VALUE'] ?? null) === false && !IPS_SetScriptTimer($script, 600)) {
                throw new RuntimeException('Cannot arm station timer.');
            }
            return null;
        }
        if (!$armed || $now - $off > 660) {
            return null;
        }
        if ($now - $off < 600) {
            // A stale timer must not consume a newer ten-minute countdown.
            if (!IPS_SetScriptTimer($script, 600 - ($now - $off))) {
                throw new RuntimeException('Cannot rearm station timer.');
            }
            return null;
        }
        if (GetValue($hold) !== false || GetValue($raw) !== false || IPS_GetVariable($raw)['VariableChanged'] !== $off) {
            return null;
        }
        return $switchOn();
    } finally {
        IPS_SemaphoreLeave($lock);
    }
}
