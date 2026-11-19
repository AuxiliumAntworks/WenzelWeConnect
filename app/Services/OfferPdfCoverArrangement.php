<?php
declare(strict_types=1);
namespace App\Services;

/**
 * Optional, template-owned cover arrangement (Nutzerauftrag 09.11.2026, abweichendes Deckblatt).
 * Absent keys keep the previous cover output; only the cover page is affected, following pages stay unchanged.
 */
final class OfferPdfCoverArrangement
{
    public const HEADING_POSITIONS = ['top_left'=>'Links oben (bisher)', 'custom'=>'Eigene Position'];
    public const LOGO_POSITIONS = ['below_address'=>'Unter der Anschrift (bisher)', 'top_left'=>'Links oben'];
    public const PARTIES_LAYOUTS = ['customer'=>'Nur Kunde (bisher)', 'customer_and_company'=>'Kunde und Unternehmen', 'customer_and_contacts'=>'Kunde und Ansprechpartner'];
    public const NUMBERS = [
        'heading_custom_left_mm'=>['Überschrift/Nummer: Abstand links (mm)', 128, 5, 190],
        'heading_custom_top_mm'=>['Überschrift/Nummer: Abstand oben (mm)', 55, 5, 280],
        'heading_custom_font_size_pt'=>['Schriftgröße Angebotszeile (pt)', 7, 5, 20],
        'parties_company_left_mm'=>['Rechte Spalte (Unternehmen/Ansprechpartner): Abstand links (mm)', 120, 40, 190],
    ];
    public const LABELS = [
        'heading_custom_label'=>['Beschriftung vor der Angebotsnummer', 'Angebot:'],
        'parties_customer_label'=>['Beschriftung Kundenspalte', 'zwischen'],
        'parties_company_label'=>['Beschriftung Unternehmensspalte', 'und'],
        'parties_contacts_customer_label'=>['Beschriftung Kundenspalte bei Ansprechpartnern', 'Kunde'],
        'parties_contacts_label'=>['Beschriftung Ansprechpartnerspalte', 'Ansprechpartner'],
    ];
    public const KEYS = ['heading_position', 'customer_logo_position', 'parties_layout', 'heading_custom_left_mm', 'heading_custom_top_mm', 'heading_custom_font_size_pt', 'heading_custom_label', 'parties_company_left_mm', 'parties_customer_label', 'parties_company_label', 'parties_contacts_customer_label', 'parties_contacts_label'];

    public static function values(array $raw): array
    {
        $values = [];
        foreach (['heading_position'=>self::HEADING_POSITIONS, 'customer_logo_position'=>self::LOGO_POSITIONS, 'parties_layout'=>self::PARTIES_LAYOUTS] as $key=>$options) {
            if (!array_key_exists($key, $raw)) continue;
            if (!is_string($raw[$key]) || !isset($options[$raw[$key]])) throw new \InvalidArgumentException('Ungültige Deckblattanordnung.');
            $values[$key] = $raw[$key];
        }
        foreach (self::NUMBERS as $key=>[$label, $default, $min, $max]) {
            if (!array_key_exists($key, $raw)) continue;
            $value = $raw[$key];
            if ((!is_string($value) && !is_int($value) && !is_float($value)) || !is_numeric(str_replace(',', '.', (string)$value))) {
                throw new \InvalidArgumentException($label.': Bitte eine Zahl eingeben.');
            }
            $value = (float)str_replace(',', '.', (string)$value);
            if (!is_finite($value) || $value < $min || $value > $max) throw new \InvalidArgumentException($label.': Zulässig sind '.$min.' bis '.$max.'.');
            $values[$key] = round($value, 2);
        }
        foreach (self::LABELS as $key=>[$label]) {
            if (!array_key_exists($key, $raw)) continue;
            $value = $raw[$key];
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || trim($value) === '' || mb_strlen(trim($value)) > 40
                || preg_match('/[\x00-\x1f\x7f\x{2028}\x{2029}]/u', $value)) {
                throw new \InvalidArgumentException($label.': 1 bis 40 Zeichen ohne Zeilenumbruch.');
            }
            $values[$key] = trim($value);
        }
        // Only a chosen deviation is stored: templates on "(bisher)" keep their previous JSON and a file rollback stays possible.
        if (($values['heading_position'] ?? 'top_left') === 'top_left') unset($values['heading_position'], $values['heading_custom_left_mm'], $values['heading_custom_top_mm'], $values['heading_custom_font_size_pt'], $values['heading_custom_label']);
        if (($values['customer_logo_position'] ?? 'below_address') === 'below_address') unset($values['customer_logo_position']);
        $parties = $values['parties_layout'] ?? 'customer';
        if ($parties === 'customer') unset($values['parties_layout'], $values['parties_company_left_mm']);
        // Labels are stored only for the arrangement that prints them (12.11.2026: contacts column has its own label pair).
        if ($parties !== 'customer_and_company') unset($values['parties_customer_label'], $values['parties_company_label']);
        if ($parties !== 'customer_and_contacts') unset($values['parties_contacts_customer_label'], $values['parties_contacts_label']);
        return $values;
    }

    /** The cover prints heading and number itself at the stored position; a repeated page heading starts on page 2. */
    public static function customHeading(array $layout): bool
    {
        return ($layout['layout'] ?? 'legacy') === 'stacked' && ($layout['heading_position'] ?? 'top_left') === 'custom';
    }

    public static function logoTopLeft(array $layout): bool
    {
        return self::customHeading($layout) && ($layout['customer_logo_position'] ?? 'below_address') === 'top_left';
    }

    public static function withCompany(array $layout): bool
    {
        return OfferPdfCoverLayout::labeledSections($layout) && ($layout['parties_layout'] ?? 'customer') === 'customer_and_company';
    }

    /** Customer contacts in their own right column „Ansprechpartner“ (Nutzerauftrag 12.11.2026); left label defaults to „Kunde“. */
    public static function withContacts(array $layout): bool
    {
        return OfferPdfCoverLayout::labeledSections($layout) && ($layout['parties_layout'] ?? 'customer') === 'customer_and_contacts';
    }

    /** Splits the existing cover customer lines (name, name addition, then contacts) at the given name line count. */
    public static function splitCustomerLines(array $lines, int $nameLineCount): array
    {
        $nameLineCount = max(0, min(count($lines), $nameLineCount));
        return [array_slice($lines, 0, $nameLineCount), array_values(array_slice($lines, $nameLineCount))];
    }

    public static function label(array $layout, string $key): string
    {
        return (string)($layout[$key] ?? self::LABELS[$key][1]);
    }

    public static function companyLeftMm(array $layout): float
    {
        return (float)($layout['parties_company_left_mm'] ?? self::NUMBERS['parties_company_left_mm'][1]);
    }

    public static function headingLeftMm(array $layout): float
    {
        return (float)($layout['heading_custom_left_mm'] ?? self::NUMBERS['heading_custom_left_mm'][1]);
    }

    /** Single line like the document system's metadata (09.11.2026): "Angebot: WEC26-00001". */
    public static function headingFontSize(array $layout): float
    {
        return (float)($layout['heading_custom_font_size_pt'] ?? self::NUMBERS['heading_custom_font_size_pt'][1]);
    }

    public static function headingTopMm(array $layout): float
    {
        return (float)($layout['heading_custom_top_mm'] ?? self::NUMBERS['heading_custom_top_mm'][1]);
    }

    /** Offering company as maintained: name, then the address field "Straße | PLZ Ort | Land" split at "|". */
    public static function companyLines(?array $company): array
    {
        if ($company === null) return [];
        $lines = [];
        $name = trim((string)($company['name'] ?? ''));
        if ($name !== '') $lines[] = $name;
        foreach (explode('|', (string)($company['signature_address'] ?? '')) as $part) {
            $part = trim($part);
            if ($part !== '') $lines[] = $part;
        }
        return $lines;
    }

    /** Legacy path: one targeted read, only when the template shows the company column. */
    public static function companyForOffer(\PDO $pdo, array $offer, array $layout): ?array
    {
        $id = (int)($offer['offer_company_id'] ?? 0);
        if (!self::withCompany($layout) || $id < 1) return null;
        $columns = \App\Core\DatabaseSchema::columns($pdo, 'offer_companies');
        $address = isset($columns['signature_address']) ? 'signature_address' : 'NULL AS signature_address';
        $query = $pdo->prepare('SELECT name,'.$address.' FROM offer_companies WHERE id=?');
        $query->execute([$id]);
        $row = $query->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
}
