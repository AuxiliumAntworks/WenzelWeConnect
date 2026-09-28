<?php
declare(strict_types=1);

namespace App\Views;

final class NewsletterMailRenderer
{
    public static function html(string $preview, int $mailWidth, string $innerPadding, string $contentHtml, string $footerText, string $unsubscribeUrl): string
    {
        return '<!doctype html><html><head><meta name="viewport" content="width=device-width"><style>@media(max-width:600px){.wc-newsletter-column{display:block!important;width:100%!important;padding:0 0 8px!important}.wc-newsletter-column:last-child{padding-bottom:0!important}}</style></head><body style="margin:0;font-family:Arial,sans-serif"><div style="display:none;max-height:0;overflow:hidden">'.htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="'.$mailWidth.'" cellspacing="0" cellpadding="0" style="max-width:'.$mailWidth.'px;width:100%;background:#fff;border-radius:8px"><tr><td style="padding:'.$innerPadding.'">'.$contentHtml.'<div style="margin:32px 0 0;padding-top:16px;border-top:1px solid #d9dde3;font-size:12px;color:#697080">'.$footerText.'<div>Sie möchten diese Informationen nicht mehr erhalten? <a href="'.htmlspecialchars($unsubscribeUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">Newsletter abbestellen</a>.</div></div></td></tr></table></td></tr></table></body></html>';
    }
}
