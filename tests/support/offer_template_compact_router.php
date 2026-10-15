<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/assignment-test.js'){header('Content-Type: text/javascript');readfile(dirname(__DIR__).'/offer_template_assignment_browser_test.js');return;}
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
require __DIR__.'/offer_template_compact_page.php';
