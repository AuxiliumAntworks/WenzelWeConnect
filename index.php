<?php
declare(strict_types=1);
// Fallback fuer Hosting-Setups, bei denen der Webroot versehentlich auf das Projektverzeichnis zeigt.
// Empfohlen bleibt: Domain-Root auf /public setzen.
require __DIR__ . '/public/index.php';
