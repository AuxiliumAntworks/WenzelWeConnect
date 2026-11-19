<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Throwable;
use DateTime;

final class OfferPdfDocumentService
{
    public static function blockTitle(array $block): string {
        $nr = trim((string)($block['display_number'] ?? ''));
        $title = trim((string)($block['title'] ?: ($block['library_name'] ?? '') ?: ($block['block_code'] ?? '')));
        if (!empty($block['service_group_terms']) && !empty($block['_service_group_title'])) $title .= ' – '.$block['_service_group_title'];
        return trim(($nr !== '' ? $nr . ' ' : '') . $title);
    }

    public static function showBlockTitle(array $block): bool {
        $code = (string)($block['block_code'] ?? '');
        $group = (string)($block['group_code'] ?? '');
        $type = (string)($block['block_type'] ?? '');
        // Seite 2 / Einleitung soll ohne sichtbaren Baustein-Titel ausgegeben werden.
        return !($code === 'intro.signature' || $group === 'intro' || $type === 'intro_text');
    }

    public static function isIntroBlock(array $block): bool {
        $code = (string)($block['block_code'] ?? '');
        $group = (string)($block['group_code'] ?? '');
        $type = (string)($block['block_type'] ?? '');
        return $code === 'intro.signature' || $group === 'intro' || $type === 'intro_text';
    }

    public static function coverCountryName(?string $code): string {
        $label = trim(\App\Services\CountryCatalogService::name(\App\Core\Database::pdo(), $code));
        if ($label === '') { return ''; }
        $label = preg_replace('/\s*\([A-Z]{2}\)\s*$/u', '', $label) ?? $label;
        return trim($label);
    }

    /** Anzahl der Firmenzeilen (Name, Namenszusatz) am Anfang von coverCustomerLines(); danach folgen die Ansprechpartner. */
    public static function coverCustomerNameLineCount(array $offer): int {
        return count(array_filter([trim((string)($offer['customer_name'] ?? '')), trim((string)($offer['customer_name_addition'] ?? ''))], static fn(string $v): bool => $v !== ''));
    }

    /** Firma, Namenszusatz, Hauptkontakt und weitere Angebotskontakte ohne doppelte IDs. */
    public static function coverCustomerLines(array $offer): array {
        $lines = [];
        $customerName = trim((string)($offer['customer_name'] ?? ''));
        if ($customerName !== '') { $lines[] = $customerName; }
        $customerNameAddition = trim((string)($offer['customer_name_addition'] ?? ''));
        if ($customerNameAddition !== '') { $lines[] = $customerNameAddition; }

        $primaryContactId = (int)($offer['customer_contact_id'] ?? 0);
        $primaryContactName = \App\Services\OfferPortalPresentationService::contactName($offer);
        $includedContactIds = [];
        if ($primaryContactName !== '') {
            $lines[] = $primaryContactName;
            if ($primaryContactId > 0) { $includedContactIds[$primaryContactId] = true; }
        }

        $offerId = (int)($offer['id'] ?? $offer['offer_id'] ?? 0);
        if ($offerId <= 0) { return $lines; }

        try {
            foreach (\App\Services\OfferCustomerContactService::forOffer(Database::pdo(), $offerId) as $contact) {
                $contactId = (int)($contact['id'] ?? 0);
                if ($contactId > 0 && isset($includedContactIds[$contactId])) { continue; }

                $contactName = trim(
                    (trim((string)($contact['title'] ?? '')) !== '' ? trim((string)$contact['title']).' ' : '')
                    .trim((string)($contact['first_name'] ?? '')).' '
                    .trim((string)($contact['last_name'] ?? ''))
                );
                if ($contactName === '') { continue; }

                $lines[] = $contactName;
                if ($contactId > 0) { $includedContactIds[$contactId] = true; }
            }
        } catch (Throwable $e) {
            error_log('Offer cover customer contacts failed for offer '.$offerId.': '.$e->getMessage());
        }

        return $lines;
    }

    public static function coverContactLines(?array $contact): array {
        if (!$contact) { return []; }
        $name = trim((string)($contact['name'] ?? ''));
        $role = trim((string)($contact['function_title'] ?? ($contact['role_title'] ?? '')));
        $email = trim((string)($contact['email'] ?? ''));
        $phone = trim((string)(($contact['phone'] ?? '') ?: ($contact['mobile'] ?? '')));
        $lines = [];
        $line1 = trim($name . ($role !== '' ? ', ' . $role : ''));
        if ($line1 !== '') { $lines[] = $line1; }
        $line2Parts = array_values(array_filter([$email, $phone], static fn($v) => trim((string)$v) !== ''));
        if ($line2Parts) { $lines[] = implode(', ', $line2Parts); }
        return $lines;
    }

    public static function footerLeftText(array $offer): string {
        return PdfFooterTemplateService::plain(self::footerTemplate($offer), self::footerTokens($offer));
    }

    public static function footerLeftHtml(array $offer): string {
        return PdfFooterTemplateService::html(self::footerTemplate($offer), self::footerTokens($offer));
    }

    private static function footerTemplate(array $offer): string {
        $pdo = Database::optionalPdo();
        if ($pdo && TenantPdfFooterTemplateReader::active($pdo)) {
            $tenant = (int)($offer['tenant_id'] ?? 0);
            if ($tenant < 1) $tenant = (new \App\Tenancy\TenantCustomerDefaults($pdo))->currentTenant();
            return trim(TenantPdfFooterTemplateReader::read($pdo, $tenant) ?? '') ?: PdfFooterTemplateService::DEFAULT;
        }
        $template = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_footer_left_template', '{offer_number} / {customer_name} / {offer_date}'));
        if ($template === '') {
            $template = '{offer_number} / {customer_name} / {offer_date}';
        }
        return $template;
    }

    private static function footerTokens(array $offer): array {
        $date = trim((string)($offer['offer_date'] ?? ''));
        if ($date === '') { $date = date('Y-m-d'); }
        $dateDisplay = $date;
        try {
            $dt = new DateTime($date);
            $dateDisplay = $dt->format('d.m.Y');
        } catch (Throwable) {}
        $map = [
            '{{offer_number}}' => (string)($offer['offer_number'] ?? ''),
            '{{angebotsnummer}}' => (string)($offer['offer_number'] ?? ''),
            '{{customer_name}}' => (string)($offer['customer_name'] ?? ''),
            '{{kunde}}' => (string)($offer['customer_name'] ?? ''),
            '{{offer_date}}' => $dateDisplay,
            '{{datum}}' => $dateDisplay,
        ];
        return \App\Services\OfferTextVariableService::withBraceAliases($map);
    }

    public static function tocEntries(array $blocks): array {
        $entries = [];
        $seen = [];
        foreach ($blocks as $b) {
            $code = (string)($b['block_code'] ?? '');
            if ($code === 'cover.customer' || self::isIntroBlock($b) || \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($b)) {
                continue;
            }
            $data = \App\Services\OfferBlockDataService::effectiveInstanceData($b);
            if (!\App\Views\OfferBlockRenderer::contentShouldRenderInPdf($b, $data) && \App\Views\OfferBlockRenderer::structuredHtml($b, $data) === '' && !\App\Services\OfferBlockEditorRegistry::isFreightMatrix($b)) {
                continue;
            }
            $title = trim(self::blockTitle($b));
            if ($title === '') {
                $title = trim((string)($b['block_name'] ?? $b['name'] ?? ''));
            }
            if ($title === '') {
                continue;
            }
            $key = mb_strtolower($title);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $entries[] = $title;
        }
        return $entries;
    }

    public static function groupedChildIdsForPdf(array $blocks): array {
        $ids = [];
        try {
            foreach ($blocks as $parent) {
                if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($parent)) {
                    $sections = \App\Services\OfferBlockOrderingService::filterSectionsByParentNumber(\App\Services\OfferLogisticsContextService::groupSections($blocks, $parent), $parent);
                    foreach ($sections as $sectionRows) {
                        foreach ((array)$sectionRows as $child) {
                            $childId = (int)($child['id'] ?? 0);
                            if ($childId > 0) { $ids[$childId] = true; }
                        }
                    }
                }
                if (\App\Services\OfferContactBlockService::isGroup($parent)) {
                    $sections = \App\Services\OfferBlockOrderingService::filterSectionsByParentNumber(\App\Services\OfferContactBlockService::groupSections($blocks, $parent), $parent);
                    foreach ($sections as $sectionRows) {
                        foreach ((array)$sectionRows as $child) {
                            $childId = (int)($child['id'] ?? 0);
                            if ($childId > 0) { $ids[$childId] = true; }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('offer_grouped_child_ids_for_pdf failed: '.$e->getMessage());
        }
        return $ids;
    }
}
