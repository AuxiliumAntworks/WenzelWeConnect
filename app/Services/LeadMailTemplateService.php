<?php
declare(strict_types=1);

namespace App\Services;


final class LeadMailTemplateService
{
    public static function contentHtml(string $template, array $lead, array $user, string $comment = ''): string {
        $template = \App\Services\MailEditorService::applyMap($template, \App\Services\LeadMailTemplateDataService::values($lead, $user, $comment));
        return \App\Services\MailEditorService::html($template);
    }

    public static function html(string $template, array $lead, array $user, string $comment = ''): string {
        return '<div style="'.\App\Services\MailStyleService::base().'">'.\App\Services\LeadMailTemplateService::contentHtml($template, $lead, $user, $comment).'</div>';
    }
}
