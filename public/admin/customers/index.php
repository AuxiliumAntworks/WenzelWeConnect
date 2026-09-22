<?php
// Physische Fallback-Route, damit /system-Unterseiten auch ohne Unterordner-Rewrite funktionieren.
$_SERVER['REQUEST_URI'] = '/system/customers' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
require __DIR__ . '/../../index.php';
