<?php
declare(strict_types=1);
$tenant = $argv[1] ?? null;
$argv[1] = 'scope=mine&responsible_user_id=7'.($tenant !== null ? '&tenant='.(int)$tenant : '');
require __DIR__.'/list_search_leads_page.php';
