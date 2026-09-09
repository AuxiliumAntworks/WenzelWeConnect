<?php
declare(strict_types=1);

namespace App\Http;

final class VatJsonResponse
{
    public static function send(array $payload): void {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
