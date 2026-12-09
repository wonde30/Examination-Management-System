<?php

declare(strict_types=1);

$base = dirname(__DIR__);
$failures = 0;
$count = 0;
foreach (['app', 'bootstrap', 'config', 'database', 'routes', 'tests', 'scripts'] as $directory) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/'.$directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR)) {
            continue;
        }
        $command = escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file->getPathname());
        exec($command.' 2>&1', $output, $status);
        $count++;
        if ($status !== 0) {
            fwrite(STDERR, implode(PHP_EOL, $output).PHP_EOL);
            $failures++;
        }
        $output = [];
    }
}
echo "Linted {$count} PHP files; {$failures} failures.".PHP_EOL;
exit($failures === 0 ? 0 : 1);
