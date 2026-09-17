<?php
declare(strict_types=1);
namespace App\Views;

use DOMDocument;
use DOMElement;

final class LeadImportedMailRenderer
{
    public static function render(array $mail): string
    {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<section class="w-lead-imported-mail"><dl class="w-lead-imported-mail__headers">';
        foreach (['mail_subject'=>'Betreff', 'mail_from'=>'Von', 'mail_to'=>'An', 'mail_cc'=>'CC'] as $key=>$label) {
            $value = trim((string)($mail[$key] ?? ''));
            if ($value !== '') { $html .= '<div><dt>'.$label.'</dt><dd>'.$escape($value).'</dd></div>'; }
        }
        if (!empty($mail['mail_date'])) {
            $html .= '<div><dt>Datum</dt><dd>'.$escape(date('d.m.Y H:i', strtotime((string)$mail['mail_date']))).'</dd></div>';
        }
        $html .= '</dl><iframe class="w-lead-imported-mail__body" title="Importierte E-Mail: '.$escape((string)($mail['mail_subject'] ?? '')).'" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" loading="lazy" srcdoc="'.$escape(self::document((string)($mail['body_html'] ?? ''))).'"></iframe></section>';
        return $html;
    }

    public static function document(string $html): string
    {
        // Keep mail layout within an isolated document. Never execute mail content.
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try { $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        $remove = ['script','iframe','frame','frameset','object','embed','form','input','button','textarea','select','meta','link','base','svg','math','video','audio','source','template'];
        foreach (iterator_to_array($dom->getElementsByTagName('*')) as $element) {
            if (!$element instanceof DOMElement) { continue; }
            $tag = strtolower($element->tagName);
            if (in_array($tag, $remove, true)) { $element->parentNode?->removeChild($element); continue; }
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                if (str_starts_with($name, 'on') || in_array($name, ['srcdoc','srcset','action','formaction','ping','background','target'], true)) { $element->removeAttribute($attribute->name); }
            }
            if ($element->hasAttribute('href')) {
                $href = trim($element->getAttribute('href'));
                if ($tag !== 'a' || !preg_match('~^(https?://|mailto:|tel:)~i', $href)) { $element->removeAttribute('href'); }
                else { $element->setAttribute('target', '_blank'); $element->setAttribute('rel', 'noopener noreferrer'); }
            }
            if ($element->hasAttribute('src')) {
                $src = trim($element->getAttribute('src'));
                if ($tag !== 'img' || !preg_match('~^(https://|data:image/(?:png|jpeg|gif|webp|bmp);base64,)~i', $src)) { $element->removeAttribute('src'); }
            }
        }
        $content = '';
        foreach ($dom->getElementsByTagName('head') as $head) {
            foreach ($head->getElementsByTagName('style') as $style) { $content .= $dom->saveHTML($style); }
        }
        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body) { foreach ($body->childNodes as $node) { $content .= $dom->saveHTML($node); } }
        return '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'none\'; img-src data: https:; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html{background:#fff}body{margin:0;padding:16px;color:#222;font:14px/1.5 Arial,sans-serif;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{max-width:100%}</style></head><body>'.$content.'</body></html>';
    }
}
