<?php
// Physische Fallback-Route, damit /admin-Unterseiten auch ohne Unterordner-Rewrite funktionieren.
$_SERVER['REQUEST_URI'] = '/admin/customers' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
require __DIR__ . '/../../index.php';
