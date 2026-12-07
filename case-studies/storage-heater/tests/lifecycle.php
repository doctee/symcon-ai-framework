<?php

declare(strict_types=1);

require __DIR__ . '/profile.php';

use SAEF\StorageHeater\ComparisonLifecycle;
use SAEF\StorageHeater\Forecast;
use SAEF\StorageHeater\Warming;

// Pure, bounded plan replay, independent of thermal/weather predictions.
$base = ['observedAt' => 100, 'hash' => 'base', 'inputs' => [
    'values' => ['arrival' => 1000, 'winter' => true, 'presence' => false],
    'changedAt' => ['arrival' => 90],
    'events' => ['storageEvent' => ['EventActive' => true, 'NextRun' => 200, 'LastRun' => 0],
        'fanEvent' => ['EventActive' => true, 'NextRun' => 300, 'LastRun' => 0]],
]];
$record = ['forecast' => ['plan' => $base, 'beforePhase' => true, 'issuedAt' => 101, 'end' => 1000,
    'projection' => ['storageStart' => 200, 'fanStart' => 300]]];
$snapshot = static function (int $t, array $values = [], array $events = []) use ($base): array {
    $p = $base;
    $p['observedAt'] = $t;
    $p['inputs']['values'] = array_replace($p['inputs']['values'], $values);
    $p['inputs']['events'] = array_replace_recursive($p['inputs']['events'], $events);
    $p['hash'] = SAEF_CreateConfigurationHash($p['inputs']);
    return $p;
};
$assess = static fn(array $plans, int $time = 400): array => ComparisonLifecycle::assess($record, array_merge([$base], $plans), $time);
check($assess([])['eligible'], 'Unchanged plan eligible');
check($assess([], 1001)['state'] === 'completed', 'Elapsed horizon completes normally');
$cancel = $snapshot(150, ['arrival' => 0]);
$reselect = $snapshot(160, ['arrival' => 500]);
check($assess([$cancel])['state'] === 'cancelled' && !$assess([$cancel])['eligible'], 'Cancellation without replacement curve excludes');
check($assess([$reselect])['state'] === 'replaced', 'Direct earlier arrival replacement excludes');
check($assess([$cancel, $reselect])['state'] === 'cancelled', 'Cancellation retained when followed by short rest-heat selection');
check($assess([$snapshot(100, ['arrival' => 500])])['state'] === 'replaced', 'Same-second ordered snapshot replacement recognized');
check($assess([$snapshot(150, [], ['fanEvent' => ['NextRun' => 400]])])['state'] === 'replaced', 'Changed fan schedule replaces plan');
check($assess([$snapshot(150, [], ['fanEvent' => ['EventActive' => false]])])['state'] === 'cancelled', 'Disabled pending stage cancels');
check($assess([$snapshot(150, ['winter' => false])])['state'] === 'cancelled', 'Summer switch cancels');
$ran = $snapshot(205, [], ['storageEvent' => ['NextRun' => 0, 'LastRun' => 200, 'EventActive' => false]]);
check($assess([$ran])['eligible'], 'Consumed one-shot and flag changes are not cancellation');
$rearmed = $snapshot(250, ['storageRequested' => true], ['storageEvent' => ['NextRun' => 280, 'LastRun' => 200]]);
check($assess([$ran, $rearmed])['eligible'], 'Rearmed timer for an already active stage does not replace warming plan');
$arrival = $snapshot(950, ['presence' => true, 'arrival' => 0], [
    'storageEvent' => ['EventActive' => false, 'NextRun' => 0], 'fanEvent' => ['EventActive' => false, 'NextRun' => 0],
]);
check($assess([$ran, $arrival], 1001)['state'] === 'arrived' && $assess([$arrival], 1001)['eligible'], 'Normal arrival cleanup is not cancellation');
check($assess([$snapshot(1000, ['arrival' => 0])], 1001)['eligible'], 'Reset at horizon end does not retroactively cancel');
$excluded = $record;
$excluded['evaluation'] = $assess([$cancel]);
check(ComparisonLifecycle::assess($excluded, [], 2000) === $excluded['evaluation'], 'Terminal exclusion survives restart and history retention');
$unknown = $record;
$unknown['evaluation'] = ComparisonLifecycle::assess($record, [$reselect], 400);
check(!$unknown['evaluation']['eligible'], 'Incomplete history never establishes eligibility');
$unknown['evaluation'] = ComparisonLifecycle::assess($record, [], 400);
check(ComparisonLifecycle::assess($unknown, [$snapshot(450)], 500)['state'] === 'unknown', 'Repeated checks cannot manufacture missing history coverage');
$late = $record;
$late['forecast']['beforePhase'] = false;
check(!ComparisonLifecycle::assess($late, [$base], 400)['eligible'], 'After-start revision never becomes a pre-phase test');
check(str_contains(ComparisonLifecycle::label($excluded), 'Vorwahl abgebrochen') && str_contains(ComparisonLifecycle::label($excluded), 'ausgeschlossen'), 'Explicit cancellation and scoring label');

// Real observer cancellation without any replacement forecast, followed by normal timer reads.
$prepare($ts('2026-11-02 08:00'), $ts('2026-11-03 16:00'), $ts('2026-11-04 12:00'));
$resetProfile();
$m->properties['ChargeProfileJSON'] = Forecast::encode($profile);
$m->RefreshPlan();
$original = $profileRecords()[0];
$unchangedControls = $events;
$now += 30;
$values[40] = 0;
$values[24] = false;
$m->RefreshPlan();
$aborted = $profileRecords()[0];
check(count($profileRecords()) === 1 && $aborted['evaluation']['state'] === 'cancelled', 'Observer marks cancellation without replacement issue');
check(!$aborted['evaluation']['eligible'] && $aborted['profileMetrics']['gallery']['reference']['n'] === 0, 'Observer regular metrics exclude cancelled phase');
check($aborted['forecast'] === $original['forecast'] && $aborted['forecastHash'] === $original['forecastHash'], 'Classification never changes frozen model, plan or curves');
check($events === $unchangedControls && $commands === 0, 'Classification does not mutate external events or command devices');
$m->Create();
$m->ApplyChanges();
$m->RefreshPlan();
check($profileRecords()[0]['evaluation'] === $aborted['evaluation'], 'Restart preserves terminal classification');
echo $checks . " assertions including plan cancellation and replacement passed\n";

// Prospective spontaneous arrival, departure with run-on, and an earlier actual cutoff.
$prepare($ts('2026-02-20 09:00'), 0, 0);
$values[40] = 0;
$values[21] = $values[41] = $values[42] = $values[43] = false;
$m->RefreshPlan();
$visits = static fn(): array => Forecast::decode($m->GetVisitJournalJson())['records'];
$visitCount = count($visits());
$now += 60;
$changedAt[21] = $changedAt[43] = $now - 5;
$values[21] = $values[43] = true;
$m->RefreshPlan();
check(count($visits()) === $visitCount + 1, 'Spontaneous arrival captures temperatures: ' . GetValue($m->ids['VisitStatus']));
$arrived = $visits()[$visitCount]['forecast'];
check($arrived['visit']['stage'] === 'arrival' && $arrived['plan']['inputs']['values']['arrival'] === 0, 'Real arrival requires no synthetic preselection');
$m->RefreshPlan();
check(count($visits()) === $visitCount + 1, 'Unchanged arrival deduplicated');
$now += 7200;
$refreshPower();
foreach ([16 => 12.5, 17 => 11.5] as $id => $temp) {
    $rawFixtures[$id] = [['TimeStamp' => $arrived['issuedAt'], 'Value' => $temp], ['TimeStamp' => $now, 'Value' => $temp]];
}
$rawFixtures[18][] = ['TimeStamp' => $arrived['issuedAt'], 'Value' => true];
$values[21] = false;
$changedAt[21] = $now - 5;
$m->RefreshPlan();
$departed = $visits()[$visitCount + 1]['forecast'];
$outcome = $visits()[$visitCount]['visitMetrics'];
check($outcome['gallery']['n'] === 2 && $outcome['sofa']['n'] === 2 && $outcome['gallery']['mae'] > 0 && $outcome['sofa']['mae'] > 0, 'Both rooms scored on actual observations during visit');
check(abs($outcome['fanHours'] - ($changedAt[21] - $arrived['issuedAt']) / 3600) < .001, 'Archive relay duty bounded by actual departure');
$segments = $departed['projection']['segments'];
check($departed['visit']['stage'] === 'departure' && count($segments) === 2 && $segments[0]['fanPermitted'] && !$segments[1]['fanPermitted'] && $segments[1]['from'] === $changedAt[21] + 14400, 'Departure projects thermostat permission through run-on and subsequent cooldown');
$now += 3600;
$refreshPower();
$values[43] = false;
$changedAt[43] = $now - 2;
$m->RefreshPlan();
$cut = $visits()[$visitCount + 2]['forecast'];
check(!$cut['projection']['segments'][0]['fanPermitted'] && $cut['visit']['arrivalAt'] === $arrived['visit']['arrivalAt'], 'Actual permission cutoff revises same visit');
check($visits()[$visitCount]['forecast'] === $arrived && $visits()[$visitCount + 1]['validUntil'] === $changedAt[43], 'Earlier curves remain frozen and scoring is segmented');
$m->Create();
$m->ApplyChanges();
$m->RefreshPlan();
check(count($visits()) === $visitCount + 3 && $commands === 0, 'Restart retains separate visit series without device commands');
$values[40] = $now + 86400;
$m->RefreshPlan();
$values[40] = 0;
$values[21] = true;
$changedAt[21] = ++$now;
$m->RefreshPlan();
check(count($visits()) === $visitCount + 3, 'Arrival that consumes a preselection is not spontaneous');
echo $checks . " assertions including spontaneous visits passed\n";

// Independent two-night journal waits for the entire second night, then updates once.
$m->attributes['SecondNightJournal'] = '{"schema":1,"discarded":0,"records":[]}';
$m->attributes['PlanJournal'] = '{"schema":1,"sequence":0,"discarded":0,"plans":[],"revisions":[]}';
$prepare($ts('2026-11-09 09:00'), $ts('2026-11-10 16:00'), $ts('2026-11-12 12:00'));
$m->RefreshPlan();
$secondRecords = static fn(): array => Forecast::decode($m->GetSecondNightComparisonJson())['records'];
check(count($records()) === 1 && $secondRecords() === [], 'Independent horizon waits while preferred first night is already frozen: ' . GetValue($m->ids['FanComparisonStatus']));
$preferred = $records()[0]['forecastHash'];
$now = $ts('2026-11-10 08:00');
$refreshPower();
$m->RefreshPlan();
$initial = $secondRecords()[0]['secondNightSnapshots']['beforePhase'];
check($initial['snapshot']['date'] === '2026-11-11' && $records()[0]['forecastHash'] === $preferred, 'Complete second night frozen without revising the first forecast');
$now = $ts('2026-11-11 08:05');
$refreshPower();
$m->RefreshPlan();
$comparison = $secondRecords()[0];
check(isset($comparison['secondNightSnapshots']['afterFirstNight']), 'First measured night issues separate revision in time: ' . json_encode([$comparison['evaluation'], $comparison['secondNightIssues'] ?? [], $comparison['measurementErrors']]));
$updated = $comparison['secondNightSnapshots']['afterFirstNight'];
check($updated['snapshot']['features']['previous_charge'] === $comparison['nightActual']['2026-11-10']['kwh'], 'Complete measured first-night charge used');
check($updated['snapshot']['fanSplit'] <= $now && $updated['snapshot']['fanHistoryEnd'] > $now, 'Actual relay hours end before future simulated hours');
$now += 300;
$m->RefreshPlan();
check($secondRecords()[0]['secondNightSnapshots'] === ['beforePhase' => $initial, 'afterFirstNight' => $updated], 'Neither forecast is overwritten on retry');
$now = $ts('2026-11-12 09:00');
$m->RefreshPlan();
$comparison = $secondRecords()[0];
check(isset($comparison['nightActual']['2026-11-11']['errors']['beforePhase'], $comparison['nightActual']['2026-11-11']['errors']['afterFirstNight']), 'Both comparisons settle against the same complete measured second night');
check(!isset($records()[0]['secondNightSnapshots']) && $commands === 0, 'Preferred series and controls are isolated');
echo $checks . " assertions including second-night observation passed\n";

require __DIR__ . '/power-units.php';
