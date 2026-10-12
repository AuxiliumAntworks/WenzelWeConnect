<?php
$path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
if(str_starts_with($path,'/assets/') || str_starts_with($path,'/vendor/')) { return false; }
require __DIR__.'/compact_log_page.php';
