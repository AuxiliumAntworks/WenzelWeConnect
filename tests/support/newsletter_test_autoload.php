<?php
spl_autoload_register(static function(string $c):void {if(str_starts_with($c,'App\\')){$p=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($p))require_once $p;}});
