<?php
declare(strict_types=1);
// Fallback fuer /admin/, wenn der Webroot nicht direkt auf /public zeigt.
if (($_SERVER['REQUEST_URI'] ?? '') === '/admin/index.php') {
    $_SERVER['REQUEST_URI'] = '/admin';
}
require __DIR__ . '/../public/index.php';
