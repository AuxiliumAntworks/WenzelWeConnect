<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Nutzerentscheidung 09.11.2026: Hochgeladene SVGs werden beim Upload verweisfrei umgerechnet.
 * Ergebnis enthält weder href/src noch url(...) noch @import – auch keine internen Verweise.
 * Verlustfrei auflösbar: <use> (wird ausgeschrieben), <a> (Link entfällt, Inhalt bleibt),
 * Zuschnitt auf die gesamte Zeichenfläche (wirkungslos, entfällt) und unbenutzte Definitionen.
 * Alles andere (Verläufe, Muster, Filter, Masken, echter Zuschnitt, eingebettete Bilder) wird abgelehnt.
 */
final class SvgSelfContained
{
    private const XLINK = 'http://www.w3.org/1999/xlink';
    private const MAX_ELEMENTS = 20000;
    private const MAX_PASSES = 10;
    private const REFERENCE = '~\b(?:href|src)\s*=|url\s*\(|@import~i';
    private const DEFINITIONS = ['clippath','lineargradient','radialgradient','pattern','mask','filter','marker','symbol'];

    public static function fromFile(string $path): string
    {
        return self::convert(SvgSanitizer::sanitizeFile($path));
    }

    public static function fromUpload(string $source): string
    {
        return self::convert(SvgSanitizer::sanitize($source));
    }

    /** Erwartet bereits mit SvgSanitizer bereinigtes SVG. */
    public static function convert(string $sanitized): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadXML($sanitized, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $document->documentElement;
        if (!$loaded || !$root instanceof DOMElement || strtolower($root->localName) !== 'svg') {
            throw new RuntimeException('Die Datei ist kein gültiges SVG-Dokument.');
        }
        self::unwrapLinks($document);
        self::inlineUses($document);
        self::dropFullCanvasClips($document, $root);
        self::dropUnusedDefinitions($document);
        $result = $document->saveXML($root);
        if (!is_string($result) || $result === '') {
            throw new RuntimeException('SVG-Datei konnte nicht umgerechnet werden.');
        }
        if (preg_match(self::REFERENCE, $result) === 1) {
            throw new RuntimeException('Das SVG enthält Verweise (z. B. Farbverläufe, Muster, Filter, Masken, Zuschneidepfade oder eingebettete Bilder), die sich nicht verweisfrei umrechnen lassen. Bitte die Grafik ohne diese Effekte als SVG exportieren oder – wo zulässig – als PNG/JPEG hochladen.');
        }
        return $result;
    }

    private static function elements(DOMDocument $document, string $name = '*'): array
    {
        $list = [];
        foreach ($document->getElementsByTagName($name) as $element) { $list[] = $element; }
        if (count($list) > self::MAX_ELEMENTS) { throw new RuntimeException('Das SVG ist zu umfangreich.'); }
        return $list;
    }

    private static function hrefOf(DOMElement $element): ?string
    {
        if ($element->hasAttributeNS(self::XLINK, 'href')) { return trim($element->getAttributeNS(self::XLINK, 'href')); }
        if ($element->hasAttribute('href')) { return trim($element->getAttribute('href')); }
        return null;
    }

    private static function removeHref(DOMElement $element): void
    {
        if ($element->hasAttributeNS(self::XLINK, 'href')) { $element->removeAttributeNS(self::XLINK, 'href'); }
        if ($element->hasAttribute('href')) { $element->removeAttribute('href'); }
    }

    /** <a> ist eine Verknüpfung nach außen; die Darstellung bleibt als <g> erhalten. */
    private static function unwrapLinks(DOMDocument $document): void
    {
        foreach (self::elements($document) as $element) {
            if (!$element instanceof DOMElement || strtolower($element->localName) !== 'a') { continue; }
            $group = $document->createElementNS($element->namespaceURI ?: 'http://www.w3.org/2000/svg', 'g');
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->localName ?: $attribute->nodeName);
                if (in_array($name, ['href', 'target', 'download', 'ping', 'rel', 'hreflang', 'type', 'referrerpolicy'], true)) { continue; }
                $group->setAttribute($attribute->nodeName, $attribute->nodeValue ?? '');
            }
            while ($element->firstChild) { $group->appendChild($element->firstChild); }
            $element->parentNode?->replaceChild($group, $element);
        }
    }

    private static function byId(DOMDocument $document, string $id): ?DOMElement
    {
        $xpath = new DOMXPath($document);
        $nodes = $xpath->query('//*[@id='.self::xpathLiteral($id).']');
        return $nodes !== false && $nodes->length === 1 && $nodes->item(0) instanceof DOMElement ? $nodes->item(0) : null;
    }

    private static function xpathLiteral(string $value): string
    {
        if (!str_contains($value, "'")) { return "'".$value."'"; }
        if (!str_contains($value, '"')) { return '"'.$value.'"'; }
        return "concat('".str_replace("'", "',\"'\",'", $value)."')";
    }

    private static function inlineUses(DOMDocument $document): void
    {
        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $uses = array_filter(self::elements($document), static fn($e) => $e instanceof DOMElement && strtolower($e->localName) === 'use');
            if ($uses === []) { return; }
            foreach ($uses as $use) {
                $href = self::hrefOf($use) ?? '';
                if (!str_starts_with($href, '#') || strlen($href) < 2) { throw new RuntimeException('Das SVG verweist mit <use> auf eine fremde Ressource.'); }
                $target = self::byId($document, substr($href, 1));
                if ($target === null) { throw new RuntimeException('Das SVG verweist mit <use> auf ein fehlendes Element.'); }
                for ($node = $use; $node instanceof DOMElement; $node = $node->parentNode) {
                    if ($node->isSameNode($target)) { throw new RuntimeException('Das SVG enthält einen zirkulären <use>-Verweis.'); }
                }
                $group = $document->createElementNS($use->namespaceURI ?: 'http://www.w3.org/2000/svg', 'g');
                foreach (iterator_to_array($use->attributes) as $attribute) {
                    $name = strtolower($attribute->localName ?: $attribute->nodeName);
                    if (in_array($name, ['href', 'x', 'y', 'width', 'height', 'id'], true)) { continue; }
                    $group->setAttribute($attribute->nodeName, $attribute->nodeValue ?? '');
                }
                $x = (float)$use->getAttribute('x'); $y = (float)$use->getAttribute('y');
                if ($x != 0.0 || $y != 0.0) {
                    $group->setAttribute('transform', trim($group->getAttribute('transform').' translate('.self::number($x).' '.self::number($y).')'));
                }
                if (strtolower($target->localName) === 'symbol') {
                    if ($target->hasAttribute('viewBox')) { throw new RuntimeException('Das SVG verwendet skalierte Symbole (<symbol viewBox>), die sich nicht verweisfrei umrechnen lassen.'); }
                    foreach (iterator_to_array($target->childNodes) as $child) { $group->appendChild($child->cloneNode(true)); }
                } else {
                    $group->appendChild($target->cloneNode(true));
                }
                foreach (iterator_to_array($group->getElementsByTagName('*')) as $descendant) {
                    if ($descendant instanceof DOMElement) { $descendant->removeAttribute('id'); }
                }
                $use->parentNode?->replaceChild($group, $use);
            }
        }
        throw new RuntimeException('Das SVG enthält zu tief verschachtelte <use>-Verweise.');
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
    }

    /** Zuschnitt, der die gesamte Zeichenfläche umfasst, ist wirkungslos und entfällt. */
    private static function dropFullCanvasClips(DOMDocument $document, DOMElement $root): void
    {
        $canvas = self::canvas($root);
        foreach (self::elements($document) as $element) {
            if (!$element instanceof DOMElement || !$element->hasAttribute('clip-path')) { continue; }
            if (!preg_match('~\Aurl\(\s*["\']?#([^"\')\s]+)["\']?\s*\)\z~', trim($element->getAttribute('clip-path')), $match)) { continue; }
            $clip = self::byId($document, $match[1]);
            if ($canvas === null || $clip === null || strtolower($clip->localName) !== 'clippath' || !self::coversCanvas($clip, $canvas)) { continue; }
            $transformed = false;
            for ($node = $element; $node instanceof DOMElement; $node = $node->parentNode) {
                if ($node->hasAttribute('transform') && trim($node->getAttribute('transform')) !== '') { $transformed = true; break; }
            }
            if (!$transformed) { $element->removeAttribute('clip-path'); }
        }
    }

    /** @return array{0:float,1:float,2:float,3:float}|null */
    private static function canvas(DOMElement $root): ?array
    {
        $box = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')));
        if (is_array($box) && count($box) === 4 && array_filter($box, 'is_numeric') === $box) {
            return [(float)$box[0], (float)$box[1], (float)$box[2], (float)$box[3]];
        }
        $width = preg_replace('/px\z/', '', trim($root->getAttribute('width')));
        $height = preg_replace('/px\z/', '', trim($root->getAttribute('height')));
        return is_numeric($width) && is_numeric($height) ? [0.0, 0.0, (float)$width, (float)$height] : null;
    }

    private static function coversCanvas(DOMElement $clip, array $canvas): bool
    {
        if ($clip->hasAttribute('transform') || ($clip->hasAttribute('clipPathUnits') && $clip->getAttribute('clipPathUnits') !== 'userSpaceOnUse')) { return false; }
        $shapes = array_values(array_filter(iterator_to_array($clip->childNodes), static fn($n) => $n instanceof DOMElement));
        if (count($shapes) !== 1 || strtolower($shapes[0]->localName) !== 'rect' || $shapes[0]->hasAttribute('transform')) { return false; }
        $rect = $shapes[0];
        $values = [];
        foreach (['x', 'y', 'width', 'height'] as $name) {
            $raw = trim($rect->getAttribute($name));
            if ($raw === '') { $raw = '0'; }
            if (!is_numeric($raw)) { return false; }
            $values[$name] = (float)$raw;
        }
        [$minX, $minY, $width, $height] = $canvas;
        $epsilon = 1e-6;
        return $values['x'] <= $minX + $epsilon && $values['y'] <= $minY + $epsilon
            && $values['x'] + $values['width'] >= $minX + $width - $epsilon
            && $values['y'] + $values['height'] >= $minY + $height - $epsilon;
    }

    /** Nicht referenzierte Definitionen werden nicht gezeichnet und entfallen. */
    private static function dropUnusedDefinitions(DOMDocument $document): void
    {
        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $used = [];
            foreach (self::elements($document) as $element) {
                if (!$element instanceof DOMElement) { continue; }
                foreach ($element->attributes as $attribute) {
                    if (preg_match_all('~url\(\s*["\']?#([^"\')\s]+)~', (string)$attribute->nodeValue, $matches)) {
                        foreach ($matches[1] as $id) { $used[$id] = true; }
                    }
                }
                $href = self::hrefOf($element);
                if ($href !== null && str_starts_with($href, '#')) { $used[substr($href, 1)] = true; }
            }
            $removed = false;
            foreach (self::elements($document) as $element) {
                if (!$element instanceof DOMElement) { continue; }
                $inDefs = $element->parentNode instanceof DOMElement && strtolower($element->parentNode->localName) === 'defs'
                    && !in_array(strtolower($element->localName), ['style'], true);
                if (!$inDefs && !in_array(strtolower($element->localName), self::DEFINITIONS, true)) { continue; }
                if (!isset($used[$element->getAttribute('id')])) { $element->parentNode?->removeChild($element); $removed = true; }
            }
            foreach (self::elements($document, 'defs') as $defs) {
                $hasChild = false;
                foreach ($defs->childNodes as $child) { if ($child instanceof DOMElement) { $hasChild = true; break; } }
                if (!$hasChild) { $defs->parentNode?->removeChild($defs); $removed = true; }
            }
            if (!$removed) { return; }
        }
    }
}
