<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\OfferCommentService;

final class OfferCommentRenderer
{
    public static function contentHtml(?string $value, string $emptyHtml = '<span class="w-muted">Kein Text gespeichert.</span>'): string
    {
        $value = trim((string)$value);
        if ($value === '') { return $emptyHtml; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
            if (function_exists('editorjs_has_visible_content') && !editorjs_has_visible_content($value)) { return $emptyHtml; }
            $html = function_exists('editorjs_html') ? trim((string)editorjs_html($value)) : '';
            if ($html !== '') { return '<div class="w-editor-content">'.$html.'</div>'; }
        }
        $plain = OfferCommentService::plainText($value);
        return $plain !== '' ? '<div class="w-editor-content">'.nl2br(e($plain)).'</div>' : $emptyHtml;
    }

    public static function render(int $offerId, array $offerNotes, array $offerCommentLeads, string $csrfField, bool $canNote = true, bool $canLead = true): string
    {
        foreach ($offerNotes as &$note) {
            $note['content_html'] = self::contentHtml((string)($note['note_text'] ?? ''), '<span class="w-muted">Kein Notiztext gespeichert.</span>');
            $note['created_label'] = self::dateTime($note['created_at'] ?? '');
        }
        unset($note);
        foreach ($offerCommentLeads as &$lead) {
            $lead['content_html'] = self::contentHtml((string)($lead['description'] ?? ''), '<span class="w-muted">Kein Kommentartext gespeichert.</span>');
            $lead['created_label'] = self::dateTime($lead['created_at'] ?? '');
        }
        unset($lead);
        return (new ViewRenderer())->render('offers/comments', compact('offerId', 'offerNotes', 'offerCommentLeads', 'csrfField', 'canNote', 'canLead'));
    }

    private static function dateTime(mixed $value): string
    {
        $value = trim((string)$value);
        if ($value === '' || $value === '0000-00-00 00:00:00' || $value === '0000-00-00') { return '—'; }
        $timestamp = strtotime($value);
        return $timestamp ? date('d.m.Y H:i', $timestamp) : $value;
    }
}
