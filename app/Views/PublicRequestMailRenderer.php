<?php
declare(strict_types=1);

namespace App\Views;

final class PublicRequestMailRenderer
{
    public static function customerHtml(array $appearance): string
    {
        extract($appearance, EXTR_SKIP);
        return '<div style="margin:0;padding:0;font-family:Montserrat,Arial,sans-serif;color:#111429;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:24px 0;"><tr><td align="center"><table role="presentation" width="760" cellspacing="0" cellpadding="0" style="max-width:760px;width:100%;background:#ffffff;border:1px solid #dfe5ec;border-radius:18px;overflow:hidden;"><tr><td style="padding:24px 28px;background:#111429;"><img src="'.e($logoUrl).'" alt="Wenzel Logistics" style="height:'.(int)$logoHeight.'px;width:auto;max-width:280px;display:block;border:0;"></td></tr><tr><td style="padding:26px 28px 8px;"><div style="display:inline-block;background:'.e($primary).';color:#111429;border-radius:999px;padding:6px 12px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;">'.e($eyebrow).'</div><h1 style="font-size:24px;line-height:1.25;margin:18px 0 12px;color:#111429;">Ihre '.e($requestKind).' wurde übermittelt</h1><div style="'.\App\Services\MailStyleService::base('1.65').';color:#273044;">'.$body.'</div></td></tr><tr><td style="padding:10px 28px 24px;">'.$summary.'</td></tr>'.(isset($footer) ? MailFooterRenderer::row($footer['html']) : '<tr><td style="padding:18px 28px;background:#f7f9fb;color:#657084;font-size:13px;line-height:1.5;border-top:1px solid #dfe5ec;">Bei Rückfragen nennen Sie bitte die Referenz <strong>'.e($token).'</strong>.</td></tr>').'</table></td></tr></table></div>';
    }

    public static function internalHtml(array $appearance): string
    {
        extract($appearance, EXTR_SKIP);
        return '<div style="font-family:Montserrat,Arial,sans-serif;color:#111429;padding:22px;"><div style="max-width:760px;margin:0 auto;background:#fff;border:1px solid #dfe5ec;border-radius:18px;overflow:hidden;"><div style="padding:22px 26px;background:#111429;color:#fff;"><div style="font-size:13px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;color:#bde58a;">'.e($eyebrow).'</div><h1 style="font-size:22px;line-height:1.25;margin:8px 0 0;color:#fff;">Neue '.e($requestKind).' über öffentliches Formular</h1></div><div style="padding:22px 26px;"><p style="'.\App\Services\MailStyleService::base('1.6').';margin:0 0 16px;color:#273044;">Eine neue '.e($requestKind).' wurde über das öffentliche Formular erfasst.</p>'.$summary.'<p style="margin:20px 0 0;"><a href="'.e($leadUrl).'" style="display:inline-block;background:#82BC21;color:#111429;text-decoration:none;border-radius:999px;padding:10px 16px;font-weight:800;">Lead im System öffnen</a></p></div>'.(!empty($footer['html'])?'<table role="presentation" width="100%">'.MailFooterRenderer::row($footer['html']).'</table>':'').'</div></div>';
    }
}
