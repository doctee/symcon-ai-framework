<?php

declare(strict_types=1);

function failPackageBuilder(string $message): never
{
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
}

function assertPackageBuilder(bool $condition, string $message): void
{
    if (!$condition) {
        failPackageBuilder($message);
    }
}

/**
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function runPackageBuilderProcess(array $command): array
{
    $process = proc_open(
        $command,
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        failPackageBuilder('Cannot start package builder test process.');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    return [
        'exitCode' => $exitCode,
        'stdout' => $stdout === false ? '' : $stdout,
        'stderr' => $stderr === false ? '' : $stderr,
    ];
}

function removePackageBuilderTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($path);
}

$root = dirname(__DIR__, 2);
$builderPath = $root . '/tools/build-symcon-deployment-package.php';
$moduleBuilderPath = $root . '/tools/build-symcon-module-deployment-package.php';

$temporaryRoot = sys_get_temp_dir() . '/saef-package-contract-' . bin2hex(random_bytes(8));
if (!mkdir($temporaryRoot, 0700)) {
    failPackageBuilder('Cannot reserve a private test directory.');
}
$filesetRoot = $temporaryRoot . '/fileset';
try {
    mkdir($filesetRoot . '/helpers', 0700, true);
    file_put_contents($filesetRoot . '/bootstrap.php', "<?php\nrequire_once __DIR__ . '/helpers/Example.php';\n");
    file_put_contents($filesetRoot . '/helpers/Example.php', "<?php\nfunction SAEF_Example(): void {}\n");
    $bootstrapPath = $temporaryRoot . '/System.Locals.ips.php';
    $oldToken = '.oldx-filesets/saef-old-fileset/bootstrap.php';
    $newToken = '.saef-filesets/saef-new-fileset/bootstrap.php';
    file_put_contents($bootstrapPath, "<?php\nrequire '{$oldToken}';\n");

    $packages = [];
    for ($index = 0; $index < 2; $index++) {
        $packagePath = $temporaryRoot . "/candidate-{$index}.zip";
        $planPath = $temporaryRoot . "/plan-{$index}.local.json";
        file_put_contents(
            $planPath,
            json_encode(
                [
                    'formatVersion' => 1,
                    'deploymentId' => 'saef-test-release',
                    'targetDirectoryName' => 'saef-new-fileset',
                    'filesetPath' => $filesetRoot,
                    'bootstrapSnapshotPath' => $bootstrapPath,
                    'oldToken' => $oldToken,
                    'newToken' => $newToken,
                    'requiredRuntimeFunctions' => [
                        'ExampleRequiredFunction',
                        'SAEF_EnsureVariable',
                    ],
                    'outputPath' => $packagePath,
                ],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ) . "\n"
        );
        $build = runPackageBuilderProcess([PHP_BINARY, $builderPath, $planPath]);
        assertPackageBuilder(
            $build['exitCode'] === 0,
            'Deployment package build failed: ' . trim($build['stderr'])
        );
        $result = json_decode($build['stdout'], true, flags: JSON_THROW_ON_ERROR);
        assertPackageBuilder($result['deploymentId'] === 'saef-test-release', 'Builder returned wrong identity.');
        assertPackageBuilder($result['fileCount'] === 2, 'Builder returned wrong file count.');
        assertPackageBuilder($result['packageSha256'] === hash_file('sha256', $packagePath), 'Package hash differs.');
        $packages[] = $packagePath;
    }

    assertPackageBuilder(
        file_get_contents($packages[0]) === file_get_contents($packages[1]),
        'Independent deployment package builds are not deterministic.'
    );
    $invalidPlanPath = $temporaryRoot . '/invalid-token-plan.local.json';
    $invalidPackagePath = $temporaryRoot . '/invalid-token.zip';
    $invalidPlan = json_decode((string) file_get_contents($planPath), true, flags: JSON_THROW_ON_ERROR);
    $invalidPlan['newToken'] = 'x.saef-filesets/saef-new-fileset/bootstrap.php';
    $invalidPlan['outputPath'] = $invalidPackagePath;
    file_put_contents(
        $invalidPlanPath,
        json_encode($invalidPlan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
    );
    $invalidBuild = runPackageBuilderProcess([PHP_BINARY, $builderPath, $invalidPlanPath]);
    assertPackageBuilder(
        $invalidBuild['exitCode'] !== 0 && !file_exists($invalidPackagePath),
        'Builder accepted a candidate token outside the exact managed fileset path contract.'
    );
    $archive = new ZipArchive();
    assertPackageBuilder($archive->open($packages[0]) === true, 'Cannot open generated deployment package.');
    try {
        $names = [];
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);
            assertPackageBuilder(is_string($name), 'Generated package contains an unnamed entry.');
            $names[] = $name;
        }
        assertPackageBuilder(
            $names === ['deployment.json', 'fileset/bootstrap.php', 'fileset/helpers/Example.php'],
            'Generated package membership or order is invalid.'
        );
        $manifest = json_decode((string) $archive->getFromName('deployment.json'), true, flags: JSON_THROW_ON_ERROR);
        assertPackageBuilder(
            $manifest['bootstrap']['expectedActiveSha256'] === hash_file('sha256', $bootstrapPath),
            'Manifest active bootstrap hash is invalid.'
        );
        assertPackageBuilder(
            $manifest['bootstrap']['expectedCandidateSha256'] === hash(
                'sha256',
                str_replace($oldToken, $newToken, (string) file_get_contents($bootstrapPath))
            ),
            'Manifest candidate bootstrap hash is invalid.'
        );
        assertPackageBuilder(
            $manifest['runtimeHealth']['requiredFunctions'] === [
                'ExampleRequiredFunction',
                'SAEF_EnsureVariable',
            ],
            'Manifest runtime health contract is invalid.'
        );
    } finally {
        $archive->close();
    }

    $moduleRoot = $temporaryRoot . '/module';
    mkdir($moduleRoot . '/ExampleModule', 0700, true);
    $libraryGuid = '{11111111-2222-3333-4444-555555555555}';
    file_put_contents(
        $moduleRoot . '/library.json',
        json_encode(['id' => $libraryGuid, 'name' => 'Synthetic'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n"
    );
    file_put_contents(
        $moduleRoot . '/ExampleModule/module.json',
        json_encode(['id' => '{AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE}'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n"
    );
    file_put_contents($moduleRoot . '/ExampleModule/module.php', "<?php\ndeclare(strict_types=1);\n");
    $transactionPath = $temporaryRoot . '/module-transaction.local.json';
    file_put_contents(
        $transactionPath,
        json_encode(
            [
                'formatVersion' => 1,
                'adapterProfile' => 'saef-synthetic-module-v1',
                'state' => ['rollbackPreparation' => 'adapter-required'],
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n"
    );
    $modulePackages = [];
    for ($index = 0; $index < 2; $index++) {
        $modulePackagePath = $temporaryRoot . "/module-candidate-{$index}.zip";
        $modulePlanPath = $temporaryRoot . "/module-plan-{$index}.local.json";
        file_put_contents(
            $modulePlanPath,
            json_encode(
                [
                    'formatVersion' => 1,
                    'deploymentId' => 'saef-synthetic-module-release',
                    'targetDirectoryName' => 'saef-synthetic-module-package',
                    'modulePath' => $moduleRoot,
                    'moduleTargetId' => 'saef-synthetic-module',
                    'libraryGuid' => strtolower($libraryGuid),
                    'transactionContractPath' => $transactionPath,
                    'outputPath' => $modulePackagePath,
                ],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ) . "\n"
        );
        $moduleBuild = runPackageBuilderProcess([PHP_BINARY, $moduleBuilderPath, $modulePlanPath]);
        assertPackageBuilder(
            $moduleBuild['exitCode'] === 0,
            'Standalone module deployment package build failed: ' . trim($moduleBuild['stderr'])
        );
        $moduleResult = json_decode($moduleBuild['stdout'], true, flags: JSON_THROW_ON_ERROR);
        assertPackageBuilder(
            $moduleResult['deploymentKind'] === 'standalone-module'
                && $moduleResult['moduleTargetId'] === 'saef-synthetic-module'
                && $moduleResult['fileCount'] === 3
                && $moduleResult['packageSha256'] === hash_file('sha256', $modulePackagePath),
            'Standalone module deployment builder returned an invalid identity.'
        );
        $modulePackages[] = $modulePackagePath;
    }
    assertPackageBuilder(
        file_get_contents($modulePackages[0]) === file_get_contents($modulePackages[1]),
        'Independent standalone module deployment package builds are not deterministic.'
    );

    $moduleArchive = new ZipArchive();
    assertPackageBuilder(
        $moduleArchive->open($modulePackages[0]) === true,
        'Cannot open generated standalone module deployment package.'
    );
    try {
        $moduleNames = [];
        for ($index = 0; $index < $moduleArchive->numFiles; $index++) {
            $name = $moduleArchive->getNameIndex($index);
            assertPackageBuilder(is_string($name), 'Standalone module package contains an unnamed entry.');
            $moduleNames[] = $name;
        }
        assertPackageBuilder(
            $moduleNames === [
                'deployment.json',
                'module-transaction.json',
                'module/ExampleModule/module.json',
                'module/ExampleModule/module.php',
                'module/library.json',
            ],
            'Standalone module package membership or order is invalid.'
        );
        $moduleManifest = json_decode(
            (string) $moduleArchive->getFromName('deployment.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        assertPackageBuilder(
            $moduleManifest['deploymentKind'] === 'standalone-module'
                && $moduleManifest['module']['targetId'] === 'saef-synthetic-module'
                && $moduleManifest['module']['libraryGuid'] === $libraryGuid
                && preg_match('/^[a-f0-9]{64}$/', $moduleManifest['module']['packageIdentitySha256']) === 1
                && $moduleManifest['module']['transactionContractSha256'] === hash(
                    'sha256',
                    (string) $moduleArchive->getFromName('module-transaction.json')
                ),
            'Standalone module manifest is invalid.'
        );
    } finally {
        $moduleArchive->close();
    }

    $invalidModulePlanPath = $temporaryRoot . '/invalid-module-plan.local.json';
    $invalidModulePackagePath = $temporaryRoot . '/invalid-module.zip';
    $invalidModulePlan = json_decode(
        (string) file_get_contents($temporaryRoot . '/module-plan-1.local.json'),
        true,
        flags: JSON_THROW_ON_ERROR
    );
    $invalidModulePlan['libraryGuid'] = '{99999999-2222-3333-4444-555555555555}';
    $invalidModulePlan['outputPath'] = $invalidModulePackagePath;
    file_put_contents(
        $invalidModulePlanPath,
        json_encode($invalidModulePlan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
    );
    $invalidModuleBuild = runPackageBuilderProcess([PHP_BINARY, $moduleBuilderPath, $invalidModulePlanPath]);
    assertPackageBuilder(
        $invalidModuleBuild['exitCode'] !== 0 && !file_exists($invalidModulePackagePath),
        'Standalone module builder accepted a divergent library identity.'
    );

    // Exercise both real distributions with an inert transaction, independent of any installed adapter.
    foreach (['saef-owntracks-position-map', 'saef-media-carousel'] as $target) {
        $path = $root . '/dist/symcon/' . $target . '-module';
        $library = json_decode((string) file_get_contents($path . '/library.json'), true, flags: JSON_THROW_ON_ERROR);
        $plan = json_decode((string) file_get_contents($modulePlanPath), true, flags: JSON_THROW_ON_ERROR);
        $plan['modulePath'] = $path;
        $plan['moduleTargetId'] = $target;
        $plan['libraryGuid'] = $library['id'];
        $plan['outputPath'] = $temporaryRoot . '/' . $target . '.zip';
        $planPath = $temporaryRoot . '/' . $target . '.json';
        file_put_contents($planPath, json_encode($plan, JSON_THROW_ON_ERROR));
        $build = runPackageBuilderProcess([PHP_BINARY, $moduleBuilderPath, $planPath]);
        assertPackageBuilder($build['exitCode'] === 0, $target . ': ' . $build['stderr']);
        $result = json_decode($build['stdout'], true, flags: JSON_THROW_ON_ERROR);
        assertPackageBuilder(
            $result['moduleTargetId'] === $target
                && preg_match('/^[a-f0-9]{64}$/D', $result['packageIdentitySha256']) === 1,
            'Invalid package identity for ' . $target
        );
        $zip = new ZipArchive();
        assertPackageBuilder($zip->open($plan['outputPath']) === true, 'Cannot inspect ' . $target);
        try {
            assertPackageBuilder(
                $zip->getFromName('module-transaction.json') === file_get_contents($transactionPath),
                'Unexpected packaged transaction for ' . $target
            );
        } finally {
            $zip->close();
        }
    }
} finally {
    removePackageBuilderTree($temporaryRoot);
}

fwrite(STDOUT, "PASS: Deterministic local packages and module identities verified.\n");
