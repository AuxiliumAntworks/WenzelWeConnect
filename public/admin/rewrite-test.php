<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
echo "Admin rewrite physical file: OK\n";
echo "PHP: " . PHP_VERSION . "\n";
echo "SCRIPT_FILENAME: " . ($_SERVER['SCRIPT_FILENAME'] ?? '') . "\n";
echo "REQUEST_URI: " . ($_SERVER['REQUEST_URI'] ?? '') . "\n";
