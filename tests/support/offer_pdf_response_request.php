<?php
declare(strict_types=1);
namespace App\Http {
    function header_remove(): void { $GLOBALS['pdf_headers']=[]; }
    function header(string $header): void { $GLOBALS['pdf_headers'][]=$header; }
}
namespace {
    require __DIR__.'/../../app/bootstrap.php';
    $input=json_decode((string)file_get_contents('php://stdin'),true,512,JSON_THROW_ON_ERROR);
    register_shutdown_function(static function():void{fwrite(STDERR,json_encode($GLOBALS['pdf_headers']??[]));});
    ob_start();echo 'Outer warning Ä';ob_start();echo 'Inner warning';
    try { App\Http\PdfResponse::stream(base64_decode($input['bytes']),(string)$input['filename'],(bool)$input['inline']); }
    catch(Throwable $e){echo $e->getMessage();}
}
