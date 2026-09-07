<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    require_login();$pdo=Database::pdo();$userId=(int)(current_user_id()??0);$connectionId=(int)($_GET['connection_id']??0);
    try{$connection=\App\Services\M365ProfileService::connection($pdo,$userId,$connectionId);if(!$connection||(int)$connection['id']!==$connectionId)throw new RuntimeException('Microsoft-Verbindung nicht gefunden.');$access=\App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,$connectionId);$photo=\App\Services\GraphClient::binary('https://graph.microsoft.com/v1.0/me/photo/%24value',$access);$mime=strtolower(trim(explode(';',(string)$photo['content_type'])[0]));if(!in_array($mime,['image/jpeg','image/png','image/gif','image/webp'],true))$mime='image/jpeg';header('Content-Type: '.$mime);header('Cache-Control: private, max-age=300');header('X-Content-Type-Options: nosniff');echo $photo['body'];exit;}
    catch(Throwable $e){http_response_code(404);exit;}

};
