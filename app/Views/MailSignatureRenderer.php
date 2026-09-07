<?php
declare(strict_types=1);

namespace App\Views;

final class MailSignatureRenderer
{
    public static function html(string $textHtml, string $logoUrl, int $logoHeight, string $style): string
    {
        $html = '<div class="w-mail-signature" style="'.$style.'">';
        if ($logoUrl !== '') {
            $html .= '<div style="margin:0 0 10px 0;"><img src="'.htmlspecialchars($logoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" alt="Wenzel" style="height:'.(int)$logoHeight.'px;max-width:260px;width:auto;display:block;border:0;outline:none;text-decoration:none;"></div>';
        }
        if ($textHtml !== '') {
            $html .= '<div style="color:#111429;">'.$textHtml.'</div>';
        }
        $html .= '</div>';
        return $html;
    }
}
