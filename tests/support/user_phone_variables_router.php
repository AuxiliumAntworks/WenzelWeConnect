<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/phone-fixture'){require __DIR__.'/user_phone_variables_page.php';return true;}
return false;
