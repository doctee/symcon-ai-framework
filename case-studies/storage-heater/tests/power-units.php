<?php

declare(strict_types=1);

use SAEF\StorageHeater\ArchiveReader;
use SAEF\StorageHeater\Forecast;

$source = Forecast::decode($m->properties['BindingsJSON']);
$types[61] = VARIABLETYPE_FLOAT;
$values[61] = 0.0;
$archive = new ArchiveReader(11, $ts('2025-01-01'));
$start = $ts('2026-10-24 22:00');
$end = $ts('2026-10-25 07:00');
$now = $end + 3600;
$hourFixtures[61] = [];
for ($t = $start; $t < $end; $t += 3600) {
    $hourFixtures[61][] = ['TimeStamp' => $t, 'Duration' => 3600, 'Avg' => 2000.0];
}
$sample = ['TimeStamp' => $start - 300, 'Value' => 3456.0];
$rawFixtures[61] = [$sample, ['TimeStamp' => $start + 90, 'Value' => 1.0]];
check($archive->powerHours(61, $start, $end, 'W') === $archive->hours(14, $start, $end), 'Ten DST hours in kW');
check(array_column($archive->powerChanges(61, $start, $end, 'W'), 'Value') === [3.456, .001], 'W raw samples and carry-in normalized');
$rawFixtures[61] = [];
try {
    $archive->powerChanges(61, $start, $end, 'W');
    throw new LogicException('Missing seed accepted');
} catch (RuntimeException $e) {
    check(str_contains($e->getMessage(), 'carry-in'), 'Missing W seed rejected');
}
array_pop($hourFixtures[61]);
try {
    $archive->powerHours(61, $start, $end, 'W');
    throw new LogicException('Missing hour accepted');
} catch (RuntimeException $e) {
    check(str_contains($e->getMessage(), 'Missing hour'), 'Missing W hour rejected');
}
$prepare($ts('2026-11-10 08:00'), $ts('2026-11-10 16:00'), $ts('2026-11-12 12:00'));
$resetProfile();
$m->attributes['SecondNightJournal'] = '{"schema":1,"discarded":0,"records":[]}';
$rawFixtures[14] = [['TimeStamp' => $now - 7200, 'Value' => 3.456], ['TimeStamp' => $now - 900, 'Value' => .001]];
$rawFixtures[61] = [['TimeStamp' => $now - 7200, 'Value' => 3456.0], ['TimeStamp' => $now - 900, 'Value' => 1.0]];
$m->RefreshPlan();
$oldFan = $records()[0];
$oldProfile = $profileRecords()[0];
$oldSecond = $secondRecords()[0];
check($oldFan['powerUnit'] === 'kW', 'New default record has explicit unit');
$m->properties['PowerUnit'] = 'W';
$m->properties['BindingsJSON'] = Forecast::encode(array_replace($source, ['power' => 61]));
$m->ApplyChanges();
$m->RefreshPlan();
$allFan = $records();
$wattFan = end($allFan);
$allProfiles = $profileRecords();
$wattProfile = end($allProfiles);
$allSecond = $secondRecords();
$wattSecond = end($allSecond);
check($wattFan['powerUnit'] === 'W' && $wattFan['bindings']['power'] === 61, 'New source and unit frozen');
check($wattFan['configurationHash'] !== $oldFan['configurationHash'] && $allFan[0]['forecastHash'] === $oldFan['forecastHash'], 'Unit switch preserves earlier forecast');
foreach (['points','store','history','fanComparison'] as $field) {
    check(Forecast::encode($wattFan['forecast'][$field]) === Forecast::encode($oldFan['forecast'][$field]), 'Paired normalized ' . $field);
}
check($wattProfile['forecast']['profileComparison']['points'] === $oldProfile['forecast']['profileComparison']['points'], 'Both rooms in profile candidate');
check($wattSecond['secondNightSnapshots']['beforePhase']['snapshot']['prediction'] === $oldSecond['secondNightSnapshots']['beforePhase']['snapshot']['prediction'], 'Second-night kWh');
$m->properties['PowerUnit'] = 'MW';
$m->ApplyChanges();
check($m->status !== IS_ACTIVE && $m->timer === 0, 'Invalid power unit stops observation');
echo $checks . " assertions including input power units passed\n";
