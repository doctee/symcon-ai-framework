<?php

declare(strict_types=1);

// Extend the synthetic window fixture, preserving the existing test module.
$probe = clone $m;
$oldTypes = $types;
$oldValues = $values;
$oldReads = $controllerReads ?? [];
foreach ([61 => false, 62 => 80, 63 => false, 64 => true] as $source => $sample) {
    $values[$source] = $sample;
    $types[$source] = is_bool($sample) ? VARIABLETYPE_BOOLEAN : VARIABLETYPE_INTEGER;
}
$probe->properties['BindingsJSON'] = json_encode($b + ['auxiliary' => 61], JSON_THROW_ON_ERROR);
$probe->properties['CoolingBindingsJSON'] = '{"sofaBattery":62,"floor":63,"supply":64}';
$expected = array_merge(array_values($b), array_values($pb), [55,56,57,58,61,62,63,64]);
sort($expected);
$journals = $probe->attributes;
$curves = static fn() => array_column(json_decode($probe->GetWarmingJournalJson(), true, 512, JSON_THROW_ON_ERROR)['records'], 'forecast');
$frozenCurves = $curves();
check(count($frozenCurves) > 0, 'nonempty archived forecasts');
$controllerReads = [];
$fakeInterfaceMissing = true;
$probe->ApplyChanges();
$fakeInterfaceMissing = false;
check($probe->timer === 5000 && !$probe->messages && !$probe->timers['PlanRefresh'], 'no early subscriptions');
$probe->RefreshPlan();
check($journals === $probe->attributes && $controllerReads === [55], 'early refresh blocked');
$probe->Tick();
$actual = $probe->GetReferenceList();
sort($actual);
check($actual === $expected && count($actual) === 30, 'all expected references');
check($controllerReads === [55,55] && $probe->status === IS_ACTIVE, 'one snapshot per attempt');
check($probe->timer === 300000 && $probe->timers['PlanRefresh'] === 5000, 'regular observation and refresh');
check($journals === $probe->attributes && !$commands, 'no replay or journal mutation on restart');
$probe->RefreshPlan();
check(!$probe->timers['PlanRefresh'] && $probe->status === IS_ACTIVE, 'plan refresh consumed');
$planStatus = GetValue($probe->ids['PlanStatus']);
check(!str_contains($planStatus, 'prüfen') && !str_contains($planStatus, 'steht an') && $planStatus !== '', 'plan actually processed: ' . $planStatus);
foreach ([56,57,58] as $source) {
    check($probe->messages[$source] === [VM_UPDATE], 'each window subscribed exactly once');
    $probe->MessageSink(1, $source, VM_UPDATE, []);
    check($probe->timers['PlanRefresh'] === 5000, 'each update schedules refresh');
    $probe->RefreshPlan();
}
check(!$commands && $probe->attributes['Journal'] === $journals['Journal'], 'energy history unchanged');
check(array_slice($curves(), 0, count($frozenCurves)) === $frozenCurves, 'prior forecasts remain frozen after updates');
echo "PASS 30/30, 3 window senders, delayed start, plan refresh, no commands\n";
$controllerReads = $oldReads;
$types = $oldTypes;
$values = $oldValues;
