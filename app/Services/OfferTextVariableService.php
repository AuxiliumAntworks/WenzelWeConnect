<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Throwable;

final class OfferTextVariableService
{
    /** Request-local replacement maps; only active while one PDF document is composed. */
    private static ?array $renderCache = null;

    /** Resolves each offer/user variable map once for the enclosed render; the cache ends with it. */
    public static function withRenderCache(callable $render): mixed {
        if (self::$renderCache !== null) { return $render(); }
        self::$renderCache = [];
        try {
            return $render();
        } finally {
            self::$renderCache = null;
        }
    }

    public static function contactLastName(array $offer): string {
        return trim((string)($offer['contact_last_name'] ?? $offer['last_name'] ?? ''));
    }

    public static function contactTitle(array $offer): string {
        return trim((string)($offer['contact_title'] ?? $offer['title'] ?? ''));
    }

    public static function contactSalutationValue(array $offer): string {
        $salutation = strtolower(trim((string)($offer['contact_salutation'] ?? $offer['salutation'] ?? '')));
        $salutation = str_replace(['ä','ö','ü','ß'], ['ae','oe','ue','ss'], $salutation);
        return $salutation;
    }

    public static function salutationContacts(array $offer): array {
        $offerId = (int)($offer['id'] ?? $offer['offer_id'] ?? 0);
        if ($offerId > 0) {
            try {
                $contacts = \App\Services\OfferCustomerContactService::forOffer(Database::pdo(), $offerId);
                if ($contacts) { return $contacts; }
            } catch (Throwable $e) {
                error_log('Offer customer salutation contacts failed for offer '.$offerId.': '.$e->getMessage());
            }
        }
        return [$offer];
    }

    public static function personalSalutationClause(array $contact, bool $first): string {
        $salutation = self::contactSalutationValue($contact);
        $lastName = self::contactLastName($contact);
        $title = self::contactTitle($contact);
        $namePart = trim(($title !== '' ? $title.' ' : '').$lastName);
        $prefix = $first ? 'Sehr geehrte' : 'sehr geehrte';

        if (in_array($salutation, ['frau','female','mrs','ms'], true) && $namePart !== '') {
            return $prefix.' Frau '.$namePart;
        }
        if (in_array($salutation, ['herr','male','mr'], true) && $namePart !== '') {
            return ($first ? 'Sehr geehrter' : 'sehr geehrter').' Herr '.$namePart;
        }

        $firstName = trim((string)($contact['contact_first_name'] ?? $contact['first_name'] ?? ''));
        $fullName = trim(($title !== '' ? $title.' ' : '').$firstName.' '.$lastName);
        return $fullName !== '' ? (($first ? 'Guten Tag ' : 'guten Tag ').$fullName) : '';
    }

    public static function salutationFormal(array $offer, bool $withComma = false, ?array $capturedContacts = null): string {
        $contacts = $capturedContacts ?? self::salutationContacts($offer);
        if (count($contacts) > 1) {
            $clauses = [];
            foreach ($contacts as $contact) {
                $clause = self::personalSalutationClause($contact, !$clauses);
                if ($clause !== '') { $clauses[] = $clause; }
            }
            if ($clauses) { return implode(', ', $clauses).($withComma ? ',' : ''); }
        }
        $salutation = self::contactSalutationValue($offer);
        $lastName = self::contactLastName($offer);
        $title = self::contactTitle($offer);
        $namePart = trim(($title !== '' ? $title . ' ' : '') . $lastName);

        if (in_array($salutation, ['frau','female','mrs','ms'], true) && $namePart !== '') {
            return 'Sehr geehrte Frau ' . $namePart . ($withComma ? ',' : '');
        }
        if (in_array($salutation, ['herr','male','mr'], true) && $namePart !== '') {
            return 'Sehr geehrter Herr ' . $namePart . ($withComma ? ',' : '');
        }
        return 'Sehr geehrte Damen und Herren' . ($withComma ? ',' : '');
    }

    public static function salutationShort(array $offer): string {
        $salutation = self::contactSalutationValue($offer);
        $lastName = self::contactLastName($offer);
        $title = self::contactTitle($offer);
        $namePart = trim(($title !== '' ? $title . ' ' : '') . $lastName);
        if (in_array($salutation, ['frau','female','mrs','ms'], true) && $namePart !== '') { return 'Frau ' . $namePart; }
        if (in_array($salutation, ['herr','male','mr'], true) && $namePart !== '') { return 'Herr ' . $namePart; }
        return '';
    }

    public static function salutation(array $offer): string {
        // Abwärtskompatibel: bestehender Platzhalter enthält weiterhin das Komma.
        return self::salutationFormal($offer, true);
    }

    /** Briefanrede des Kunden inklusive abschließendem Komma. */
    public static function letterSalutation(array $offer): string {
        return self::salutationFormal($offer, true);
    }

    /** Ergänzt für jede Variable beide unterstützten Schreibweisen: {xyz} und {{xyz}}. */
    public static function withBraceAliases(array $map): array {
        // Canonical tenant names and historical Wenzel names resolve identically.
        // Canonical values win, including against custom variables with a reserved name.
        foreach ($map as $token => $value) {
            if (preg_match('/^(\{\{?)wenzel([._][^{}]+)(\}\}?)$/', (string)$token, $match)) {
                $canonical = $match[1].'mandant'.$match[2].$match[3];
                if (!array_key_exists($canonical, $map)) $map[$canonical] = $value;
            }
        }
        foreach ($map as $token => $value) {
            if (preg_match('/^(\{\{?)mandant([._][^{}]+)(\}\}?)$/', (string)$token, $match)) {
                $map[$match[1].'wenzel'.$match[2].$match[3]] = $value;
            }
        }
        $expanded = $map;
        foreach ($map as $token => $value) {
            $token = (string)$token;
            if (preg_match('/^\{\{([^{}]+)\}\}$/', $token, $match)) {
                $alias = '{'.$match[1].'}';
            } elseif (preg_match('/^\{([^{}]+)\}$/', $token, $match)) {
                $alias = '{{'.$match[1].'}}';
            } else {
                continue;
            }
            if (!array_key_exists($alias, $expanded)) {
                $expanded[$alias] = $value;
            }
        }
        return $expanded;
    }

    public static function placeholderMap(array $offer, ?int $offerId, ?int $userId): array {
        $contactName = trim((($offer['contact_title'] ?? '') ? $offer['contact_title'].' ' : '').($offer['contact_first_name'] ?? '').' '.($offer['contact_last_name'] ?? ''));
        $wenzelContact = \App\Services\OfferContactDefaultService::defaultContact($offerId);
        $wenzelProcessor = \App\Services\OfferSignatureService::contactForRole($offerId, 'processor', $userId);
        $wenzelSales = \App\Services\OfferSignatureService::contactForRole($offerId, 'sales', $userId);
        $signature = \App\Views\OfferSignatureRenderer::plain($offerId);
        $processorSignature = \App\Views\OfferSignatureRenderer::plainForRole($offerId, 'processor', false, $userId);
        $salesSignature = \App\Views\OfferSignatureRenderer::plainForRole($offerId, 'sales', false, $userId);
        $validityRevocable = \App\Services\OfferValidityRevocation::flagged($offer) ? \App\Services\OfferValidityRevocation::text(\App\Core\Database::pdo(), $offer) : '';
        $map = [
            '{{customer_briefanrede}}' => self::letterSalutation($offer),
            '{{customer_letter_salutation}}' => self::letterSalutation($offer),
            '{{customer_salutation}}' => self::salutation($offer),
            '{{kunde_anrede}}' => self::salutation($offer),
            '{{customer_salutation_formal}}' => self::salutationFormal($offer, false),
            '{{customer_salutation_formal_comma}}' => self::salutationFormal($offer, true),
            '{{customer_salutation_short}}' => self::salutationShort($offer),
            '{{customer_lastname}}' => self::contactLastName($offer),
            '{{customer_name}}' => (string)($offer['customer_name'] ?? ''),
            '{{kunde}}' => (string)($offer['customer_name'] ?? ''),
            '{{customer_contact_name}}' => $contactName,
            '{{kundenansprechpartner}}' => $contactName,
            '{{offer_number}}' => (string)($offer['offer_number'] ?? ''),
            '{{angebotsnummer}}' => (string)($offer['offer_number'] ?? ''),
            '{{project_name}}' => (string)($offer['project_name'] ?? ''),
            '{{projekt}}' => (string)($offer['project_name'] ?? ''),
            '{{mandant_signature}}' => $signature,
            '{{mandant_signatur}}' => $signature,
            '{mandant.signature}' => $signature,
            '{{mandant_signatur_innendienst}}' => $processorSignature,
            '{{mandant_innendienst_signatur}}' => $processorSignature,
            '{{mandant.signatur.innendienst}}' => $processorSignature,
            '{{mandant.innendienst.signatur}}' => $processorSignature,
            '{{mandant_signature_processor}}' => $processorSignature,
            '{mandant.signatur.innendienst}' => $processorSignature,
            '{mandant.innendienst.signatur}' => $processorSignature,
            '{mandant.signature.processor}' => $processorSignature,
            '{{mandant_signatur_aussendienst}}' => $salesSignature,
            '{{mandant_aussendienst_signatur}}' => $salesSignature,
            '{{mandant.signatur.aussendienst}}' => $salesSignature,
            '{{mandant.aussendienst.signatur}}' => $salesSignature,
            '{{mandant_signature_sales}}' => $salesSignature,
            '{mandant.signatur.aussendienst}' => $salesSignature,
            '{mandant.aussendienst.signatur}' => $salesSignature,
            '{mandant.signature.sales}' => $salesSignature,
            '{{mandant_contact_name}}' => (string)($wenzelContact['name'] ?? ''),
            '{{mandant_ansprechpartner}}' => (string)($wenzelContact['name'] ?? ''),
            '{{mandant_contact_email}}' => (string)($wenzelContact['email'] ?? ''),
            '{{mandant_contact_phone}}' => (string)(($wenzelContact['phone'] ?? '') ?: ($wenzelContact['mobile'] ?? '')),
            '{{mandant_innendienst_name}}' => \App\Services\OfferSignatureService::contactValue($wenzelProcessor, 'name'),
            '{{mandant_innendienst_funktion}}' => \App\Services\OfferSignatureService::contactValue($wenzelProcessor, 'role_title'),
            '{{mandant_innendienst_abteilung}}' => \App\Services\OfferSignatureService::contactValue($wenzelProcessor, 'department'),
            '{{mandant_innendienst_email}}' => \App\Services\OfferSignatureService::contactValue($wenzelProcessor, 'email'),
            '{{mandant_innendienst_telefon}}' => \App\Services\OfferSignatureService::contactValue($wenzelProcessor, 'phone'),
            '{{mandant_innendienst_mobil}}' => \App\Services\OfferSignatureService::contactMobileOrPhone($wenzelProcessor),
            '{{mandant_aussendienst_name}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'name'),
            '{{mandant_aussendienst_funktion}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'role_title'),
            '{{mandant_aussendienst_anrede}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'salutation'),
            '{{mandant_aussendienst_nachname}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'last_name'),
            '{{mandant_aussendienst_vorname}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'first_name'),
            '{{mandant_aussendienst_abteilung}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'department'),
            '{{mandant_aussendienst_email}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'email'),
            '{{mandant_aussendienst_telefon}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'phone'),
            '{{mandant_aussendienst_mobil}}' => \App\Services\OfferSignatureService::contactValue($wenzelSales, 'mobile'),
            '{customer.name}' => (string)($offer['customer_name'] ?? ''),
            '{customer.contact_name}' => $contactName,
            '{customer.briefanrede}' => self::letterSalutation($offer),
            '{customer.letter_salutation}' => self::letterSalutation($offer),
            '{customer.salutation_formal}' => self::salutationFormal($offer, false),
            '{customer.salutation_formal_comma}' => self::salutationFormal($offer, true),
            '{customer.salutation_short}' => self::salutationShort($offer),
            '{customer.lastname}' => self::contactLastName($offer),
            '{customer.email}' => (string)($offer['contact_email'] ?? ''),
            '{offer.number}' => (string)($offer['offer_number'] ?? ''),
            '{offer.title}' => (string)($offer['title'] ?? ''),
            '{offer.project_name}' => (string)($offer['project_name'] ?? ''),
            '{offer.date}' => (string)($offer['offer_date'] ?? ''),
            '{offer.valid_until}' => (string)($offer['valid_until'] ?? ''),
            '{offer.valid_until_revocable}' => $validityRevocable,
            '{offer.version}' => (string)($offer['version_label'] ?? ''),
            '{user.name}' => (string)($wenzelContact['name'] ?? ''),
            '{user.email}' => (string)($wenzelContact['email'] ?? ''),
            '{user.mobile}' => (string)($wenzelContact['mobile'] ?? ''),
            '{user.phone}' => (string)(($wenzelContact['phone'] ?? '') ?: ($wenzelContact['mobile'] ?? '')),
            '{{customer.name}}' => (string)($offer['customer_name'] ?? ''),
            '{{customer.contact_name}}' => $contactName,
            '{{customer.briefanrede}}' => self::letterSalutation($offer),
            '{{customer.letter_salutation}}' => self::letterSalutation($offer),
            '{{customer.salutation_formal}}' => self::salutationFormal($offer, false),
            '{{customer.salutation_formal_comma}}' => self::salutationFormal($offer, true),
            '{{customer.salutation_short}}' => self::salutationShort($offer),
            '{{customer.lastname}}' => self::contactLastName($offer),
            '{{customer.email}}' => (string)($offer['contact_email'] ?? ''),
            '{{offer.number}}' => (string)($offer['offer_number'] ?? ''),
            '{{offer.title}}' => (string)($offer['title'] ?? ''),
            '{{offer.project_name}}' => (string)($offer['project_name'] ?? ''),
            '{{offer.date}}' => (string)($offer['offer_date'] ?? ''),
            '{{offer.valid_until}}' => (string)($offer['valid_until'] ?? ''),
            '{{offer.valid_until_revocable}}' => $validityRevocable,
            '{{offer.version}}' => (string)($offer['version_label'] ?? ''),
        ];
        // Reserve both generations of tenant tokens before adding custom values.
        $map += array_filter(self::withBraceAliases($map), static fn(string $token): bool =>
            preg_match('/^\{\{?(?:mandant|wenzel)[._]/', $token) === 1, ARRAY_FILTER_USE_KEY);
        $map += self::globalVariableMap();
        return self::withBraceAliases($map);
    }

    public static function globalVariablesReady(): bool {
        try {
            $pdo = Database::pdo();
            return \App\Core\DatabaseSchema::cachedTableExists($pdo, 'global_text_variables');
        } catch (Throwable) { return false; }
    }

    public static function globalPlainValue(mixed $value): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
            return trim(editorjs_plain_text($value));
        }
        return $value;
    }

    public static function globalVariableMap(): array {
        $map = [];
        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'global_text_variables')) { return $map; }
            $rows = $pdo->query('SELECT variable_key, variable_value FROM global_text_variables WHERE is_active=1 ORDER BY sort_order, variable_key')->fetchAll();
            foreach ($rows as $row) {
                $key = trim((string)($row['variable_key'] ?? ''));
                if ($key === '') { continue; }
                $value = self::globalPlainValue($row['variable_value'] ?? '');
                $map['{'.$key.'}'] = $value;
                $map['{{'.$key.'}}'] = $value;
            }
        } catch (Throwable) {}
        return $map;
    }

    /** Zentrales Verzeichnis der dynamisch vom System aufgelösten Textvariablen. */
    public static function systemVariableCatalog(): array {
        return [
            ['category'=>'Benutzer', 'key'=>'user.phone', 'display'=>'{user.phone}', 'label'=>'Telefon (Festnetz)', 'example'=>'+43 316 000000', 'description'=>'Telefonnummer des im jeweiligen Textkontext verwendeten Benutzers bzw. Angebotskontakts; in Angebotstexten wie bisher ersatzweise dessen Mobilnummer.'],
            ['category'=>'Benutzer', 'key'=>'user.mobile', 'display'=>'{user.mobile}', 'label'=>'Mobiltelefon', 'example'=>'+43 664 000000', 'description'=>'Separate Mobilnummer des im jeweiligen Textkontext verwendeten Benutzers bzw. Angebotskontakts.'],
            ['category'=>'Kunde', 'key'=>'customer_briefanrede', 'display'=>'{customer_briefanrede}', 'label'=>'Briefanrede des Kunden', 'example'=>'Sehr geehrte Frau Dr. Muster,', 'description'=>'Aus Anrede, Titel und Nachname des im Angebot gewählten Kunden-Ansprechpartners. Ohne passenden Ansprechpartner: Sehr geehrte Damen und Herren,'],
            ['category'=>'Kunde', 'key'=>'customer.name', 'display'=>'{customer.name}', 'label'=>'Unternehmensname', 'example'=>'Muster GmbH', 'description'=>'Name des Unternehmens bzw. Angebotsempfängers.'],
            ['category'=>'Kunde', 'key'=>'customer.contact_name', 'display'=>'{customer.contact_name}', 'label'=>'Ansprechpartner', 'example'=>'Dr. Maria Muster', 'description'=>'Vollständiger Name des im Angebot gewählten Kunden-Ansprechpartners.'],
            ['category'=>'Kunde', 'key'=>'customer.email', 'display'=>'{customer.email}', 'label'=>'E-Mail-Adresse', 'example'=>'maria.muster@example.at', 'description'=>'E-Mail-Adresse des Kunden-Ansprechpartners.'],
            ['category'=>'Kunde', 'key'=>'customer.salutation_formal', 'display'=>'{customer.salutation_formal}', 'label'=>'Formelle Anrede ohne Komma', 'example'=>'Sehr geehrte Frau Dr. Muster', 'description'=>'Formelle Anrede ohne abschließendes Komma.'],
            ['category'=>'Kunde', 'key'=>'customer.salutation_short', 'display'=>'{customer.salutation_short}', 'label'=>'Kurzanrede', 'example'=>'Frau Dr. Muster', 'description'=>'Anrede, Titel und Nachname ohne Grußformel.'],
            ['category'=>'Angebot', 'key'=>'offer.number', 'display'=>'{offer.number}', 'label'=>'Angebotsnummer', 'example'=>'AN26-00123', 'description'=>'Aktuelle Angebotsnummer.'],
            ['category'=>'Angebot', 'key'=>'offer.title', 'display'=>'{offer.title}', 'label'=>'Angebotstitel', 'example'=>'Transport- und Logistikleistungen', 'description'=>'Titel des Angebots.'],
            ['category'=>'Angebot', 'key'=>'offer.project_name', 'display'=>'{offer.project_name}', 'label'=>'Projektname', 'example'=>'Distributionslogistik 2026', 'description'=>'Im Angebot hinterlegtes Projekt.'],
            ['category'=>'Angebot', 'key'=>'offer.date', 'display'=>'{offer.date}', 'label'=>'Angebotsdatum', 'example'=>'16.07.2026', 'description'=>'Datum des Angebots.'],
            ['category'=>'Angebot', 'key'=>'offer.valid_until', 'display'=>'{offer.valid_until}', 'label'=>'Gültig bis', 'example'=>'31.12.2026', 'description'=>'Gültigkeitsdatum des Angebots.'],
            ['category'=>'Angebot', 'key'=>'offer.valid_until_revocable', 'display'=>'{offer.valid_until_revocable}', 'label'=>'Gültigkeit bis auf Widerruf', 'example'=>'bis auf Widerruf', 'description'=>'Text des Widerrufsvorbehalts, wenn im Angebot „bis auf Widerruf“ gesetzt ist; sonst leer.'],
            ['category'=>'Angebot', 'key'=>'offer.customer_payment_terms', 'display'=>'{offer.customer_payment_terms}', 'label'=>'Kundenspezifische Zahlungsbedingungen', 'example'=>'Kundenspezifische Zahlungsbedingungen: 30 Tage netto', 'description'=>'Gibt die beim Kunden hinterlegten Zahlungsbedingungen innerhalb der Offert- und Übernahmebedingungen aus.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.name', 'display'=>'{company.name}', 'label'=>'Firmenname', 'example'=>'Muster Logistik GmbH', 'description'=>'Name des anbietenden Unternehmens; ohne passende Unternehmenszuordnung Firmenname der Mandantenzentrale. Alias: {company}.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.address', 'display'=>'{company.address}', 'label'=>'Firmenadresse', 'example'=>'Musterstraße 1 | 1010 Wien | Österreich', 'description'=>'Signaturadresse des anbietenden Unternehmens; sonst Adresse der Mandantenzentrale.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.phone', 'display'=>'{company.phone}', 'label'=>'Telefon', 'example'=>'+43 000 000000', 'description'=>'Firmentelefon des anbietenden Unternehmens; sonst Telefon der Mandantenzentrale.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.website', 'display'=>'{company.website}', 'label'=>'Website (Anzeigetext)', 'example'=>'www.example.at', 'description'=>'Website des anbietenden Unternehmens bzw. der Mandantenzentrale ohne http:// oder https://.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.url', 'display'=>'{company.url}', 'label'=>'Website (URL)', 'example'=>'https://www.example.at', 'description'=>'Vollständige Website-URL des anbietenden Unternehmens bzw. der Mandantenzentrale.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.logo_url', 'display'=>'{company.logo_url}', 'label'=>'Logo-URL', 'example'=>'https://www.example.at/logo.png', 'description'=>'Logo-URL der Unternehmenssignatur; sonst Mail-Logo des Nachrichtenmandanten. Relative Pfade werden zur vollständigen URL ergänzt; ohne hinterlegtes Logo leer.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.extra', 'display'=>'{company.extra}', 'label'=>'Signaturzusatz', 'example'=>'Ihr Logistikpartner', 'description'=>'Zusatztext der Unternehmenssignatur; ohne hinterlegten Zusatz leer.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.uid', 'display'=>'{company.uid}', 'label'=>'UID-Nummer', 'example'=>'ATU12345678', 'description'=>'UID des anbietenden Unternehmens; sonst UID der Mandantenzentrale.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.register', 'display'=>'{company.register}', 'label'=>'Firmenbuchnummer', 'example'=>'FN 123456 a', 'description'=>'Firmenbuchnummer des anbietenden Unternehmens; sonst Wert der Mandantenzentrale.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.court', 'display'=>'{company.court}', 'label'=>'Firmenbuchgericht', 'example'=>'Handelsgericht Wien', 'description'=>'Firmenbuchgericht des anbietenden Unternehmens; sonst Wert der Mandantenzentrale.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.legal_notes', 'display'=>'{company.legal_notes}', 'label'=>'Rechtliche Hinweise', 'example'=>'Es gelten unsere Geschäftsbedingungen.', 'description'=>'Rechtliche Hinweise des anbietenden Unternehmens; sonst Hinweise der Mandantenzentrale.'],
            ['category'=>'Mandant – Angebots-Mail', 'key'=>'company.certifications', 'display'=>'{company.certifications}', 'label'=>'Zertifizierungen', 'example'=>'ISO 9001', 'description'=>'Zertifizierungen des anbietenden Unternehmens; sonst Angaben der Mandantenzentrale.'],
            ['category'=>'Mandant', 'key'=>'mandant.name', 'display'=>'{mandant.name}', 'label'=>'Mandantenname', 'example'=>'Muster Logistik GmbH', 'description'=>'Firmenname aus den Firmendaten der Mandantenzentrale des Angebots bzw. Leads; unabhängig vom anbietenden Unternehmen und vom gewählten Arbeitsbereich.'],
            ['category'=>'Mandant', 'key'=>'mandant_aussendienst_name', 'display'=>'{mandant_aussendienst_name}', 'label'=>'Kundenbetreuer – Name', 'example'=>'Maria Muster', 'description'=>'Vollständiger Name des zugeordneten Kundenbetreuers. Ohne Kundenbetreuer wird wie bei der Kundenbetreuer-Signatur der Innendienst verwendet; fehlende Angaben bleiben leer.'],
            ['category'=>'Mandant', 'key'=>'mandant_aussendienst_funktion', 'display'=>'{mandant_aussendienst_funktion}', 'label'=>'Kundenbetreuer – Funktion', 'example'=>'Vertrieb', 'description'=>'Funktion des zugeordneten Kundenbetreuers. Ohne Kundenbetreuer wird wie bei der Kundenbetreuer-Signatur der Innendienst verwendet; fehlende Angaben bleiben leer.'],
            ['category'=>'Mandant', 'key'=>'mandant_aussendienst_anrede', 'display'=>'{mandant_aussendienst_anrede}', 'label'=>'Kundenbetreuer – Anrede', 'example'=>'Frau', 'description'=>'Anrede (z. B. Herr oder Frau) des zugeordneten Kundenbetreuers. Ohne Kundenbetreuer wird wie bei der Kundenbetreuer-Signatur der Innendienst verwendet; fehlende Angaben bleiben leer.'],
            ['category'=>'Mandant', 'key'=>'mandant_aussendienst_nachname', 'display'=>'{mandant_aussendienst_nachname}', 'label'=>'Kundenbetreuer – Nachname', 'example'=>'Muster', 'description'=>'Nachname des zugeordneten Kundenbetreuers. Ohne Kundenbetreuer wird wie bei der Kundenbetreuer-Signatur der Innendienst verwendet; fehlende Angaben bleiben leer.'],
            ['category'=>'Mandant', 'key'=>'mandant_aussendienst_vorname', 'display'=>'{mandant_aussendienst_vorname}', 'label'=>'Kundenbetreuer – Vorname', 'example'=>'Maria', 'description'=>'Vorname des zugeordneten Kundenbetreuers. Ohne Kundenbetreuer wird wie bei der Kundenbetreuer-Signatur der Innendienst verwendet; fehlende Angaben bleiben leer.'],
            ['category'=>'Mandant', 'key'=>'mandant_aussendienst_email', 'display'=>'{mandant_aussendienst_email}', 'label'=>'Kundenbetreuer – E-Mail', 'example'=>'maria.muster@example.at', 'description'=>'E-Mail-Adresse des zugeordneten Kundenbetreuers. Ohne Kundenbetreuer wird wie bei der Kundenbetreuer-Signatur der Innendienst verwendet; fehlende Angaben bleiben leer.'],
            ['category'=>'Mandant', 'key'=>'mandant_aussendienst_mobil', 'display'=>'{mandant_aussendienst_mobil}', 'label'=>'Kundenbetreuer – Mobiltelefon', 'example'=>'+43 664 000000', 'description'=>'Separate Mobilnummer des zugeordneten Kundenbetreuers. Ohne Kundenbetreuer wird wie bei der Kundenbetreuer-Signatur der Innendienst verwendet; eine fehlende Mobilnummer bleibt leer.'],
            ['category'=>'Mandant', 'key'=>'mandant_aussendienst_unterschrift:120', 'display'=>'{mandant_aussendienst_unterschrift:120}', 'label'=>'Kundenbetreuer – Unterschrift (Breite in mm)', 'example'=>'Unterschriftsgrafik, 120 mm breit', 'description'=>'Nur die gespeicherte Unterschriftsgrafik des Kundenbetreuers im Angebotstext/PDF. Die Zahl gibt die Breite in Millimetern an (1 bis 1000); die Höhe bleibt proportional. Ohne Kundenbetreuer gilt die bestehende Innendienst-Zuordnung. Ohne Grafik bleibt die Variable leer; eine sonst leere Zeile entfällt.'],
            ['category'=>'Mandant', 'key'=>'mandant_innendienst_unterschrift:60', 'display'=>'{mandant_innendienst_unterschrift:60}', 'label'=>'Innendienst – Unterschrift (Breite in mm)', 'example'=>'Unterschriftsgrafik, 60 mm breit', 'description'=>'Nur die gespeicherte Unterschriftsgrafik des zugeordneten Innendienstes im Angebotstext/PDF. Die Zahl gibt die Breite in Millimetern an (1 bis 1000); die Höhe bleibt proportional. Es gilt dieselbe Zuordnung wie beim Innendienst-Namen. Ohne Grafik bleibt die Variable leer.'],
            ['category'=>'Mandant', 'key'=>'mandant_innendienst_name', 'display'=>'{mandant_innendienst_name}', 'label'=>'Innendienst – Name', 'example'=>'Max Muster', 'description'=>'Name des zugeordneten Innendienstes; ohne Zuordnung wird der Verfasser als Innendienst im Angebot hinterlegt.'],
            ['category'=>'Mandant', 'key'=>'mandant_innendienst_funktion', 'display'=>'{mandant_innendienst_funktion}', 'label'=>'Innendienst – Funktion', 'example'=>'Kundenbetreuung', 'description'=>'Funktion des zugeordneten Innendienstes; ohne Zuordnung wird der Verfasser als Innendienst im Angebot hinterlegt.'],
            ['category'=>'Mandant', 'key'=>'mandant_innendienst_email', 'display'=>'{mandant_innendienst_email}', 'label'=>'Innendienst – E-Mail', 'example'=>'max.muster@example.at', 'description'=>'E-Mail des zugeordneten Innendienstes; ohne Zuordnung wird der Verfasser als Innendienst im Angebot hinterlegt.'],
            ['category'=>'Mandant', 'key'=>'mandant_innendienst_telefon', 'display'=>'{mandant_innendienst_telefon}', 'label'=>'Innendienst – Telefon', 'example'=>'+43 000 000000', 'description'=>'Telefon des zugeordneten Innendienstes; ohne Zuordnung wird der Verfasser als Innendienst im Angebot hinterlegt.'],
            ['category'=>'Mandant', 'key'=>'mandant_innendienst_mobil', 'display'=>'{mandant_innendienst_mobil}', 'label'=>'Innendienst – Mobiltelefon', 'example'=>'+43 664 000000', 'description'=>'Mobilnummer des zugeordneten Innendienstes, bei leerer Mobilnummer dessen Telefonnummer. Ohne Zuordnung gilt wie bei der Innendienst-Telefonvariable der Verfasser. Sind beide Nummern leer, bleibt die Ausgabe leer.'],
            ['category'=>'Mandant', 'key'=>'mandant.signatur.innendienst', 'display'=>'{mandant_signatur_innendienst}', 'label'=>'Signatur Innendienst', 'example'=>'Dynamische Signatur', 'description'=>'Signatur des zugeordneten Innendienstes; ohne Zuordnung wird der Verfasser als Innendienst im Angebot hinterlegt.'],
            ['category'=>'Mandant', 'key'=>'mandant.signatur.aussendienst', 'display'=>'{mandant_signatur_aussendienst}', 'label'=>'Signatur Kundenbetreuer', 'example'=>'Dynamische Signatur', 'description'=>'Signatur des im Angebot gewählten Kundenbetreuer-Ansprechpartners; ohne Kundenbetreuer wird der Innendienst verwendet.'],
            ['category'=>'PDF', 'key'=>'pdf_pagebreak', 'display'=>'{pdf_pagebreak}', 'label'=>'Manueller Seitenumbruch', 'example'=>'–', 'description'=>'Erzeugt im Angebots-PDF einen Seitenumbruch und wird nicht sichtbar angedruckt.'],
        ];
    }

    /** {mandant.name} inkl. {{…}}-, Unterstrich- und wenzel-Aliasen. */
    private const TENANT_NAME_PATTERN = '/\\{\\{?(?:mandant|wenzel)[._]name\\}\\}?/';

    /**
     * Firmenname der Mandantenzentrale des Angebotsmandanten (Nutzerauftrag 25.11.2026).
     * Ohne Angebots-/Mandantenbezug leer, nie der Arbeitsbereich oder ein fremder Mandant.
     */
    public static function tenantNameMap(array $offer, ?int $offerId): array {
        $tenant = (int)($offer['tenant_id'] ?? 0);
        $offerId = (int)($offerId ?: ($offer['id'] ?? $offer['offer_id'] ?? 0));
        $name = '';
        if ($tenant > 0 || $offerId > 0) {
            try {
                $name = (string)(MailCompanyVariableService::values(Database::pdo(), ['tenant_id'=>$tenant, 'offer_id'=>$offerId])['{company.name}'] ?? '');
            } catch (Throwable $e) {
                // Ein fehlender Firmenname darf die PDF-Erzeugung nicht blockieren.
                error_log('Tenant name variable resolution failed for offer '.$offerId.': '.$e->getMessage());
            }
        }
        return ['{mandant.name}'=>$name, '{{mandant.name}}'=>$name, '{mandant_name}'=>$name, '{{mandant_name}}'=>$name];
    }

    public static function replace(string $text, array $offer, ?int $offerId, ?int $userId): string {
        $paymentTerms = $offerId && preg_match('/(?:offer\.(?:payment_terms_content|customer_payment_terms)|customer\.(?:payment_terms|invoice_cycle))/', $text);
        $tenantName = preg_match(self::TENANT_NAME_PATTERN, $text) === 1;
        $cacheKey = null;
        if (self::$renderCache !== null) {
            $cacheKey = hash('sha256', serialize([$offer, $offerId, $userId, (bool)$paymentTerms, $tenantName]));
        }
        if ($cacheKey !== null && isset(self::$renderCache[$cacheKey])) {
            $replacements = self::$renderCache[$cacheKey];
        } else {
            $replacements = self::placeholderMap($offer, $offerId, $userId);
            if ($paymentTerms) {
                try {
                    // Systemvariablen haben Vorrang vor eventuell gleich benannten globalen Variablen.
                    $replacements = \App\Services\OfferPaymentTermsService::placeholderMap(Database::pdo(), $offerId) + $replacements;
                } catch (Throwable $e) {
                    error_log('Offer payment terms variable resolution failed: '.$e->getMessage());
                }
            }
            if ($tenantName) {
                // Nur bei Verwendung auflösen; Systemwert hat Vorrang vor gleich benannten globalen Variablen.
                $replacements = self::tenantNameMap($offer, $offerId) + $replacements;
            }
            $replacements = self::withBraceAliases($replacements);
            if ($cacheKey !== null) { self::$renderCache[$cacheKey] = $replacements; }
        }
        $text = EditorLinkService::resolve(PhoneClearLineService::prepare($text, $replacements), $replacements);

        if (editorjs_is_json($text)) {
            $data = json_decode($text, true);
            $replaceRecursive = function ($value) use (&$replaceRecursive, $replacements) {
                if (is_string($value)) {
                    return strtr(EditorVariableTokenService::joinFormattingRuns($value), $replacements);
                }
                if (is_array($value)) {
                    foreach ($value as $k => $v) {
                        $value[$k] = $replaceRecursive($v);
                    }
                }
                return $value;
            };
            $data = $replaceRecursive($data);
            return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $text;
        }

        return strtr((string)$text, $replacements);
    }
}
