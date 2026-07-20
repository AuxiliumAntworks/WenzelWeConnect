<?php

declare(strict_types=1);

$command = escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/tools/lint-legacy-route-permissions.php');
$output = [];
$exitCode = 0;
exec($command, $output, $exitCode);
if ($exitCode !== 0) {
    fwrite(STDERR, implode("\n", $output)."\n");
    exit(1);
}
fwrite(STDOUT, implode("\n", $output)."\n");
