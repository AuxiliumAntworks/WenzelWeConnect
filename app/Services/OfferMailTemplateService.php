<?php
declare(strict_types=1);

namespace App\Services;


final class OfferMailTemplateService
{
    public static function html(string $template, array $offer, array $user): string {
        $html = self::renderHtml($template, OfferMailTemplateDataService::values($offer, $user));
        return \App\Services\MailSignatureService::apply($html, $offer, $user);
    }

    public static function renderHtml(string $template, array $values): string
    {
        $isEditorJson = function_exists('editorjs_is_json') && editorjs_is_json($template);
        $template = MailEditorService::signatureLinebreaks($template, $isEditorJson ? '<br>' : "\n");
        $template = MailEditorService::applyMap($template, $values);
        return '<div style="'.MailStyleService::base().'">'.MailEditorService::html($template).'</div>';
    }

    public static function plain(string $template, array $offer, array $user): string {
        $template = \App\Services\MailEditorService::plain($template);
        $template = \App\Services\MailEditorService::signatureLinebreaks($template, "
");
        return strtr($template, \App\Services\OfferMailTemplateDataService::values($offer, $user));
    }
}
