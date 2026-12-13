<?php
declare(strict_types=1);

// Offline only. This never writes to an installation or to an existing build.
if (PHP_SAPI !== 'cli' || function_exists('IPS_GetKernelDir')) {
    exit(2);
}

function inventory(string $path): array
{
    if (!is_dir($path) || is_link($path) || realpath($path) !== $path) {
        throw new RuntimeException("Missing or unsafe source tree: $path");
    }
    $result = [];
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($items as $file) {
        if ($file->isLink() || (!$file->isDir() && !$file->isFile())) {
            throw new RuntimeException('Unexpected file type');
        }
        if ($file->isFile()) {
            $name = substr($file->getPathname(), strlen($path) + 1);
            $result[$name] = hash_file('sha256', $file->getPathname());
        }
    }
    ksort($result);
    return $result;
}

function readMap(string $file): array
{
    if (is_link($file) || !is_file($file) || realpath($file) !== $file) {
        throw new RuntimeException("Missing or unsafe manifest: $file");
    }
    return json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
}

function verifySet(array $actual, array $expected): void
{
    ksort($actual);
    ksort($expected);
    if ($actual !== $expected) {
        $diff = array_keys(array_diff_assoc($expected, $actual) + array_diff_assoc($actual, $expected));
        throw new RuntimeException('Source mismatch: ' . implode(', ', $diff));
    }
}

function checkLayout(array $layout, array $shared): void
{
    foreach ($layout as $path => $role) {
        if (!in_array($role, ['shared', 'overlay'], true)
            || !preg_match('~^saef-(?:control-light|active-lights)/(?:[\w-]+/)*[\w-]+\.(?:php|json|css|html|js)$~D', $path)) {
            throw new RuntimeException('Invalid source mapping');
        }
    }
    $expected = array_filter($layout, static fn(string $role): bool => $role === 'shared');
    verifySet(array_fill_keys(array_keys($shared), 'shared'), $expected);
}

try {
    $mode = $argv[1] ?? '--shared';
    if ($argc > 2 || !in_array($mode, ['--shared', '--assemble', '--check'], true)) {
        throw new InvalidArgumentException('Use --shared, --assemble or --check.');
    }
    $layout = readMap(__DIR__ . '/layout.json');
    $private = dirname(__DIR__, 2) . '/private/lighting';
    $roots = ['shared' => __DIR__ . '/shared', 'overlay' => $private . '/overlay'];
    $shared = inventory($roots['shared']);
    checkLayout($layout, $shared);
    if ($mode === '--shared') {
        echo count($shared) . " shared files; installation-specific files not checked.\n";
        exit(0);
    }
    $baseline = readMap($private . '/baseline.local.json')['sha256'];
    $overlay = inventory($roots['overlay']);
    verifySet(array_fill_keys(array_keys($overlay), 'overlay'), array_filter(
        $layout, static fn(string $role): bool => $role === 'overlay'
    ));
    verifySet($shared + $overlay, $baseline);
    $target = $private . '/kernel';
    if ($mode === '--assemble') {
        if (file_exists($target) || is_link($target) || !mkdir($target, 0700)) {
            throw new RuntimeException('Build directory must be new; nothing overwritten.');
        }
        foreach ($layout as $name => $role) {
            $out = $target . '/modules/' . $name;
            if (!is_dir(dirname($out)) && !mkdir(dirname($out), 0700, true)) {
                throw new RuntimeException('Cannot create build directory');
            }
            $data = file_get_contents($roots[$role] . '/' . $name);
            if ($data === false || hash('sha256', $data) !== $baseline[$name]) {
                throw new RuntimeException('Source changed during assembly');
            }
            $stream = fopen($out, 'xb');
            if (!$stream || fwrite($stream, $data) !== strlen($data) || !fclose($stream)) {
                throw new RuntimeException("Incomplete build: $name");
            }
        }
    }
    verifySet(inventory($target . '/modules'), $baseline);
    echo count($baseline) . " files verified against private baseline.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
