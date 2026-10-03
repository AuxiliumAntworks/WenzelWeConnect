<?php
declare(strict_types=1);
namespace App\Services;

/** A session remembers only proof of an already opened link, never package data. */
final class TenderPublicLinkSession
{
    public static function hash(array $session, int $link, int $now): string
    {
        $grant = $session['tenant_tender_public_grants'][(string)$link] ?? null;
        if ($link < 1 || !is_array($grant) || !is_string($grant['token_hash'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $grant['token_hash'])
            || !is_int($grant['until'] ?? null) || $grant['until'] <= $now) {
            throw new \DomainException('Kundenlink-Freigabe nicht verfügbar.');
        }
        return $grant['token_hash'];
    }
}
