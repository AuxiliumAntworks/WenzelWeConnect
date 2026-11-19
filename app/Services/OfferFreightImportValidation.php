<?php
declare(strict_types=1);

namespace App\Services;

/** Input-only preflight: no database, session, file or provider access. */
final class OfferFreightImportValidation
{
    public static function messages(): array
    {
        return [
            'freight_type' => 'Bitte eine gültige Frachtart wählen.',
            'matrix_import_price_basis' => 'Bitte die Preisbasis der Importdaten wählen.',
            'freight_sender_country' => 'Bitte das Absenderland auswählen.',
            'freight_load_unit_code' => 'Bitte ein Lademittel auswählen.',
            'freight_destination_country' => 'Bitte das Bestimmungsland auswählen.',
            'excel_matrix_data' => 'Bitte die Excel-Tabelle einfügen oder für die KI-Erkennung eine Datei auswählen.',
            // Nur im neuen Importablauf sichtbar und nur für „Mit KI erkennen“ erforderlich (E4, E10).
            'matrix_import_zone_kind' => 'Bitte die Zonenangaben wählen.',
        ];
    }

    public static function applies(array $post): bool
    {
        return ($post['freight_ai_action'] ?? null) === 'recognize'
            || (!isset($post['freight_ai_action']) && ($post['action'] ?? null) === 'import_offer_excel_matrix');
    }

    public static function errors(array $post, array $files = []): array
    {
        $errors = [];
        $fileSelected = ($post['freight_ai_action'] ?? null) === 'recognize'
            && isset($files['freight_ai_file'])
            && ($files['freight_ai_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        foreach (self::messages() as $field => $message) {
            if ($field === 'freight_destination_country' && !array_key_exists($field, $post)) continue;
            if ($field === 'excel_matrix_data' && $fileSelected) continue;
            if ($field === 'matrix_import_zone_kind') continue;
            $value = $post[$field] ?? '';
            if (!is_string($value) || trim($value) === '') $errors[$field] = $message;
        }
        foreach (['freight_type'=>['piece_goods','ltl','ftl'], 'matrix_import_price_basis'=>['FP','VP','PP','GW']] as $field=>$allowed) {
            if (!in_array($post[$field] ?? null, $allowed, true)) $errors[$field] = self::messages()[$field];
        }
        if (!is_string($post['freight_sender_country'] ?? null)
            || !preg_match('/^[A-Z]{2}$/D', $post['freight_sender_country'])) {
            $errors['freight_sender_country'] = self::messages()['freight_sender_country'];
        }
        if (array_key_exists('matrix_import_zone_kind', $post) && ($post['freight_ai_action'] ?? null) === 'recognize'
            && !in_array($post['matrix_import_zone_kind'], FreightMatrixLayoutImport::ZONE_KINDS, true)) {
            $errors['matrix_import_zone_kind'] = self::messages()['matrix_import_zone_kind'];
        }
        if (array_key_exists('freight_destination_country', $post)) {
            try { OfferFreightImportCountry::fromPost($post); }
            catch (\RuntimeException) { $errors['freight_destination_country'] = self::messages()['freight_destination_country']; }
        }
        return $errors;
    }

    /** Only form values; never copy CSRF tokens or upload paths to the draft. */
    public static function draft(array $post): array
    {
        $fields = array_merge(array_keys(self::messages()), [
            'freight_weight_from','freight_weight_to','freight_length_cm',
            'freight_width_cm','freight_height_cm','freight_stackable',
            // Nutzerentscheidung 12.11.2026: ausgeblendet und freiwillig, Wert bleibt im Entwurf erhalten.
            'freight_sender_zip','freight_sender_city',
        ]);
        $draft = [];
        foreach ($fields as $field) {
            if (in_array($field, ['freight_destination_country', 'matrix_import_zone_kind'], true) && !array_key_exists($field, $post)) continue;
            $draft[$field] = is_string($post[$field] ?? null) ? $post[$field] : '';
        }
        return $draft;
    }
}
