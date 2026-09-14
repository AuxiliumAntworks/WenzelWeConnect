<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class ImprovementSuggestionController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function create(): void { $this->service->handle('improvement-suggestion-create'); }
    public function screenshot(): void { $this->service->handle('improvement-suggestion-screenshot'); }

    public function replyImage(): void
    {
        require_login();
        \App\Auth\Auth::requirePermission('settings.view');
        if (!current_user_is_sysadmin()) { http_response_code(403); return; }
        try {
            $image = (new \App\Services\ImprovementReplyImageService())->find(
                \App\Core\Database::pdo(), (int)($_GET['reply_id'] ?? 0), (int)($_GET['image'] ?? -1)
            );
        } catch (\DomainException) { http_response_code(404); return; }
        header('Content-Type: '.$image['mime']);
        header('Content-Length: '.filesize($image['path']));
        header('Content-Disposition: inline; filename="antwort-bild.'.($image['mime'] === 'image/jpeg' ? 'jpg' : 'png').'"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        readfile($image['path']);
    }
}
