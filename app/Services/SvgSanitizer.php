<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;
use RuntimeException;

final class SvgSanitizer
{
    private const FORBIDDEN_ELEMENTS = [
        'script'=>true, 'foreignobject'=>true, 'iframe'=>true, 'object'=>true, 'embed'=>true,
        'audio'=>true, 'video'=>true, 'canvas'=>true, 'link'=>true, 'meta'=>true,
        'animate'=>true, 'animatemotion'=>true, 'animatetransform'=>true, 'set'=>true, 'discard'=>true,
    ];

    public static function sanitizeFile(string $path): string
    {
        $source = file_get_contents($path);
        if (!is_string($source)) { throw new RuntimeException('SVG-Datei konnte nicht gelesen werden.'); }
        return self::sanitize($source);
    }

    public static function sanitize(string $source): string
    {
        if (!class_exists(DOMDocument::class)) {
            throw new RuntimeException('Die PHP-DOM-Erweiterung ist für sichere SVG-Uploads erforderlich.');
        }
        // Grafikprogramme (z. B. Illustrator) exportieren eine reine Standard-DOCTYPE ohne internen Teil.
        // Nur diese wird entfernt; die DTD wird nie geladen, interne Teile und Entitäten bleiben gesperrt.
        $source = (string)preg_replace('/<!DOCTYPE\s+svg(?:\s+PUBLIC\s+(?:"[^"<>\[\]]*"|\'[^\'<>\[\]]*\')\s+(?:"[^"<>\[\]]*"|\'[^\'<>\[\]]*\')|\s+SYSTEM\s+(?:"[^"<>\[\]]*"|\'[^\'<>\[\]]*\'))?\s*>/i', '', $source, 1);
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $source)) {
            throw new RuntimeException('SVG-Dokumente mit DTD oder Entitäten sind nicht erlaubt.');
        }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        try {
            $loaded = $document->loadXML($source, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $document->documentElement;
        if (!$loaded || !$root instanceof DOMElement || strtolower($root->localName) !== 'svg') {
            throw new RuntimeException('Die Datei ist kein gültiges SVG-Dokument.');
        }

        $elements = [];
        foreach ($document->getElementsByTagName('*') as $element) { $elements[] = $element; }
        foreach ($elements as $element) {
            if (!$element instanceof DOMElement) { continue; }
            $elementName = strtolower($element->localName);
            if (isset(self::FORBIDDEN_ELEMENTS[$elementName])
                || ($elementName === 'style' && self::dangerousStyle((string)$element->textContent))) {
                $element->parentNode?->removeChild($element);
                continue;
            }
            $attributes = [];
            foreach ($element->attributes as $attribute) { $attributes[] = $attribute; }
            foreach ($attributes as $attribute) {
                $name = strtolower($attribute->localName ?: $attribute->nodeName);
                $value = trim((string)$attribute->nodeValue);
                if (str_starts_with($name, 'on')
                    || (in_array($name, ['href', 'src'], true) && self::dangerousUrl($value))
                    || ($name === 'style' && self::dangerousStyle($value))) {
                    $element->removeAttributeNode($attribute);
                }
            }
        }
        $sanitized = $document->saveXML($root);
        if (!is_string($sanitized) || $sanitized === '') {
            throw new RuntimeException('SVG-Datei konnte nicht sicher serialisiert werden.');
        }
        return $sanitized;
    }

    private static function dangerousUrl(string $value): bool
    {
        $normalized = strtolower((string)(preg_replace('/[\x00-\x20]+/u', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''));
        if (preg_match('/^(?:javascript|vbscript|file):/i', $normalized)) { return true; }
        if (!str_starts_with($normalized, 'data:')) { return false; }
        return preg_match('#^data:image/(?:png|jpeg|jpg|gif|webp);base64,#i', $normalized) !== 1;
    }

    private static function dangerousStyle(string $value): bool
    {
        return preg_match('/(?:javascript\s*:|expression\s*\(|@import|url\s*\()/i', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) === 1;
    }
}
