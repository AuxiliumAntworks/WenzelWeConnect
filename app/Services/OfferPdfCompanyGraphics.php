<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use InvalidArgumentException;
use Mpdf\Mpdf;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Grafiken (.svg/.pdf) am Ende des Angebotsbausteins „Unternehmen“ (Nutzerauftrag 12.11.2026).
 * Gemeinsam für Wenzel- und Mandanten-PDF-Weg: Upload-Prüfung, HTML-Ausgabe und mPDF-Anbindung.
 * SVG wird als Bild gesetzt; von PDF-Dateien wird ausschließlich Seite 1 als Vektorgrafik im
 * Textfluss gesetzt (Breite in % der Inhaltsbreite, linksbündig, je Grafik eigene Zeile).
 */
final class OfferPdfCompanyGraphics
{
    public const MAX_BYTES = 5242880;
    public const MAX_COUNT = 10;
    public const MIN_WIDTH = 10;
    public const MAX_WIDTH = 100;
    public const MIME_SVG = 'image/svg+xml';
    public const MIME_PDF = 'application/pdf';
    private const PDF_KEY_PREFIX = 'wc-company-graphic-pdf-';

    /** @return array{mime_type:string,bytes:string} Gespeichert werden ausschließlich die geprüften (bei SVG bereinigten) Bytes. */
    public static function prepareUpload(string $bytes, string $filename): array
    {
        if (strlen($bytes) < 5 || strlen($bytes) > self::MAX_BYTES) throw new InvalidArgumentException('Grafiken dürfen höchstens 5 MB groß sein.');
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($extension === 'pdf') {
            self::assertSinglePagePdf($bytes);
            $mime = self::MIME_PDF;
        } elseif ($extension === 'svg') {
            if (str_starts_with($bytes, '%PDF-') || !mb_check_encoding($bytes, 'UTF-8')) throw new InvalidArgumentException('Die Datei „'.$filename.'“ ist kein gültiges SVG-Dokument.');
            try { $bytes = SvgSanitizer::sanitize($bytes); }
            catch (\RuntimeException $error) { throw new InvalidArgumentException('Die Datei „'.$filename.'“ ist kein gültiges SVG-Dokument.', 0, $error); }
            self::assertNoExternalSvgReferences($bytes, $filename);
            if (strlen($bytes) > self::MAX_BYTES) throw new InvalidArgumentException('Grafiken dürfen höchstens 5 MB groß sein.');
            $mime = self::MIME_SVG;
        } else {
            throw new InvalidArgumentException('Bitte nur SVG- oder PDF-Dateien hochladen.');
        }
        // Dieselbe Ausgabe wie im Angebots-PDF: nicht darstellbare Grafiken werden nicht gespeichert.
        $graphic = self::item($mime, 100, $bytes);
        try {
            $pdf = new Mpdf();
            $pdf->showImageErrors = true;
            $html = self::html([$graphic]);
            self::register($pdf, [$graphic], $html);
            $pdf->WriteHTML($html);
            $pdf->Output('', 'S');
        } catch (\Throwable $error) {
            throw new InvalidArgumentException('Die Grafik „'.$filename.'“ kann im PDF nicht dargestellt werden.', 0, $error);
        }
        return ['mime_type' => $mime, 'bytes' => $bytes];
    }

    /** Ausgabeeintrag; Inhalt und Fingerabdruck reisen gemeinsam (auch im Mandanten-PDF-Stand). */
    public static function item(string $mime, int $width, string $bytes): array
    {
        return ['mime_type' => $mime, 'width_percent' => $width, 'sha256' => hash('sha256', $bytes), 'content_base64' => base64_encode($bytes)];
    }

    /** Prüft gespeicherte/erfasste Einträge vor der Ausgabe; manipulierte Inhalte brechen ab. */
    public static function normalize(mixed $graphics): array
    {
        if ($graphics === null) return [];
        if (!is_array($graphics) || !array_is_list($graphics) || count($graphics) > self::MAX_COUNT) throw new DomainException('Ungültige Grafiken im Firmenkontakt.');
        $result = [];
        foreach ($graphics as $graphic) {
            if (!is_array($graphic) || array_diff(array_keys($graphic), ['mime_type', 'width_percent', 'sha256', 'content_base64'])) throw new DomainException('Ungültige Grafik im Firmenkontakt.');
            $mime = $graphic['mime_type'] ?? null; $width = $graphic['width_percent'] ?? null; $hash = $graphic['sha256'] ?? null;
            $bytes = is_string($graphic['content_base64'] ?? null) ? base64_decode($graphic['content_base64'], true) : false;
            if (!in_array($mime, [self::MIME_SVG, self::MIME_PDF], true) || !is_int($width) || $width < self::MIN_WIDTH || $width > self::MAX_WIDTH
                || !is_string($hash) || $bytes === false || strlen($bytes) > self::MAX_BYTES || !hash_equals($hash, hash('sha256', $bytes))) {
                throw new DomainException('Grafik im Firmenkontakt ist beschädigt.');
            }
            $result[] = self::item($mime, $width, $bytes);
        }
        return $result;
    }

    /** Linksbündig, je Grafik eine eigene Zeile, Breite in % der Inhaltsbreite. */
    public static function html(array $graphics): string
    {
        $html = '';
        foreach ($graphics as $graphic) {
            $source = $graphic['mime_type'] === self::MIME_PDF
                ? self::PDF_KEY_PREFIX.$graphic['sha256']
                : 'data:image/svg+xml;base64,'.$graphic['content_base64'];
            $html .= '<div class="wenzel-company-graphic" style="margin:4mm 0 0 0;text-align:left;"><img src="'.htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" style="width:'.(int)$graphic['width_percent'].'%;" alt=""></div>';
        }
        return $html;
    }

    /**
     * Seite 1 einer PDF-Grafik wird importiert und als Formobjekt unter ihrem Bildschlüssel
     * hinterlegt. mPDF setzt sie dann wie ein SVG-Bild (Fluss, Breite, Seitenumbruch); das
     * Formobjekt verweist über die gemeinsamen Ressourcen auf die importierte Seite.
     * Nur Grafiken, die im HTML tatsächlich vorkommen, werden importiert.
     */
    public static function register(Mpdf $pdf, array $graphics, string $html): void
    {
        foreach ($graphics as $graphic) {
            if (($graphic['mime_type'] ?? '') !== self::MIME_PDF) continue;
            $key = self::PDF_KEY_PREFIX.$graphic['sha256'];
            if (isset($pdf->formobjects[$key]) || !str_contains($html, $key)) continue;
            $bytes = base64_decode((string)$graphic['content_base64'], true);
            if ($bytes === false || !hash_equals((string)$graphic['sha256'], hash('sha256', $bytes))) throw new DomainException('Grafik im Firmenkontakt ist beschädigt.');
            $pdf->setSourceFile(StreamReader::createByString($bytes));
            $page = $pdf->importPage(1);
            $size = $pdf->getTemplateSize($page);
            $name = $pdf->getImportedPages()[$page]['id'] ?? null;
            $width = (float)($size['width'] ?? 0) * Mpdf::SCALE; $height = (float)($size['height'] ?? 0) * Mpdf::SCALE;
            if (!is_string($name) || $width <= 0 || $height <= 0) throw new DomainException('Grafik im Firmenkontakt ist nicht darstellbar.');
            // SVG-Formobjekte zeichnen von der Oberkante nach unten (Höhe negativ).
            $pdf->formobjects[$key] = ['x' => 0, 'y' => 0, 'w' => $width, 'h' => -$height,
                'data' => sprintf('q 1 0 0 1 0 %.3F cm /%s Do Q', -$height, $name), 'type' => 'svg', 'i' => count($pdf->formobjects) + 1];
        }
    }

    private static function assertSinglePagePdf(string $bytes): void
    {
        if (!str_starts_with($bytes, '%PDF-') || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== self::MIME_PDF) throw new InvalidArgumentException('Bitte eine gültige PDF-Datei hochladen.');
        try {
            $pdf = new Mpdf();
            $count = $pdf->setSourceFile(StreamReader::createByString($bytes));
            if ($count !== 1) throw new InvalidArgumentException('Bitte eine einseitige PDF-Datei verwenden.');
            $pdf->importPage(1);
        } catch (InvalidArgumentException $error) { throw $error;
        } catch (\Throwable $error) {
            throw new InvalidArgumentException('Die PDF-Datei ist nicht importierbar. Bitte ein unverschlüsseltes PDF verwenden.', 0, $error);
        }
    }

    /** PDF-Erzeugung lädt keine externen Inhalte: nur interne Verweise (#…) und eingebettete Rasterbilder. */
    private static function assertNoExternalSvgReferences(string $svg, string $filename): void
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try { $document->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        foreach ($document->getElementsByTagName('*') as $element) {
            foreach ($element->attributes ?? [] as $attribute) {
                $name = strtolower($attribute->localName ?: $attribute->nodeName);
                $value = trim((string)$attribute->nodeValue);
                if (in_array($name, ['href', 'src'], true) && $value !== '' && !str_starts_with($value, '#') && !preg_match('#^data:image/(?:png|jpeg|jpg|gif|webp);base64,#i', $value)) {
                    throw new InvalidArgumentException('Die SVG-Datei „'.$filename.'“ enthält externe Verweise. Bitte eine eigenständige SVG-Datei verwenden.');
                }
            }
        }
    }
}
