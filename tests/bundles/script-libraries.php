<?php

declare(strict_types=1);

require_once __DIR__ . '/FakeSymconRuntime.php';

function checkLibrary(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

function IPS_VariableExists(int $id): bool
{
    return FakeSymconRuntime::objectExists($id) && IPS_GetObject($id)['ObjectType'] === 2;
}

function GetValue(int $id): mixed
{
    return FakeSymconRuntime::getValue($id);
}

function SetValue(int $id, mixed $value): bool
{
    FakeSymconRuntime::setValue($id, $value);
    return true;
}

function IPS_SemaphoreEnter(string $name, int $timeout): bool
{
    checkLibrary($timeout === 1000, 'Unexpected lock timeout');
    if (isset($GLOBALS['locks'][$name])) {
        return false;
    }
    $GLOBALS['locks'][$name] = true;
    return true;
}

function IPS_SemaphoreLeave(string $name): void
{
    checkLibrary(isset($GLOBALS['locks'][$name]), 'Unowned lock');
    unset($GLOBALS['locks'][$name]);
}

$scenario = $argv[1] ?? null;
if ($scenario === null) {
    // Declarations and helper guards persist for the lifetime of a PHP process.
    $cases = [
        'alone', 'mqtt-first', 'mqtt-last', 'foreign',
        'conflict', 'guard', 'stats-conflict', 'stats-guard', 'capacity', 'diagnostics-conflict',
        'wait-changed', 'wait-updated', 'event-guid', 'wait-conflict', 'event-conflict',
    ];
    foreach ($cases as $mode) {
        $child = proc_open([PHP_BINARY, __FILE__, $mode], [], $pipes);
        checkLibrary(is_resource($child) && proc_close($child) === 0, 'Library scenario failed: ' . $mode);
    }
    echo "Isolated script libraries: all scenarios passed.\n";
    exit(0);
}

$root = dirname(__DIR__, 2);
$mqtt = $root . '/dist/symcon/saef-mqtt-discovery-exporter/bootstrap.php';
FakeSymconRuntime::reset();
if ($scenario === 'mqtt-first') {
    require_once $mqtt;
} elseif ($scenario === 'foreign') {
    function SAEF_ValidateRegistryVariable(int $id): void
    {
        throw new LogicException('Called a foreign global validator');
    }

    define('SAEF_HELPER_REGISTRY', true);
    define('SAEF_ERROR_RING_BUFFER_MAX_CAPACITY', 1);
    define('SAEF_WAIT_CHANGED', 99);
    define('SAEF_WAIT_UPDATED', 98);
    define('SAEF_RUN_AUTOMATION_ACTION_GUID', 'foreign');
} elseif ($scenario === 'wait-changed') {
    define('SAEF_SCRIPTWAIT_WAIT_CHANGED', 1);
} elseif ($scenario === 'wait-updated') {
    define('SAEF_SCRIPTWAIT_WAIT_UPDATED', 2);
} elseif ($scenario === 'event-guid') {
    define('SAEF_SCRIPTEVENTS_RUN_AUTOMATION_ACTION_GUID', 'foreign');
} elseif ($scenario === 'wait-conflict') {
    function SAEF_ScriptWait_WaitForVariable(): never
    {
        throw new LogicException('Foreign wait');
    }
} elseif ($scenario === 'event-conflict') {
    function SAEF_ScriptEvents_EnsureTriggeredScriptEvent(): never
    {
        throw new LogicException('Foreign event');
    }
} elseif ($scenario === 'capacity') {
    define('SAEF_SCRIPTDIAGNOSTICS_ERROR_RING_BUFFER_MAX_CAPACITY', 1);
} elseif ($scenario === 'diagnostics-conflict') {
    function SAEF_ScriptDiagnostics_CreateConfigurationHash(): void
    {
        throw new LogicException('Foreign hash');
    }
} elseif ($scenario === 'conflict') {
    function SAEF_ScriptRegistry_WriteRegistry(int $id, array $state): void
    {
        throw new LogicException('Foreign writer');
    }
} elseif ($scenario === 'guard') {
    define('SAEF_SCRIPTREGISTRY_HELPER_REGISTRY', true);
} elseif ($scenario === 'stats-conflict') {
    function SAEF_ScriptStatistics_IncrementStatistic(): void
    {
        throw new LogicException('Foreign counter');
    }
} elseif ($scenario === 'stats-guard') {
    define('SAEF_SCRIPTSTATISTICS_HELPER_STATISTICS', true);
}

$providers = [
    'registry' => ['conflict', 'guard'],
    'statistics' => ['stats-conflict', 'stats-guard'],
    'diagnostics' => ['capacity', 'diagnostics-conflict'],
    'wait' => ['wait-changed', 'wait-updated', 'wait-conflict'],
    'events' => ['event-guid', 'event-conflict'],
];
if ($scenario === 'mqtt-last') {
    $providers = array_reverse($providers);
}
foreach ($providers as $name => $conflicts) {
    $bundle = $root . '/dist/symcon/saef-script-' . $name . '.php';
    $path = $root . '/bundles/symcon/script-' . $name . '.bundle.json';
    $manifest = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $map = json_decode(file_get_contents(substr($bundle, 0, -4) . '.sources.json'), true, 512, JSON_THROW_ON_ERROR);
    checkLibrary($map['manifestFormatVersion'] === 2 && $manifest['formatVersion'] === 2, 'Wrong format version');
    $prefix = 'SAEF_Script' . ucfirst($name) . '_';
    checkLibrary($map['symbolPrefix'] === $prefix && $manifest['symbolPrefix'] === $prefix, 'Wrong symbol prefix');
    checkLibrary($map['artifact']['sha256'] === hash_file('sha256', $bundle), 'Stale artifact');
    $conflict = in_array($scenario, $conflicts, true);
    try {
        require_once $bundle;
    } catch (RuntimeException $error) {
        checkLibrary($conflict && str_starts_with($error->getMessage(), 'SAEF bundle namespace conflict:'), $scenario);
        $probe = $name === 'wait' ? 'GetWaitMetadataKey' : 'ValidateIdent';
        checkLibrary(!function_exists($prefix . $probe), 'Partially loaded bundle');
        exit(0);
    }
    checkLibrary(!$conflict, 'Missed conflict: ' . $scenario);
    require_once $bundle;
    foreach ($manifest['exports'] as $canonical) {
        $export = $prefix . substr($canonical, 5);
        checkLibrary((new ReflectionFunction($export))->getFileName() === realpath($bundle), 'Wrong owner: ' . $export);
        if ($scenario === 'alone') {
            checkLibrary(!function_exists($canonical), 'Leaked global helper');
        }
    }
}
if ($scenario === 'mqtt-last') {
    require_once $mqtt;
}
checkLibrary(FakeSymconRuntime::variableCount() === 0, 'Import created state');
checkLibrary(SAEF_SCRIPTWAIT_WAIT_CHANGED === 1 && SAEF_SCRIPTWAIT_WAIT_UPDATED === 2, 'Wrong wait modes');
checkLibrary(SAEF_ScriptWait_GetWaitMetadataKey(1) === 'VariableChanged', 'Wrong change key');
checkLibrary(SAEF_ScriptWait_GetWaitMetadataKey(2) === 'VariableUpdated', 'Wrong update key');
checkLibrary(SAEF_SCRIPTEVENTS_RUN_AUTOMATION_ACTION_GUID === '{7938A5A2-0981-5FE0-BE6C-8AA610D654EB}', 'Wrong action');
if ($scenario === 'alone') {
    foreach (['SAEF_WAIT_CHANGED', 'SAEF_WAIT_UPDATED', 'SAEF_RUN_AUTOMATION_ACTION_GUID'] as $name) {
        checkLibrary(!defined($name), 'Leaked constant: ' . $name);
    }
}
$parent = FakeSymconRuntime::createParent();
$counter = FakeSymconRuntime::createExistingVariable($parent, 'Counter', 'Counter', 1, 5);
$lock = 'SAEF_STATISTIC_' . $counter;
checkLibrary(IPS_SemaphoreEnter($lock, 1000), 'Could not reserve shared lock');
try {
    SAEF_ScriptStatistics_IncrementStatistic($counter, 3);
    throw new LogicException('Ignored shared lock');
} catch (RuntimeException $error) {
    checkLibrary(str_contains($error->getMessage(), 'busy') && GetValue($counter) === 5, 'Wrong contention');
} finally {
    IPS_SemaphoreLeave($lock);
}
checkLibrary(SAEF_ScriptStatistics_IncrementStatistic($counter, 3) === 8, 'Counter increment failed');
if (in_array($scenario, ['mqtt-first', 'mqtt-last'], true)) {
    checkLibrary(SAEF_IncrementStatistic($counter) === 9, 'Incompatible with MQTT statistics');
} else {
    checkLibrary(!function_exists('SAEF_IncrementStatistic'), 'Leaked global counter');
}
checkLibrary(empty($GLOBALS['locks']), 'Leaked semaphore');
SAEF_ScriptStatistics_SetStatisticTimestamp($counter, 12345);
checkLibrary(GetValue($counter) === 12345, 'Statistic timestamp failed');
$id = SAEF_ScriptRegistry_EnsureRegistryVariable($parent, 'State', 'State');
checkLibrary(SAEF_ScriptRegistry_ReadRegistry($id) === [], 'Initial state not empty');
SAEF_ScriptRegistry_WriteRegistry($id, ['nested' => ['ok' => true]]);
SAEF_ScriptRegistry_UpdateRegistryEntry($id, 'n', 42);
$expected = ['nested' => ['ok' => true], 'n' => 42];
checkLibrary(SAEF_ScriptRegistry_ReadRegistry($id) === $expected, 'Registry roundtrip failed');
if (in_array($scenario, ['mqtt-first', 'mqtt-last'], true)) {
    checkLibrary(SAEF_ReadRegistry($id) === $expected, 'Incompatible with MQTT registry');
    SAEF_WriteRegistry($id, ['old' => true]);
    checkLibrary(SAEF_ScriptRegistry_ReadRegistry($id) === ['old' => true], 'Cannot read existing state');
}
SetValue($id, '{');
try {
    SAEF_ScriptRegistry_UpdateRegistryEntry($id, 'n', 0);
    throw new LogicException('Accepted damaged state');
} catch (RuntimeException $error) {
    checkLibrary($error->getPrevious() instanceof JsonException && GetValue($id) === '{', 'Damaged state changed');
}
try {
    SAEF_ScriptRegistry_WriteRegistry(0, []);
    throw new LogicException('Accepted root');
} catch (InvalidArgumentException $error) {
    checkLibrary(str_contains($error->getMessage(), 'does not exist'), 'Unexpected root rejection');
}

checkLibrary(SAEF_SCRIPTDIAGNOSTICS_ERROR_RING_BUFFER_MAX_CAPACITY === 100, 'Capacity');
$input = ['z' => ['x' => 1, 'skip' => 2], 'a' => '/'];
$hash = SAEF_ScriptDiagnostics_CreateConfigurationHash($input, ['skip']);
checkLibrary($hash === hash('sha256', '{"a":"/","z":{"x":1}}'), 'Hash content');
if (str_starts_with($scenario, 'mqtt-')) {
    checkLibrary($hash === SAEF_CreateConfigurationHash($input, ['skip']), 'Hash parity');
}
$id = FakeSymconRuntime::createExistingVariable($parent, 'Errors', 'Errors', 3, '');
foreach (['first', 'second', 'third'] as $message) {
    SAEF_ScriptDiagnostics_AppendErrorRingBufferEntry($id, $message, 2);
}
checkLibrary(array_column(SAEF_ScriptDiagnostics_ReadErrorRingBuffer($id), 'message') === ['second', 'third'], 'FIFO');
try {
    SAEF_ScriptDiagnostics_AppendErrorRingBufferEntry($id, 'oversize', 101);
    throw new LogicException('Oversize not rejected');
} catch (InvalidArgumentException $expected) {
    checkLibrary(count(SAEF_ScriptDiagnostics_ReadErrorRingBuffer($id)) === 2, 'Changed after rejection');
}
