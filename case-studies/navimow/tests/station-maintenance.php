<?php

declare(strict_types=1);

require __DIR__ . '/season-controller.php';
require __DIR__ . '/../tools/station-power.php';

define('KR_READY', 10103);
function IPS_GetKernelRunlevel(): int
{
    return KR_READY;
}
function IPS_GetKernelStartTime(): int
{
    return $GLOBALS['boot'];
}
function IPS_GetScriptTimer(int $id): int
{
    return $GLOBALS['timers'][$id] ?? 0;
}
function GetValue(int $id): mixed
{
    return $GLOBALS['values'][$id];
}
function maintenance(bool $hold): void
{
    navimowSeasonController($GLOBALS['config'], ['SENDER' => 'WebFront', 'VARIABLE' => 18, 'VALUE' => $hold]);
}
$config += ['maintenance' => 18, 'edgeEvent' => 19];
$values[18] = false;
$values[5] = false;
$boot = 500;
$changed = [5 => 1000];
$writes = 0;
$edge = ['SENDER' => 'Variable', 'VARIABLE' => 5, 'EVENT' => 19, 'VALUE' => false];
$tick = ['SENDER' => 'TimerEvent'];
$run = static function (array $event, int $now) use ($config, &$writes): ?bool {
    return navimowStationPower($config, $event + ['SELF' => 13], static function () use (&$writes): bool {
        return ++$writes === 1;
    }, $now);
};
$run($edge, 1000);
checkSeason($timers[13] === 600, 'Expected ten minutes.');
$run($tick, 1599);
checkSeason($writes === 0 && $timers[13] === 1, 'Early callback lost the deadline.');
checkSeason($run($tick, 1600) === true && $timers[13] === 0, 'No recovery.');
$run($tick, 1601);
checkSeason($writes === 1, 'Repeated command.');
$run($edge, 1000);
$before = [$values[1], $calls, $properties];
maintenance(true);
navimowSeasonController($config, ['SENDER' => 'Variable']);
checkSeason($values[18] && $values[4] && !$timers[13], 'Maintenance failed.');
$run($edge, 1000);
$run($tick, 1600);
maintenance(false);
$changed[18] = 1000;
$run($edge, 1000);
$run($tick, 1600);
checkSeason(!$values[4] && !$timers[13] && $writes === 1, 'Release replayed OFF.');
checkSeason($before === [$values[1], $calls, $properties], 'Season or devices changed.');
$changed[5] = 1100;
$run($edge, 1100);
$boot = 1200;
$run($tick, 1700);
checkSeason(!$timers[13] && $writes === 1, 'Restart replayed OFF.');
$changed[5] = 1300;
$run($edge, 1300);
$run($tick, 1961);
checkSeason(!$timers[13] && $writes === 1, 'Expired command.');
$run($edge, 1300);
checkSeason($run($tick, 1900) === false && !$timers[13], 'Failed switch repeated.');
$run($edge, 1300);
$values[5] = true;
$run($tick, 1900);
checkSeason(!$timers[13] && $writes === 2, 'Supply already on.');
$values[5] = false;
changeSeason(1);
$winter = $values[1];
maintenance(true);
maintenance(false);
$run($edge, 1300);
$run($tick, 1900);
checkSeason($winter === $values[1] && $values[4] && !$timers[13] && $writes === 2, 'Winter bypass.');
echo "station-maintenance: PASS\n";
