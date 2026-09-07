<?php
declare(strict_types=1);

namespace App\Views;

use App\Core\Database;
use PDO;

final class OfferContactRenderer
{
    public static function companyPdfHtml(): string {
        $data = \App\Services\OfferContactDataService::companyData();
        $pdfSettings = \App\Services\OfferContactDataService::companyPdfSettings();
        $central = $data['central'];
        $branches = $data['branches'];
        $baseFontSize = \App\Services\OfferPdfSettingsService::baseFontSize();
        $baseFont = rtrim(rtrim(number_format($baseFontSize, 2, '.', ''), '0'), '.').'pt';

        return (new ViewRenderer())->render('offers/contact/company-pdf', compact('central', 'branches', 'baseFont'));
    }

    public static function personsPdfHtml(?int $offerId = null, array $outputData = []): string {
        $rows = \App\Services\OfferContactAssignmentService::personsForPdf(Database::pdo(), $offerId, $outputData);
        if (!$rows) { return ''; }
        $groups = \App\Services\OfferContactDataService::groupPersons($rows);
        return (new ViewRenderer())->render('offers/contact/persons-pdf', compact('groups'));
    }

    public static function bookingPdfHtml(?int $offerId = null, array $blockData = []): string {
        $rows = \App\Services\OfferContactDataService::bookingRowsForPdf($offerId);
        if (!$rows) { return ''; }
        return (new ViewRenderer())->render('offers/contact/booking-pdf', compact('rows', 'blockData'));
    }

    public static function bookingQrValue(array $row): string {
        $email = trim((string)($row['email'] ?? ''));
        return $email !== '' ? 'mailto:' . $email : '';
    }

    public static function bookingTextHtml(?string $value): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
            $html = function_exists('editorjs_html') ? editorjs_html($value) : '';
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
        $line = preg_replace('/\s*(?:·|\||,|\/)\s*(?:Innendienst|Außendienst)\s*(?=(?:·|\||,|\/)|$)/u', '', $line) ?? $line;
        $line = preg_replace('/^\s*(?:Innendienst|Außendienst)\s*(?:·|\||,|\/)?\s*/u', '', $line) ?? $line;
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
        if ($source === 'contact_persons') { return self::personsPdfHtml((int)($offer['id'] ?? 0), $blockData); }
        if ($source === 'booking_contact') { return self::bookingPdfHtml((int)($offer['id'] ?? 0), $blockData); }
        return self::companyPdfHtml();
    }

    public static function groupPdfHtml(array $blocks, array $offer, array $rows, array $contactBlock = []): string {
        /*
         * v1160: Kontakt-Gesamtbaustein robust rendern.
         * Ansprechpartner und Auftragskontakt sind fachliche Pflichtausgaben des
         * Kontaktbausteins. Bei Altangeboten koennen die technischen Child-Instanzen
         * fehlen oder durch Nummern-/Parent-Filter aus der Gruppe fallen. Deshalb wird
         * je Abschnitt zuerst ein vorhandener Child-Baustein gerendert; fehlt dieser,
         * rendert der Kontakt-Gesamtbaustein den jeweiligen Systeminhalt direkt.
         */
        $sections = \App\Services\OfferContactBlockService::sectionsForOutput($blocks, $contactBlock);
        $labels = ['company'=>'Unternehmen', 'persons'=>'Ansprechpartner', 'booking'=>'Auftragskontakt'];
        $parentNumber = trim((string)($contactBlock['display_number'] ?? ''));
        $childNo = 1;
        $renderedSections = [];

        foreach ($labels as $key => $label) {
            $inner = '';
            $childRows = (array)($sections[$key] ?? []);
            foreach ($childRows as $child) {
                $inner .= self::childPdfHtml($child, \App\Services\OfferBlockDataService::effectiveInstanceData($child), $offer, $rows);
            }

            // Direkter Fallback nur fuer echte Altangebote ohne technische Platzhalter.
            // Wurde ein Kontakt-Child bewusst aus dem Angebot entfernt, darf die
            // PDF-Sicherung den Abschnitt nicht erneut andrucken oder neu erzeugen.
            if (trim(strip_tags($inner)) === '' && !str_contains($inner, '<table')) {
                $offerIdForContact = (int)($offer['id'] ?? 0);
                $suppressed = \App\Services\OfferContactBlockService::childDeletedOrSuppressed(Database::pdo(), $offerIdForContact, (string)$key);
                if (!$suppressed) {
                    if ($key === 'company') {
                        $inner = self::companyPdfHtml();
                    } elseif ($key === 'persons') {
                        $inner = self::personsPdfHtml($offerIdForContact);
                    } elseif ($key === 'booking') {
                        $inner = self::bookingPdfHtml($offerIdForContact, []);
                    }
                }
            }

            if (trim(strip_tags($inner)) === '' && !str_contains($inner, '<table')) { continue; }
            $sectionTitle = ($parentNumber !== '' ? $parentNumber . '.' . $childNo . ' ' : '') . $label;
            $childNo++;
            $renderedSections[] = ['title'=>$sectionTitle, 'html'=>$inner];
        }

        return (new ViewRenderer())->render('offers/contact/group-pdf', compact('renderedSections'));
    }

    public static function assignmentEditorHtml(PDO $pdo, int $offerId, array $offer, ?int $userId): string {
        $roles = \App\Services\OfferContactRoleService::config($pdo, $offer);
        $isPureDailyPriceOffer = $offerId > 0 && \App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId);
        // Bereichsleiter werden nicht mehr manuell gewählt, sondern ausschließlich
        // aus den gewählten Disponenten abgeleitet.
        unset($roles['area_lead']);
        $state = \App\Services\OfferContactAssignmentService::state($pdo, $offerId, $offer, $userId);
        $selected = $state['contacts'];
        $pdf = $state['pdf'];
        $derivedAreaLeadContexts = $isPureDailyPriceOffer
            ? []
            : \App\Services\OfferContactAreaService::leadContextsForDispatchers($pdo, (array)($selected['dispatcher'] ?? []));
        $canManageSales=\App\Services\SalesAssignmentPolicy::canManage();
        return (new ViewRenderer())->render('offers/contact/assignment-editor', compact('canManageSales','roles','isPureDailyPriceOffer','selected','pdf','derivedAreaLeadContexts'));
    }

    public static function customerDefaultCards(PDO $pdo, array $customer): string {
        $labels = \App\Services\OfferContactDefaultService::customerDefaultLabels($pdo, $customer);
        return (new ViewRenderer())->render('offers/contact/customer-default-cards', compact('labels'));
    }
}
