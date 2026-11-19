<?php
declare(strict_types=1);

namespace App\Views;


final class OfferContactRenderer
{
    public static function companyPdfHtml(array $data): string {
        $central=$data['central'];$branches=$data['branches'];
        $baseFont=rtrim(rtrim(number_format((float)$data['baseFontSize'],2,'.',''),'0'),'.').'pt';
        // Bereits geprüfte Grafiken (Datenbank bzw. erfasster Mandanten-PDF-Stand), Nutzerauftrag 12.11.2026.
        $graphicsHtml=\App\Services\OfferPdfCompanyGraphics::html((array)($data['graphics']??[]));
        return (new ViewRenderer())->render('offers/contact/company-pdf',compact('central','branches','baseFont','graphicsHtml'));
    }

    public static function personsPdfHtml(array $rows, ?float $capturedContactFontSize = null, string $processorLabel = 'Innendienst'): string {
        if (!$rows) { return ''; }
        $groups=\App\Services\OfferContactDataService::groupPersons($rows, $processorLabel);
        return (new ViewRenderer())->render('offers/contact/persons-pdf',compact('groups','capturedContactFontSize'));
    }

    public static function bookingPdfHtml(array $rows, array $blockData = [], ?float $capturedContactFontSize = null, array $bookingTextOptions = []): string {
        if (!$rows) { return ''; }
        return (new ViewRenderer())->render('offers/contact/booking-pdf',compact('rows','blockData','capturedContactFontSize','bookingTextOptions'));
    }

    public static function bookingQrValue(array $row): string {
        $email = trim((string)($row['email'] ?? ''));
        return $email !== '' ? 'mailto:' . $email : '';
    }

    public static function bookingTextHtml(?string $value, array $options = []): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
            $html = function_exists('editorjs_html') ? editorjs_html($value, $options) : '';
            if (trim($html) !== '') { return $html; }
            return nl2br(htmlspecialchars(editorjs_plain_text($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }
        if ($value !== strip_tags($value)) { return $value; }
        return nl2br(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public static function bookingTextPlain(?string $value): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
            return function_exists('editorjs_plain_text') ? editorjs_plain_text($value) : '';
        }
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public static function normalizeDisplayLine(string $line): string {
        $line = html_entity_decode($line, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $line = str_replace(["\xC2\xA0", '&nbsp;'], ' ', $line);
        $line = strip_tags($line);
        $line = preg_replace('/\s*(?:·|\||,|\/)\s*(?:Innendienst|Außendienst|Kundenbetreuer)\s*(?=(?:·|\||,|\/)|$)/u', '', $line) ?? $line;
        $line = preg_replace('/^\s*(?:Innendienst|Außendienst|Kundenbetreuer)\s*(?:·|\||,|\/)?\s*/u', '', $line) ?? $line;
        $line = preg_replace('/\s*(?:·|\||,|\/)\s*(?:·|\||,|\/)\s*/u', ' · ', $line) ?? $line;
        $line = preg_replace('/[ \t]+/u', ' ', $line) ?? $line;
        return trim($line, " \t\n\r\0\x0B·|,/");
    }

    public static function displayLines(?array $contact): array {
        if (!$contact) { return []; }

        // Ansprechpartner-Abschnitte im PDF dürfen NICHT die vollständige User-/Mail-Signatur ausgeben.
        // Dort werden bewusst nur die fachlichen Kontaktdaten angezeigt.
        $lines = [];
        $name = trim((string)($contact['name'] ?? ''));
        if ($name !== '') { $lines[] = $name; }

        foreach (['function_title','role_title','email','phone','mobile'] as $field) {
            $value = trim((string)($contact[$field] ?? ''));
            if ($value !== '' && !in_array($value, $lines, true)) { $lines[] = $value; }
        }

        $lines = array_map([self::class, 'normalizeDisplayLine'], $lines);
        $lines = array_values(array_filter($lines, static fn(string $line): bool => $line !== ''));

        return $lines;
    }

    public static function childPdfHtml(array $b, array $blockData, array $offer, array $rows): string {
        if (!\App\Services\OfferBlockEditorRegistry::isContactPlaceholder($b)) { return ''; }
        $source = \App\Services\OfferContactBlockService::placeholderSource($b, $blockData);
        if ($source === 'contact_persons') { return self::personsPdfHtml($b['_contactPresentation']['persons'] ?? [], $b['_contactPresentation']['baseFontSize'] ?? null, $b['_contactPresentation']['processorLabel'] ?? 'Innendienst'); }
        if ($source === 'booking_contact') { return self::bookingPdfHtml($b['_contactPresentation']['booking'] ?? [], $blockData, $b['_contactPresentation']['baseFontSize'] ?? null, $b['_contactPresentation']['bookingTextOptions'] ?? []); }
        return self::companyPdfHtml($b['_contactPresentation']['company']);
    }

    public static function groupPdfHtml(array $blocks, array $offer, array $rows, array $contactBlock = [], ?\App\Services\OfferStructureLayout $layout = null, ?int $userId = null, ?array &$acceptanceTitles = null): string {
        /*
         * v1160: Kontakt-Gesamtbaustein robust rendern.
         * Ansprechpartner und Auftragskontakt sind fachliche Pflichtausgaben des
         * Kontaktbausteins. Bei Altangeboten koennen die technischen Child-Instanzen
         * fehlen oder durch Nummern-/Parent-Filter aus der Gruppe fallen. Deshalb wird
         * je Abschnitt zuerst ein vorhandener Child-Baustein gerendert; fehlt dieser,
         * rendert der Kontakt-Gesamtbaustein den jeweiligen Systeminhalt direkt.
         */
        $sections = \App\Services\OfferContactBlockService::sectionsForOutput($blocks, $contactBlock, $layout);
        $labels = \App\Services\OfferContactBlockService::orderedSectionLabels($layout);
        $sectionRows=[];
        foreach ($labels as $key=>$label) {
            $sectionRows[]=array_merge(['id'=>count($sectionRows)+1,'data_json'=>'{}'], (array)($sections[$key][0]??[]), ['section_key'=>$key]);
        }
        $orderedLabels=[];
        foreach (\App\Services\OfferManualOrder::rows($sectionRows) as $section) $orderedLabels[$section['section_key']]=$labels[$section['section_key']];
        $labels=$orderedLabels;
        $parentNumber = trim((string)($contactBlock['display_number'] ?? ''));
        $childNo = 1;
        $renderedSections = [];

        foreach ($labels as $key => $label) {
            if ($key === 'company' && !empty($rows['_contactPresentation']['company_hidden'])) { continue; }
            $inner = '';
            $childRows = (array)($sections[$key] ?? []);
            foreach ($childRows as $child) {
                $inner .= self::childPdfHtml($child, $child['_contactPresentation']['blockData'] ?? \App\Services\OfferBlockDataService::effectiveInstanceData($child), $offer, $rows);
            }

            // Direkter Fallback nur fuer echte Altangebote ohne technische Platzhalter.
            // Wurde ein Kontakt-Child bewusst aus dem Angebot entfernt, darf die
            // PDF-Sicherung den Abschnitt nicht erneut andrucken oder neu erzeugen.
            if (trim(strip_tags($inner)) === '' && !str_contains($inner, '<table')) {
                $offerIdForContact = (int)($offer['id'] ?? 0);
                $suppressed = !empty($rows['_contactPresentation']['suppressed'][$key]);
                if (!$suppressed) {
                    if ($key === 'company') {
                        $inner = self::companyPdfHtml($rows['_contactPresentation']['company']);
                    } elseif ($key === 'persons') {
                        $inner = self::personsPdfHtml($rows['_contactPresentation']['persons'] ?? [], $rows['_contactPresentation']['baseFontSize'] ?? null, $rows['_contactPresentation']['processorLabel'] ?? 'Innendienst');
                    } elseif ($key === 'booking') {
                        $inner = self::bookingPdfHtml($rows['_contactPresentation']['booking'] ?? [], [], $rows['_contactPresentation']['baseFontSize'] ?? null, $rows['_contactPresentation']['bookingTextOptions'] ?? []);
                    }
                }
            }

            if (trim(strip_tags($inner)) === '' && !str_contains($inner, '<table')) { continue; }
            $sectionTitle = ($parentNumber !== '' ? $parentNumber . '.' . $childNo . ' ' : '') . $label;
            $childNo++;
            $renderedSections[] = ['title'=>$sectionTitle, 'html'=>$inner];
        }

        foreach ($sections['acceptance'] ?? [] as $child) {
            $data = isset($child['_acceptanceHtml']) ? json_decode((string)($child['data_json'] ?? '{}'), true) : \App\Services\OfferBlockDataService::effectiveInstanceData($child);
            $inner = $child['_acceptanceHtml'] ?? OfferAcceptanceSignatureRenderer::bodyHtml($child, $data,
                static fn(string $content): string => OfferContentRenderer::htmlForPdf($content, $offer, (int)($offer['id'] ?? 0), null, null, $userId));
            $title = trim((string)($child['title'] ?? '')) ?: 'Schriftliche Angebotsannahme';
            $title = ($parentNumber !== '' ? $parentNumber.'.'.$childNo.' ' : '').$title;
            $acceptanceTitles[(int)$child['id']] = $title;
            $flow = \App\Services\OfferBlockPageFlowService::mode($child, $data);
            $renderedSections[] = ['title'=>$title, 'html'=>$inner,
                'break_before'=>in_array($flow, ['before','before_after'], true),
                'break_after'=>in_array($flow, ['after','before_after'], true)];
            $childNo++;
        }
        return (new ViewRenderer())->render('offers/contact/group-pdf', compact('renderedSections'));
    }

    public static function assignmentEditorHtml(array $data): string {
        return (new ViewRenderer())->render('offers/contact/assignment-editor',$data);
    }

    public static function customerDefaultCards(array $labels): string {
        return (new ViewRenderer())->render('offers/contact/customer-default-cards',compact('labels'));
    }
}
