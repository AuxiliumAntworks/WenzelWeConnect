<?php
namespace App\Http;
/** HTTP fixtures exercise their original explicit installation boundary. */
final class OfferModuleAccess
{
    public static function requireReady(): void { if (function_exists('require_offers_ready')) { \require_offers_ready(); } else { \App\Http\Controller\require_offers_ready(); } }
}
