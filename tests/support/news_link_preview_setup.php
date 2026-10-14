<?php
declare(strict_types=1);
// Existing fixture enforces the local socket-only synthetic MariaDB instance.
require __DIR__.'/news_preview_setup.php';
$p->exec(file_get_contents(dirname(__DIR__,2).'/_database/migrations/414_system_news_link.sql'));
