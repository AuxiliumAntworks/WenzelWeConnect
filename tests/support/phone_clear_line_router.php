<?php
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/phone-fixture'){require __DIR__.'/phone_clear_line_page.php';return true;}
return false;
