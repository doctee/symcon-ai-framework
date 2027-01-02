<?php

declare(strict_types=1);

$initial = $m->attributes;
$fakeLevel = 10102;
$controllerReads = [];
$m->ApplyChanges();
check(!$controllerReads && $m->timer === 5000 && !$m->timers['PlanRefresh'] && $m->status === 104, 'wait kernel');
$m->RefreshPlan();
$fakeLevel = KR_READY;
$istatus = IS_INACTIVE;
$m->Tick();
check(!$controllerReads && $m->timer === 5000 && $initial === $m->attributes, 'wait inactive');
$istatus = IS_ACTIVE;
$fakeInterfaceMissing = true;
$m->Tick();
check($controllerReads === [55] && $m->timer === 5000 && !$m->messages, 'interface not ready');
$fakeInterfaceMissing = false;
$m->Tick();
check($m->timer === 300000 && $m->status === 102 && $m->timers['PlanRefresh'] === 5000 && $initial === $m->attributes && !$commands, 'start no backfill');
$istatus = IS_INACTIVE;
$m->ApplyChanges();
for ($i = 0; $i < 12; $i++) {
    $m->Tick();
}
check($m->timer === 0 && !$m->timers['PlanRefresh'] && $m->status === 201 && !$m->messages, 'bounded retry');
$istatus = IS_ACTIVE;
$m->Tick();
$m->RefreshPlan();
check($initial === $m->attributes && $m->status === 201, 'no catchup on exhausted');
$origOpt = $m->properties['WarmingOptionsJSON'];
$m->properties['WarmingOptionsJSON'] = '{"regulator":12}';
$m->ApplyChanges();
check(!$m->timer && $m->status === 201, 'wrong module');
$m->properties['WarmingOptionsJSON'] = $origOpt;
$fakeLevel = 10102;
$m->ApplyChanges();
$m->properties['Enabled'] = false;
$m->ApplyChanges();
$m->Tick();
check(!$m->timer && $m->status === 104 && $initial === $m->attributes && !$commands, 'disabled while waiting');
$m->properties['Enabled'] = true;
$fakeLevel = KR_READY;
echo "PASS delayed regulator startup\n";
