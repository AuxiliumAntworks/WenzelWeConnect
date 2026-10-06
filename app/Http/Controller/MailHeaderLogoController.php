<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Services\TenantMailHeaderLogoService;

final class MailHeaderLogoController extends AbstractController
{
    public function show(): string
    {
        $scope=filter_var($_GET['tenant']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        $sha=is_string($_GET['v']??null)?$_GET['v']:'';
        $asset=$scope===false?null:(new TenantMailHeaderLogoService(Database::pdo()))->published($scope,$sha);
        header('X-Content-Type-Options: nosniff');
        if(!$asset){http_response_code(404);header('Cache-Control: no-store');return '';}
        header('Content-Type: '.$asset['mime_type']);
        header('Cache-Control: public, max-age=31536000, immutable');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        return $asset['contents'];
    }
}
