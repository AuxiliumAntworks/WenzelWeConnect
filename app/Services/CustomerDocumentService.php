<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PDO;
use RuntimeException;
use Throwable;

final class CustomerDocumentService
{
    public static function ready(PDO $pdo): bool
    {
        return \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_documents')
            && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_attachments')
            && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_approvals')
            && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_access_log')
            && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_events');
    }

    public static function requireReady(PDO $pdo): void
    {
        if (!self::ready($pdo)) {
            throw new RuntimeException('Die Migration 242_customer_documents.sql wurde noch nicht ausgeführt.');
        }
        if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'customer_documents', 'document_date')) {
            throw new RuntimeException('Die Migration 243_customer_document_date.sql wurde noch nicht ausgeführt.');
        }
        if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'customer_documents', 'offer_id')) {
            throw new RuntimeException('Die Migration 244_customer_document_offer.sql wurde noch nicht ausgeführt.');
        }
        // Tenant-bound PDF capture uses a read-only transaction. Schema changes
        // and the legacy company backfill run during deployment, never on read.
        if (!($pdo->inTransaction() && \App\Tenancy\TenantCustomerDocumentMode::enabled())) {
            self::ensureCompanySchema($pdo);
        }
    }

    public static function ensureCompanySchema(PDO $pdo): void
    {
        OfferCompanyService::ensureSchema($pdo);
        if (!self::ready($pdo)) return;
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'customer_documents', 'offer_company_id')) {
            $pdo->exec('ALTER TABLE customer_documents ADD COLUMN offer_company_id INT UNSIGNED NULL AFTER offer_id, ADD INDEX idx_customer_documents_offer_company (offer_company_id)');
        }
        $defaultId=OfferCompanyService::defaultId($pdo);
        if($defaultId>0){
            $stmt=$pdo->prepare('UPDATE customer_documents d LEFT JOIN offers o ON o.id=d.offer_id SET d.offer_company_id=COALESCE(o.offer_company_id,:default_company) WHERE d.offer_company_id IS NULL AND d.document_type="letter"');
            $stmt->execute([':default_company'=>$defaultId]);
        }
    }

    public static function requireApprovalWorkflowReady(PDO $pdo): void
    {
        self::requireReady($pdo);
        if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'customer_documents', 'approval_mode')) {
            throw new RuntimeException('Die Migration 245_customer_document_approval_mode.sql wurde noch nicht ausgeführt.');
        }
    }

    public static function requireDocumentVersionsReady(PDO $pdo): void
    {
        self::requireReady($pdo);
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_versions')) {
            throw new RuntimeException('Die Migration 246_customer_document_versions.sql wurde noch nicht ausgeführt.');
        }
    }

    public static function requirePdfPasswordHistoryReady(PDO $pdo): void
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_pdf_password_history')) {
            throw new RuntimeException('Die Migration 247_customer_document_pdf_password.sql wurde noch nicht ausgeführt.');
        }
    }

    public static function storageRoot(): string
    {
        $root = dirname(__DIR__, 2).'/storage/customer_documents';
        if (!is_dir($root) && !@mkdir($root, 0770, true) && !is_dir($root)) {
            throw new RuntimeException('Dokumentenverzeichnis konnte nicht angelegt werden.');
        }
        return $root;
    }

    public static function templateRoot(): string
    {
        $root = dirname(__DIR__, 2).'/storage/customer_document_templates';
        if (!is_dir($root) && !@mkdir($root, 0770, true) && !is_dir($root)) {
            throw new RuntimeException('Vorlagenverzeichnis konnte nicht angelegt werden.');
        }
        return $root;
    }

    private static function mpdfTempRoot(): string
    {
        $root = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'weconnect-customer-documents-mpdf';
        if (!is_dir($root) && !@mkdir($root, 0770, true) && !is_dir($root)) {
            throw new RuntimeException('Temporäres PDF-Verzeichnis konnte nicht angelegt werden.');
        }
        return $root;
    }

    public static function storeLetterheadUpload(array $file): string
    {
        return self::storeLetterheadFile(
            $file,
            'Wenzel_Briefpapier.pdf',
            'storage/customer_document_templates/Wenzel_Briefpapier.pdf',
            'Briefpapier'
        );
    }

    public static function storeFollowingPageLetterheadUpload(array $file): string
    {
        return self::storeLetterheadFile(
            $file,
            'Wenzel_Briefpapier_Folgeseite.pdf',
            'storage/customer_document_templates/Wenzel_Briefpapier_Folgeseite.pdf',
            'Briefpapier der Folgeseiten'
        );
    }

    private static function storeLetterheadFile(array $file, string $filename, string $relativePath, string $label): string
    {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException($label.' konnte nicht hochgeladen werden.');
        }
        $tmpName = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new RuntimeException($label.' konnte nicht hochgeladen werden.');
        }
        if ($size < 1 || $size > 10 * 1024 * 1024) {
            throw new RuntimeException($label.' darf maximal 10 MB groß sein.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpName) ?: '';
        if ($mime !== 'application/pdf') {
            throw new RuntimeException($label.' muss eine PDF-Datei sein.');
        }

        $root = self::templateRoot();
        $target = $root.'/'.$filename;
        $temporaryTarget = $root.'/.'.pathinfo($filename, PATHINFO_FILENAME).'-'.bin2hex(random_bytes(6)).'.pdf';
        if (!move_uploaded_file($tmpName, $temporaryTarget)) {
            throw new RuntimeException($label.' konnte nicht gespeichert werden.');
        }
        @chmod($temporaryTarget, 0660);
        if (!rename($temporaryTarget, $target)) {
            @unlink($temporaryTarget);
            throw new RuntimeException($label.' konnte nicht aktiviert werden.');
        }
        @unlink($root.'/Wenzel_Briefpapier_Anschreiben.pdf');
        return $relativePath;
    }

    /** GM-3a: a tenant's letter uses its own document layout (own design value before base value) instead of the values
     * in offer_settings. Since GM-5 (29.11.2026, Nutzerentscheidung) also for the legacy owner, whose design profile holds
     * the identical values (live checked); documents without tenant unchanged. */
    private static function layoutForDocument(PDO $pdo, array $document): array
    {
        $designTenant = (int)($document['tenant_id'] ?? 0) > 0 ? (int)$document['tenant_id'] : null;
        $designValues = $designTenant !== null && \App\Tenancy\TenantDesignParameters::enabled() ? \App\Tenancy\TenantDesignParameters::effectiveValues($pdo, $designTenant) : null;
        return $designValues === null ? self::documentLayoutSettings()
            : \App\Tenancy\TenantDesignParameterContext::within($designTenant, $designValues, static fn(): array => self::documentLayoutSettings());
    }

    public static function letterheadPath(?PDO $pdo = null, array $document = []): string
    {
        if ($pdo) {
            $companyPath = OfferCompanyService::documentLetterheadPath($pdo, $document, false, false);
            if ($companyPath !== null) return $companyPath;
            $company = OfferCompanyService::companyForDocument($pdo, $document);
            // The standard company's dedicated DIN letterhead precedes its offer letterhead.
            if ($company && empty($company['is_default'])) {
                $offerPath = OfferCompanyService::documentLetterheadPath($pdo, $document);
                if ($offerPath !== null) return $offerPath;
            }
        }
        // GM-5 (29.11.2026, Nutzerentscheidung): a tenant's letter takes its letterhead only from its company (the legacy owner's
        // letterhead was moved to its company by migration 570). A configured but missing file fails as before; without a
        // configured company letterhead the letter has none. Documents without tenant keep the previous fallback.
        if ($pdo && (int)($document['tenant_id'] ?? 0) > 0) {
            if (trim((string)(OfferCompanyService::companyForDocument($pdo, $document)['document_letterhead_path'] ?? '')) !== '') {
                throw new RuntimeException('Für Kundendokumente ist noch kein gültiges PDF-Briefpapier hinterlegt.');
            }
            return '';
        }
        $configured = trim((string)\App\Services\SettingsReader::offer($pdo, 'customer_document_letterhead_path', ''));
        $fallback = self::templateRoot().'/Wenzel_Briefpapier.pdf';
        $candidate = $configured !== '' ? $configured : $fallback;
        if (!str_starts_with($candidate, '/')) {
            $candidate = dirname(__DIR__, 2).'/'.ltrim($candidate, '/');
        }
        $real = realpath($candidate);
        if ($real === false || !is_file($real) || strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== 'pdf') {
            throw new RuntimeException('Für Kundendokumente ist noch kein gültiges PDF-Briefpapier hinterlegt.');
        }
        return $real;
    }

    public static function followingPageLetterheadPath(?PDO $pdo = null, array $document = []): ?string
    {
        if ($pdo) {
            $companyFirst = OfferCompanyService::documentLetterheadPath($pdo, $document, false, false);
            $companyFollowing = OfferCompanyService::documentLetterheadPath($pdo, $document, true, false);
            if ($companyFollowing !== null) return $companyFollowing;
            if ($companyFirst !== null) return null;
            $company = OfferCompanyService::companyForDocument($pdo, $document);
            if ($company && empty($company['is_default'])
                && OfferCompanyService::documentLetterheadPath($pdo, $document) !== null) return null;
        }
        if ($pdo && (int)($document['tenant_id'] ?? 0) > 0) return null; // GM-5: only the company's following-page letterhead.
        $configured = trim((string)\App\Services\SettingsReader::offer($pdo, 'customer_document_following_letterhead_path', ''));
        $candidate = $configured !== '' ? $configured : self::templateRoot().'/Wenzel_Briefpapier_Folgeseite.pdf';
        if (!str_starts_with($candidate, '/')) {
            $candidate = dirname(__DIR__, 2).'/'.ltrim($candidate, '/');
        }
        $real = realpath($candidate);
        if ($real === false || !is_file($real) || strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== 'pdf') {
            return null;
        }
        return $real;
    }

    public static function documentLetterheadTemplatePath(?PDO $pdo = null, array $document = []): string
    {
        $firstPage = self::letterheadPath($pdo,$document);
        if ($firstPage === '') return '';
        $followingPage = self::followingPageLetterheadPath($pdo,$document);
        if ($followingPage === null) {
            return $firstPage;
        }

        $companyId=(int)($document['offer_company_id']??0);
        $firstHash = hash_file('sha256', $firstPage);
        $followingHash = hash_file('sha256', $followingPage);
        if ($firstHash === false || $followingHash === false) {
            throw new RuntimeException('Die Briefpapierdateien konnten nicht gelesen werden.');
        }
        // Source files can be replaced with older timestamps; cache by bytes instead of mtime.
        $sourceHash = hash('sha256', $firstHash.':'.$followingHash);
        $target = self::templateRoot().'/Briefpapier_Anschreiben_'.($companyId>0?'Firma_'.$companyId:'Standard').'_'.substr($sourceHash, 0, 24).'.pdf';
        if (is_file($target)) return $target;
        if (!class_exists(Mpdf::class)) {
            throw new RuntimeException('mPDF ist für das Briefpapier der Folgeseiten nicht verfügbar.');
        }

        $temporaryTarget = self::templateRoot().'/.Wenzel_Briefpapier_Anschreiben-'.bin2hex(random_bytes(6)).'.pdf';
        $template = new Mpdf([
            'mode'=>'utf-8',
            'format'=>'A4',
            'tempDir'=>self::mpdfTempRoot(),
            'margin_left'=>0,
            'margin_right'=>0,
            'margin_top'=>0,
            'margin_bottom'=>0,
        ]);
        try {
            self::appendPdfPage($template, $firstPage);
            self::appendPdfPage($template, $followingPage);
            $template->Output($temporaryTarget, Destination::FILE);
            @chmod($temporaryTarget, 0660);
            if (!rename($temporaryTarget, $target)) {
                throw new RuntimeException('Die Briefpapiervorlage für Folgeseiten konnte nicht aktiviert werden.');
            }
        } finally {
            if (is_file($temporaryTarget)) {
                @unlink($temporaryTarget);
            }
        }
        return $target;
    }

    public static function customerNumber(array $customer): string
    {
        $value = trim((string)($customer['main_customer_number'] ?? ''));
        if ($value === '') {
            $value = (string)($customer['id'] ?? '');
        }
        $value = preg_replace('/[^A-Za-z0-9_-]+/', '-', $value) ?? $value;
        return trim($value, '-') ?: (string)($customer['id'] ?? '0');
    }

    public static function reserveDocumentNumber(PDO $pdo, int $customerId, int $documentId): string
    {
        $customer = self::customer($pdo, $customerId);
        $year = (int)date('Y');
        $yearShort = date('y');
        $lock = 'customer_document_number_'.$year;
        $lockStmt = $pdo->prepare('SELECT GET_LOCK(:lock_name, 8)');
        $lockStmt->execute([':lock_name'=>$lock]);
        if ((int)$lockStmt->fetchColumn() !== 1) {
            throw new RuntimeException('Der Dokumentennummernkreis ist derzeit gesperrt. Bitte erneut versuchen.');
        }
        try {
            $stmt = $pdo->prepare('SELECT COALESCE(MAX(document_sequence),0)+1 FROM customer_documents WHERE document_year=:year');
            $stmt->execute([':year'=>$year]);
            $sequence = max(1, (int)$stmt->fetchColumn());
            $number = 'BR'.$yearShort.'-'.str_pad((string)$sequence, 5, '0', STR_PAD_LEFT).'-'.self::customerNumber($customer);
            $update = $pdo->prepare('UPDATE customer_documents SET document_number=:number,document_year=:year,document_sequence=:sequence WHERE id=:id');
            $update->execute([':number'=>$number, ':year'=>$year, ':sequence'=>$sequence, ':id'=>$documentId]);
            return $number;
        } finally {
            try {
                $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)')->execute([':lock_name'=>$lock]);
            } catch (Throwable) {
            }
        }
    }

    public static function customer(PDO $pdo, int $customerId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM customers WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$customerId]);
        $customer = $stmt->fetch();
        if (!$customer) {
            throw new RuntimeException('Kunde nicht gefunden.');
        }
        return $customer;
    }

    public static function document(PDO $pdo, int $documentId): array
    {
        self::requireReady($pdo);
        return self::readDocument($pdo, $documentId);
    }

    /** Shared projection; offer output additionally binds both document and offer ownership. */
    private static function readDocument(PDO $pdo, int $documentId, ?int $tenant = null, ?int $offerId = null): array
    {
        $scope = $tenant === null ? '' : ($offerId===0 ? ' AND d.tenant_id=:tenant AND d.offer_id IS NULL AND d.document_type="letter"' : ' AND d.tenant_id=:tenant AND d.offer_id=:offer AND o.tenant_id=:offer_tenant AND d.document_type="letter"');
        $stmt = $pdo->prepare('SELECT d.*,c.name customer_name,c.name_addition customer_name_addition,c.main_customer_number,c.street customer_street,c.street_addition customer_street_addition,c.zip customer_zip,c.city customer_city,c.country_code customer_country_code,c.email customer_email,
            cc.salutation contact_salutation,cc.title contact_title,cc.first_name contact_first_name,cc.last_name contact_last_name,cc.email contact_email,
            o.offer_number,o.title offer_title,o.project_name offer_project_name,o.status offer_status,
            oc.name offer_company_name,oc.number_prefix offer_company_prefix,oc.sender_name offer_company_sender_name,oc.sender_address offer_company_sender_address,oc.document_place offer_company_document_place,
            u.name created_by_name
            FROM customer_documents d
            JOIN customers c ON c.id=d.customer_id
            LEFT JOIN customer_contacts cc ON cc.id=d.customer_contact_id
            LEFT JOIN offers o ON o.id=d.offer_id
            LEFT JOIN offer_companies oc ON oc.id=d.offer_company_id
            LEFT JOIN users u ON u.id=d.created_by
            WHERE d.id=:id'.$scope.' LIMIT 1');
        $params = [':id'=>$documentId];
        if ($tenant !== null) $params += $offerId===0 ? [':tenant'=>$tenant] : [':tenant'=>$tenant, ':offer'=>$offerId, ':offer_tenant'=>$tenant];
        $stmt->execute($params);
        $document = $stmt->fetch();
        if (!$document) {
            throw new RuntimeException('Dokument nicht gefunden.');
        }
        if (!empty($document['responsible_user_id'])) {
            $person = $pdo->prepare('SELECT name FROM users WHERE id=:id LIMIT 1');
            $person->execute([':id'=>(int)$document['responsible_user_id']]);
            $document['responsible_user_name'] = (string)($person->fetchColumn() ?: '');
        }
        return $document;
    }

    public static function sanitizeBodyHtml(string $html): string
    {
        $html = trim($html);
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><s><ul><ol><li><h2><h3><h4><blockquote><a><table><thead><tbody><tr><th><td><hr>');
        $html = preg_replace_callback(
            '/<(p|li|blockquote)\b([^>]*)>/isu',
            static function (array $match): string {
                $tag = strtolower((string)$match[1]);
                $attributes = preg_replace('/\s+data-document-align\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/isu', '', (string)$match[2]) ?? (string)$match[2];
                $alignment = '';
                if (preg_match('/\s+style\s*=\s*(["\'])(.*?)\1/isu', $attributes, $styleMatch) === 1
                    && preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\s*(?:;|$)/iu', (string)$styleMatch[2], $alignMatch) === 1) {
                    $alignment = strtolower((string)$alignMatch[1]);
                } elseif (preg_match('/\s+align\s*=\s*(["\']?)(left|center|right|justify)\1/iu', $attributes, $alignMatch) === 1) {
                    $alignment = strtolower((string)$alignMatch[2]);
                }
                return '<'.$tag.$attributes.($alignment !== '' ? ' data-document-align="'.$alignment.'"' : '').'>';
            },
            $html
        ) ?? $html;
        $html = preg_replace('/\s+on[a-z]+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/isu', '', $html) ?? $html;
        $html = preg_replace_callback(
            '/<([a-z][a-z0-9]*)\b([^>]*)>/isu',
            static function (array $match): string {
                $tag = strtolower((string)$match[1]);
                $attributes = (string)$match[2];
                $layout = [];
                if (in_array($tag, ['table', 'tr', 'td', 'th'], true)
                    && preg_match('/\s+style\s*=\s*(["\'])(.*?)\1/isu', $attributes, $style) === 1) {
                    foreach (explode(';', (string)$style[2]) as $declaration) {
                        if (preg_match('/^\s*(width|height|border-collapse|vertical-align)\s*:\s*(.*?)\s*$/iu', $declaration, $parts) !== 1) continue;
                        $property = strtolower((string)$parts[1]);
                        $value = strtolower((string)$parts[2]);
                        if ($property === 'border-collapse') {
                            if ($tag === 'table' && $value === 'collapse') $layout[$property] = $value;
                            continue;
                        }
                        if ($property === 'vertical-align') {
                            if (in_array($tag, ['td', 'th'], true) && in_array($value, ['top', 'middle', 'bottom'], true)) $layout[$property] = $value;
                            continue;
                        }
                        if ($property === 'width' && $tag === 'tr') continue;
                        if ($property === 'height' && $tag === 'table') continue;
                        if (preg_match('/^(0|[1-9][0-9]{0,3})(?:\.[0-9]{1,4})?(px|%)$/D', $value, $dimension) !== 1) continue;
                        $limit = $dimension[2] === '%' ? 100 : 3000;
                        if ((float)$value > $limit) continue;
                        $layout[$property] = $value;
                    }
                }
                if (in_array($tag, ['td', 'th'], true)) {
                    if (!isset($layout['vertical-align'])
                        && preg_match('/\s+valign\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/isu', $attributes, $legacyAlignment) === 1) {
                        $value = strtolower(trim((string)(($legacyAlignment[1] ?? '') ?: ($legacyAlignment[2] ?? '') ?: ($legacyAlignment[3] ?? ''))));
                        if (in_array($value, ['top', 'middle', 'bottom'], true)) $layout['vertical-align'] = $value;
                    }
                    $attributes = preg_replace('/\s+valign\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/isu', '', $attributes) ?? $attributes;
                }
                $attributes = preg_replace('/\s+(style|class|id)\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/isu', '', $attributes) ?? $attributes;
                return '<'.$tag.$attributes.($layout ? ' style="'.implode(';', array_map(static fn(string $name, string $value): string => $name.':'.$value, array_keys($layout), $layout)).'"' : '').'>';
            },
            $html
        ) ?? $html;
        $html = preg_replace('/href\s*=\s*(["\'])\s*javascript:.*?\1/isu', 'href="#"', $html) ?? $html;
        $html = preg_replace('/\s+data-document-align="(left|center|right|justify)"/iu', ' style="text-align:$1"', $html) ?? $html;
        return $html;
    }

    /**
     * Brieftextzeilen mit „|“ werden im PDF zu einer Tabelle ohne Linien (alle Mandanten, Nutzerauftrag 26.11.2026).
     * Eine Zeile ist ein Absatz oder ein mit Umschalt+Enter (<br>) getrennter Teil eines Absatzes, auch mit
     * gespeicherter Textausrichtung. Aufeinanderfolgende „|“-Zeilen bilden eine gemeinsame Tabelle; übrige Zeilen
     * desselben Absatzes bleiben Absätze mit ihrer Ausrichtung. Absätze ohne „|“-Zeile bleiben unverändert.
     * Eine eigene Zeile „[70mm|50mm]“ bzw. „[40%|60%]“ direkt vor den „|“-Zeilen legt die Spaltenbreiten der
     * folgenden Tabelle fest und wird nicht gedruckt; Prozent beziehen sich auf die Textbreite zwischen den Rändern.
     * Ohne Angabe gilt die bisherige Breitenschätzung.
     */
    public static function pipeRowsToTables(string $html, float $availableWidthMm = 170.0): string
    {
        if (!str_contains($html, '|')) {
            return $html;
        }
        $paragraph = '(<p(?:\s+style="text-align:(?:left|center|right|justify)")?>)((?:(?!<\/p>).)*)<\/p>(\s*)';
        return preg_replace_callback(
            '/(?:'.$paragraph.')+/isu',
            static function (array $match) use ($availableWidthMm, $paragraph): string {
                $run = (string)$match[0];
                if (!str_contains($run, '|')) {
                    return $run;
                }
                preg_match_all('/'.$paragraph.'/isu', $run, $paragraphs, PREG_SET_ORDER);
                $items = [];
                foreach ($paragraphs as $paragraphIndex => [, , $content]) {
                    $lines = preg_split('/<br\s*\/?>/iu', (string)$content) ?: [(string)$content];
                    if (count($lines) > 1 && !self::pipeLinesBalanced($lines)) {
                        $lines = [(string)$content];
                    }
                    foreach ($lines as $line) {
                        $items[] = ['paragraph' => $paragraphIndex, 'html' => $line,
                            'cells' => self::pipeLineCells($line), 'spec' => self::pipeWidthSpec($line)];
                    }
                }
                // Eine Breitenzeile gilt nur direkt vor einer „|“-Zeile; sonst bleibt sie gewöhnlicher Text.
                foreach ($items as $index => $item) {
                    if ($item['spec'] === null) continue;
                    $next = $items[$index + 1] ?? null;
                    if ($next === null || $next['cells'] === null || $next['spec'] !== null) {
                        $items[$index]['spec'] = null;
                    }
                    $items[$index]['cells'] = null;
                }
                $output = '';
                $rows = [];
                $spec = null;
                $flush = static function () use (&$output, &$rows, &$spec, $availableWidthMm): void {
                    $output .= self::pipeTableHtml($rows, $availableWidthMm, $spec);
                    $rows = [];
                    $spec = null;
                };
                foreach ($paragraphs as $paragraphIndex => [$full, $open, , $space]) {
                    $own = array_values(array_filter($items, static fn(array $item): bool => $item['paragraph'] === $paragraphIndex));
                    if (!array_filter($own, static fn(array $item): bool => $item['cells'] !== null || $item['spec'] !== null)) {
                        $flush();
                        $output .= $full;
                        continue;
                    }
                    $text = [];
                    foreach ($own as $item) {
                        if ($item['spec'] === null && $item['cells'] === null) {
                            $text[] = $item['html'];
                            continue;
                        }
                        if (self::pipeTextHasContent($text)) {
                            $flush();
                            $output .= $open.implode('<br>', $text).'</p>';
                        }
                        $text = [];
                        if ($item['spec'] !== null) {
                            $flush();
                            $spec = $item['spec'];
                            continue;
                        }
                        $rows[] = $item['cells'];
                    }
                    if (self::pipeTextHasContent($text)) {
                        $flush();
                        $output .= $open.implode('<br>', $text).'</p>'.$space;
                    }
                }
                $flush();
                return $output;
            },
            $html
        ) ?? $html;
    }

    /** Breitenzeile „[70mm|50mm]“ / „[40%|60%]“ (auch gemischt, Komma oder Punkt) als Liste [Wert, Einheit]. */
    private static function pipeWidthSpec(string $line): ?array
    {
        $plain = html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim(preg_replace('/[\s\x{00a0}\x{200b}-\x{200d}\x{feff}]+/u', '', $plain) ?? '');
        $value = '(\d{1,4}(?:[.,]\d{1,2})?)(mm|%)';
        if (preg_match('/^\[(?:'.$value.')(?:\|'.$value.')*\]$/iu', $plain) !== 1) {
            return null;
        }
        preg_match_all('/'.$value.'/iu', $plain, $values, PREG_SET_ORDER);
        return array_map(
            static fn(array $part): array => [(float)str_replace(',', '.', (string)$part[1]), strtolower((string)$part[2])],
            $values
        );
    }

    /** Nur auf <br> teilen, wenn jede Zeile ihre Inline-Formatierung selbst schließt; sonst bisheriges Verhalten. */
    private static function pipeLinesBalanced(array $lines): bool
    {
        foreach ($lines as $line) {
            foreach (['strong', 'b', 'em', 'i', 'u', 's', 'a'] as $tag) {
                if (preg_match_all('/<'.$tag.'\b/iu', (string)$line) !== preg_match_all('/<\/'.$tag.'\s*>/iu', (string)$line)) {
                    return false;
                }
            }
        }
        return true;
    }

    /** Zellen einer Zeile; „|“ innerhalb von HTML-Tags (z. B. Linkziele) trennt nicht. Null ohne Spaltentrenner. */
    private static function pipeLineCells(string $line): ?array
    {
        if (!preg_match('/\|(?![^<]*>)/u', $line)) {
            return null;
        }
        $cells = preg_split('/\|(?![^<]*>)/u', $line);
        if (!is_array($cells) || count($cells) < 2) {
            return null;
        }
        return array_map(
            // Führendes geschütztes Leerzeichen (Jodit: „|&nbsp;Text“) entfernen; am Ende wie bisher nur Leerraum.
            static fn(string $cell): string => preg_replace('/^(?:\s|&nbsp;|&#160;|\x{00a0})+|\s+$/u', '', $cell) ?? trim($cell),
            $cells
        );
    }

    private static function pipeTextHasContent(array $lines): bool
    {
        $text = implode('', $lines);
        if (preg_match('/<(?:img|hr|table)\b/iu', $text)) {
            return true;
        }
        $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return preg_replace('/[\s\x{00a0}\x{200b}-\x{200d}\x{feff}]+/u', '', $plain) !== '';
    }

    private static function pipeTableHtml(array $tableCells, float $availableWidthMm, ?array $widthSpec = null): string
    {
        if (!$tableCells) {
            return '';
        }
        if ($widthSpec) {
            return self::pipeTableRowsHtml($tableCells, ...self::pipeSpecifiedWidths(
                max(array_map('count', $tableCells)),
                $widthSpec,
                max(40.0, $availableWidthMm)
            ));
        }
        $columnWidths = [];
        foreach ($tableCells as $cells) {
            foreach ($cells as $index => $cell) {
                $plain = trim(html_entity_decode(strip_tags((string)$cell), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $length = function_exists('mb_strlen') ? mb_strlen($plain, 'UTF-8') : strlen($plain);
                $columnWidths[$index] = max((float)($columnWidths[$index] ?? 0), min(70.0, max(12.0, ceil($length * 1.65) + 8.0)));
            }
        }
        $maximumWidth = max(40.0, $availableWidthMm);
        if (count($columnWidths) === 2) {
            $firstColumnWidth = min($columnWidths[0], max(12.0, $maximumWidth - 12.0));
            $columnWidths = [
                $firstColumnWidth,
                max(12.0, $maximumWidth - $firstColumnWidth),
            ];
            $tableWidth = $maximumWidth;
        } else {
            $tableWidth = array_sum($columnWidths);
        }
        if ($tableWidth > $maximumWidth) {
            $factor = $maximumWidth / $tableWidth;
            foreach ($columnWidths as $index => $width) {
                $columnWidths[$index] = max(12.0, $width * $factor);
            }
            $tableWidth = min($maximumWidth, array_sum($columnWidths));
        }
        return self::pipeTableRowsHtml($tableCells, $columnWidths, $tableWidth);
    }

    /**
     * Breiten aus der Breitenzeile: mm direkt, % von der Textbreite. Spalten ohne Wert teilen sich die Restbreite
     * (mindestens 12 mm), überzählige Werte entfallen; ist die Summe zu breit, wird proportional verkleinert.
     * @return array{0: array<int, float>, 1: float}
     */
    private static function pipeSpecifiedWidths(int $columns, array $widthSpec, float $maximumWidth): array
    {
        $widths = [];
        for ($index = 0; $index < $columns; $index++) {
            [$value, $unit] = $widthSpec[$index] ?? [0.0, 'mm'];
            if ($value > 0) {
                $widths[$index] = $unit === '%' ? $maximumWidth * $value / 100 : $value;
            }
        }
        $open = $columns - count($widths);
        if ($open > 0) {
            $share = max(12.0, ($maximumWidth - array_sum($widths)) / $open);
            for ($index = 0; $index < $columns; $index++) {
                $widths[$index] ??= $share;
            }
        }
        ksort($widths);
        $tableWidth = array_sum($widths);
        if ($tableWidth > $maximumWidth) {
            $factor = $maximumWidth / $tableWidth;
            $widths = array_map(static fn(float $width): float => $width * $factor, $widths);
            $tableWidth = $maximumWidth;
        }
        return [$widths, $tableWidth];
    }

    private static function pipeTableRowsHtml(array $tableCells, array $columnWidths, float $tableWidth): string
    {
        $tableRows = [];
        foreach ($tableCells as $cells) {
            $renderedCells = [];
            foreach ($cells as $index => $cell) {
                $width = round((float)($columnWidths[$index] ?? 12.0), 1);
                $renderedCells[] = '<td style="width:'.$width.'mm">'.$cell.'</td>';
            }
            $tableRows[] = '<tr>'.implode('', $renderedCells).'</tr>';
        }
        return '<table class="pipe-table" style="width:'.round($tableWidth, 1).'mm">'
            .implode('', $tableRows).'</table>';
    }

    public static function statusLabel(string $status): string
    {
        return [
            'draft'=>'Entwurf',
            'internal_review'=>'Interne Freigabe',
            'approved'=>'Intern freigegeben',
            'released'=>'Extern freigegeben',
            'rejected'=>'Abgelehnt',
            'revoked'=>'Freigabe widerrufen',
        ][$status] ?? $status;
    }

    public static function event(PDO $pdo, int $documentId, string $type, ?int $userId = null, string $comment = '', string $recipient = '', array $metadata = []): void
    {
        if ($documentId < 1) {
            throw new RuntimeException('Ereignisprotokollierung ohne gültige Dokument-ID wurde verhindert.');
        }
        $stmt = $pdo->prepare('INSERT INTO customer_document_events (document_id,event_type,user_id,recipient_email,comment,metadata_json,created_at)
            VALUES (:document_id,:event_type,:user_id,:recipient_email,:comment,:metadata_json,NOW())');
        $stmt->execute([
            ':document_id'=>$documentId,
            ':event_type'=>$type,
            ':user_id'=>$userId ?: null,
            ':recipient_email'=>$recipient !== '' ? $recipient : null,
            ':comment'=>$comment !== '' ? $comment : null,
            ':metadata_json'=>$metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ]);
    }

    public static function documentIdByToken(PDO $pdo, string $token): int
    {
        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('Dokumentkennung fehlt.');
        }
        $stmt = $pdo->prepare('SELECT id FROM customer_documents WHERE public_token=:token LIMIT 1');
        $stmt->execute([':token'=>$token]);
        $id = (int)$stmt->fetchColumn();
        if ($id < 1) {
            throw new RuntimeException('Die neu angelegte Dokument-ID konnte nicht ermittelt werden.');
        }
        return $id;
    }

    public static function absoluteStoredPath(array $document): string
    {
        $root = realpath(self::storageRoot());
        $relative = ltrim(str_replace('\\', '/', (string)($document['storage_path'] ?? '')), '/');
        $full = $root !== false ? realpath($root.'/'.$relative) : false;
        if ($root === false || $full === false || !is_file($full) || !str_starts_with($full, $root.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Gespeicherte Datei wurde nicht gefunden.');
        }
        return $full;
    }

    public static function storeUpload(PDO $pdo, int $customerId, ?int $contactId, ?int $offerId, array $file, ?int $userId, ?int $tenant = null): int
    {
        if ($tenant!==null) {
            if (!$pdo->inTransaction()) throw new RuntimeException('Mandanten-Upload benötigt eine Transaktion.');
            (new \App\Tenancy\TenantCustomerDocumentAccess($pdo))->context((int)$userId,$tenant,$customerId,(int)$offerId,'documents.upload');
        }
        self::requireReady($pdo);
        self::customer($pdo, $customerId);
        if ($contactId !== null) {
            $contact = $pdo->prepare('SELECT id FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $contact->execute([':id'=>$contactId, ':customer_id'=>$customerId]);
            if (!$contact->fetchColumn()) {
                throw new RuntimeException('Der Ansprechpartner gehört nicht zum ausgewählten Kunden.');
            }
        }
        if ($offerId !== null) {
            $offer = $pdo->prepare('SELECT id FROM offers WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $offer->execute([':id'=>$offerId, ':customer_id'=>$customerId]);
            if (!$offer->fetchColumn()) {
                throw new RuntimeException('Das ausgewählte Angebot gehört nicht zum ausgewählten Kunden.');
            }
        }
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Uploadfehler '.$error.'.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size < 1 || $size > 25 * 1024 * 1024) {
            throw new RuntimeException('Maximal 25 MB je Dokument erlaubt.');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('Ungültige Upload-Datei.');
        }
        $original = UploadFilename::normalize((string)($file['name'] ?? 'dokument'));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: 'application/octet-stream';
        $allowed = [
            'application/pdf','image/jpeg','image/png','image/webp','text/plain','text/csv','application/zip',
            'application/msword','application/vnd.ms-excel','application/vnd.ms-outlook',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
        $isEml = $extension === 'eml' && in_array($mime, ['message/rfc822','text/plain','application/octet-stream'], true);
        if (!in_array($mime, $allowed, true) && !$isEml) {
            throw new RuntimeException('Dateityp '.$mime.' ist nicht erlaubt.');
        }
        if ($isEml) {
            $mime = 'message/rfc822';
        }
        $safe = UploadFilename::normalize($original, 'dokument', 120);
        $dir = self::storageRoot().'/'.$customerId;
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Kundenordner konnte nicht angelegt werden.');
        }
        if ($tenant!==null && (is_link(dirname(__DIR__,2).'/storage') || is_link(self::storageRoot()) || is_link($dir) || realpath($dir)!==$dir)) {
            throw new RuntimeException('Ungültiges Dokumentenverzeichnis.');
        }
        $stored = bin2hex(random_bytes(18)).'_'.$safe;
        if (!move_uploaded_file($tmp, $dir.'/'.$stored)) {
            throw new RuntimeException('Dokument konnte nicht gespeichert werden.');
        }
        try {
        if ($tenant!==null && !chmod($dir.'/'.$stored,0660)) throw new RuntimeException('Dokument konnte nicht geschützt werden.');
        $creationToken = bin2hex(random_bytes(32));
        $stmt = $pdo->prepare('INSERT INTO customer_documents
            (customer_id,customer_contact_id,offer_id,document_type,title,original_name,stored_name,mime_type,file_size,storage_path,status,public_token,created_by,updated_by,created_at,updated_at)
            VALUES (:customer_id,:contact_id,:offer_id,"upload",:title,:original_name,:stored_name,:mime_type,:file_size,:storage_path,"draft",:public_token,:created_by,:updated_by,NOW(),NOW())');
        $stmt->execute([
            ':customer_id'=>$customerId,
            ':contact_id'=>$contactId ?: null,
            ':offer_id'=>$offerId ?: null,
            ':title'=>$original,
            ':original_name'=>$original,
            ':stored_name'=>$stored,
            ':mime_type'=>$mime,
            ':file_size'=>$size,
            ':storage_path'=>$customerId.'/'.$stored,
            ':public_token'=>$creationToken,
            ':created_by'=>$userId ?: null,
            ':updated_by'=>$userId ?: null,
        ]);
        $id = self::documentIdByToken($pdo, $creationToken);
        if ($tenant!==null) $pdo->prepare('UPDATE customer_documents SET tenant_id=? WHERE id=?')->execute([$tenant,$id]);
        self::event($pdo, $id, 'uploaded', $userId, '', '', ['filename'=>$original]);
        return $id;
        } catch (Throwable $error) {
            if ($tenant!==null) @unlink($dir.'/'.$stored);
            throw $error;
        }
    }

    public static function storeExternalBytes(PDO $pdo, int $customerId, string $originalName, string $declaredMime, string $binary, ?int $userId, ?int $tenant=null): int
    {
        if ($tenant!==null) {
            if(!$pdo->inTransaction())throw new RuntimeException('Mandantenimport benötigt eine Transaktion.');
            (new \App\Tenancy\TenantCustomerDocumentAccess($pdo))->context((int)$userId,$tenant,$customerId,0,'documents.upload');
        } elseif (\App\Tenancy\TenantCustomerDocumentMode::selected()) throw new RuntimeException('Dokumentimport benötigt einen geprüften Mandantenbezug.');
        self::requireReady($pdo);
        self::customer($pdo, $customerId);
        $size = strlen($binary);
        if ($size < 1 || $size > 25 * 1024 * 1024) {
            throw new RuntimeException('Maximal 25 MB je Dokument erlaubt.');
        }
        $original = UploadFilename::normalize($originalName, 'mail_anhang');
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary) ?: 'application/octet-stream';
        $allowed = [
            'application/pdf','image/jpeg','image/png','image/webp','text/plain','text/csv','application/zip',
            'application/msword','application/vnd.ms-excel','application/vnd.ms-outlook',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
        $isEml = $extension === 'eml' && in_array($detectedMime, ['message/rfc822','text/plain','application/octet-stream'], true);
        if (!in_array($detectedMime, $allowed, true) && !$isEml) {
            throw new RuntimeException('Dateityp '.$detectedMime.' ist nicht erlaubt.');
        }
        $mime = $isEml ? 'message/rfc822' : ($detectedMime !== 'application/octet-stream' ? $detectedMime : (trim($declaredMime) ?: $detectedMime));
        $safe = UploadFilename::normalize($original, 'mail_anhang', 120);
        $dir = self::storageRoot().'/'.$customerId;
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('Kundenordner konnte nicht angelegt werden.');
        }
        if($tenant!==null && (is_link($dir)||!str_starts_with((string)realpath($dir),realpath(self::storageRoot()).DIRECTORY_SEPARATOR)))throw new RuntimeException('Ungültiger Kundenordner.');
        $stored = bin2hex(random_bytes(18)).'_'.$safe;
        $full = $dir.'/'.$stored;
        if (file_put_contents($full, $binary, LOCK_EX) !== $size) {
            @unlink($full);throw new RuntimeException('Mailanhang konnte nicht gespeichert werden.');
        }
        if($tenant!==null)@chmod($full,0660);
        try {
            $creationToken = bin2hex(random_bytes(32));
            $stmt = $pdo->prepare('INSERT INTO customer_documents
                (customer_id,customer_contact_id,offer_id,document_type,title,original_name,stored_name,mime_type,file_size,storage_path,status,public_token,created_by,updated_by,created_at,updated_at)
                VALUES (:customer_id,NULL,NULL,"upload",:title,:original_name,:stored_name,:mime_type,:file_size,:storage_path,"draft",:public_token,:created_by,:updated_by,NOW(),NOW())');
            $stmt->execute([
                ':customer_id'=>$customerId, ':title'=>$original, ':original_name'=>$original, ':stored_name'=>$stored,
                ':mime_type'=>$mime, ':file_size'=>$size, ':storage_path'=>$customerId.'/'.$stored, ':public_token'=>$creationToken,
                ':created_by'=>$userId ?: null, ':updated_by'=>$userId ?: null,
            ]);
            $id = self::documentIdByToken($pdo, $creationToken);
            if($tenant!==null)$pdo->prepare('UPDATE customer_documents SET tenant_id=? WHERE id=?')->execute([$tenant,$id]);
            self::event($pdo, $id, 'uploaded_from_wemail', $userId, '', '', ['filename'=>$original]);
            return $id;
        } catch (Throwable $exception) {
            @unlink($full);
            throw $exception;
        }
    }

    public static function approvalRows(PDO $pdo, int $documentId): array
    {
        $stmt = $pdo->prepare('SELECT a.*,u.name approver_name,u.email approver_email
            FROM customer_document_approvals a JOIN users u ON u.id=a.approver_user_id
            WHERE a.document_id=:document_id ORDER BY u.name');
        $stmt->execute([':document_id'=>$documentId]);
        return $stmt->fetchAll() ?: [];
    }

    public static function createVersion(PDO $pdo, int $documentId, ?int $userId, string $changeType = 'save', ?int $sourceVersionNumber = null): int
    {
        if (!in_array($changeType, ['baseline', 'save', 'restore'], true)) {
            throw new RuntimeException('Ungültiger Typ der Dokumentversion.');
        }
        $contactColumn = CustomerDocumentContactService::ready($pdo) ? ',responsible_user_id' : '';
        $documentStmt = $pdo->prepare('SELECT customer_id,customer_contact_id,offer_id,offer_company_id,title,subject,body_html,document_date'.$contactColumn.'
            FROM customer_documents WHERE id=:id AND document_type="letter" LIMIT 1');
        $documentStmt->execute([':id'=>$documentId]);
        $snapshot = $documentStmt->fetch();
        if (!$snapshot) {
            throw new RuntimeException('Das Anschreiben für die Versionierung wurde nicht gefunden.');
        }
        $attachmentStmt = $pdo->prepare('SELECT attachment_document_id FROM customer_document_attachments
            WHERE document_id=:id ORDER BY sort_order,attachment_document_id');
        $attachmentStmt->execute([':id'=>$documentId]);
        $snapshot['attachment_ids'] = array_map('intval', $attachmentStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $snapshotJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($snapshotJson)) {
            throw new RuntimeException('Die Dokumentversion konnte nicht serialisiert werden.');
        }
        $versionStmt = $pdo->prepare('SELECT COALESCE(MAX(version_number),0)+1 FROM customer_document_versions WHERE document_id=:id');
        $versionStmt->execute([':id'=>$documentId]);
        $versionNumber = (int)$versionStmt->fetchColumn();
        $insert = $pdo->prepare('INSERT INTO customer_document_versions
            (document_id,version_number,snapshot_json,change_type,source_version_number,created_by,created_at)
            VALUES (:document_id,:version_number,:snapshot_json,:change_type,:source_version_number,:created_by,NOW())');
        $insert->execute([
            ':document_id'=>$documentId,
            ':version_number'=>$versionNumber,
            ':snapshot_json'=>$snapshotJson,
            ':change_type'=>$changeType,
            ':source_version_number'=>$sourceVersionNumber,
            ':created_by'=>$userId ?: null,
        ]);
        return $versionNumber;
    }

    public static function versionRows(PDO $pdo, int $documentId): array
    {
        $stmt = $pdo->prepare('SELECT v.id,v.document_id,v.version_number,v.change_type,v.source_version_number,v.created_at,u.name created_by_name
            FROM customer_document_versions v
            LEFT JOIN users u ON u.id=v.created_by
            WHERE v.document_id=:document_id
            ORDER BY v.version_number DESC');
        $stmt->execute([':document_id'=>$documentId]);
        return $stmt->fetchAll() ?: [];
    }

    public static function attachmentRows(PDO $pdo, int $documentId): array
    {
        $stmt = $pdo->prepare('SELECT d.* FROM customer_document_attachments a
            JOIN customer_documents d ON d.id=a.attachment_document_id
            WHERE a.document_id=:document_id ORDER BY a.sort_order,a.attachment_document_id');
        $stmt->execute([':document_id'=>$documentId]);
        return $stmt->fetchAll() ?: [];
    }

    public static function eventRows(PDO $pdo, int $documentId): array
    {
        $stmt = $pdo->prepare('SELECT e.*,u.name user_name FROM customer_document_events e
            LEFT JOIN users u ON u.id=e.user_id WHERE e.document_id=:document_id ORDER BY e.created_at DESC,e.id DESC');
        $stmt->execute([':document_id'=>$documentId]);
        return $stmt->fetchAll() ?: [];
    }

    private static function contactName(array $document): string
    {
        return trim(implode(' ', array_filter([
            (string)($document['contact_title'] ?? ''),
            (string)($document['contact_first_name'] ?? ''),
            (string)($document['contact_last_name'] ?? ''),
        ])));
    }

    private static function countryNameForAddress(string $country): string
    {
        $country = trim($country);
        if ($country === '' || preg_match('/^[a-z]{2}$/i', $country) !== 1) {
            return $country;
        }

        $code = strtoupper($country);
        if (is_callable([\App\Services\CountryCatalogService::class, 'name'])) {
            $name = trim((string)\App\Services\CountryCatalogService::name(\App\Core\Database::pdo(), $code));
            $name = trim((string)preg_replace('/\s*\('.preg_quote($code, '/').'\)\s*$/iu', '', $name));
            if ($name !== '' && strcasecmp($name, $code) !== 0) {
                return $name;
            }
        }
        if (class_exists(\Locale::class)) {
            $name = trim((string)\Locale::getDisplayRegion('und-'.$code, 'de'));
            if ($name !== '' && strcasecmp($name, $code) !== 0) {
                return $name;
            }
        }

        return [
            'AT'=>'Österreich', 'DE'=>'Deutschland', 'CH'=>'Schweiz', 'PL'=>'Polen',
            'CZ'=>'Tschechien', 'SK'=>'Slowakei', 'HU'=>'Ungarn', 'SI'=>'Slowenien',
            'HR'=>'Kroatien', 'IT'=>'Italien', 'FR'=>'Frankreich', 'NL'=>'Niederlande',
            'BE'=>'Belgien', 'LU'=>'Luxemburg', 'DK'=>'Dänemark', 'SE'=>'Schweden',
            'NO'=>'Norwegen', 'FI'=>'Finnland', 'GB'=>'Vereinigtes Königreich',
            'IE'=>'Irland', 'ES'=>'Spanien', 'PT'=>'Portugal', 'GR'=>'Griechenland',
            'RO'=>'Rumänien', 'BG'=>'Bulgarien', 'TR'=>'Türkei', 'UA'=>'Ukraine',
        ][$code] ?? $country;
    }

    private static function documentUserSignatureHtml(PDO $pdo, array $document, bool $prepareSchema = true): string
    {
        $userId = CustomerDocumentContactService::effectiveUserId($document);
        if ($userId < 1 && function_exists('current_user_id')) {
            $userId = (int)current_user_id();
        }
        if (
            $userId < 1
            || !is_callable('\App\Services\UserSignatureService::effectiveValues')
            || !is_callable('\App\Services\SignatureTemplateService::renderHtml')
            || !is_callable('\App\Services\SignatureTemplateService::templateHtml')
        ) {
            return '';
        }
        try {
            $template = (string)\App\Services\SignatureTemplateService::templateHtml($pdo);
            $template = preg_replace('/<img\b(?=[^>]*\{logo_url\})[^>]*>/isu', '', $template) ?? $template;
            return (string)\App\Services\SignatureTemplateService::renderHtml($pdo,
                \App\Services\UserSignatureService::effectiveValues($pdo, $userId, $prepareSchema),
                $template
            );
        } catch (Throwable $error) {
            if (!$prepareSchema) throw $error;
            return '';
        }
    }

    private static function contactSalutation(array $document, bool $withComma = true): string
    {
        $salutation = strtolower(trim((string)($document['contact_salutation'] ?? '')));
        $title = trim((string)($document['contact_title'] ?? ''));
        $lastName = trim((string)($document['contact_last_name'] ?? ''));
        $name = trim(($title !== '' ? $title.' ' : '').$lastName);
        $text = match ($salutation) {
            'frau', 'female', 'f' => $name !== '' ? 'Sehr geehrte Frau '.$name : 'Sehr geehrte Damen und Herren',
            'herr', 'male', 'm' => $name !== '' ? 'Sehr geehrter Herr '.$name : 'Sehr geehrte Damen und Herren',
            default => 'Sehr geehrte Damen und Herren',
        };
        return $text.($withComma ? ',' : '');
    }

    /** @return array<string,string> */
    public static function templateVariables(array $document, string $place = ''): array
    {
        $contactName = self::contactName($document);
        $dateSource = trim((string)($document['document_date'] ?? ''));
        if ($dateSource === '') {
            $dateSource = trim((string)($document['created_at'] ?? ''));
        }
        $timestamp = $dateSource !== '' ? strtotime($dateSource) : time();
        $date = date('d.m.Y', $timestamp !== false ? $timestamp : time());
        $variables = [
            '{customer_briefanrede}' => self::contactSalutation($document, true),
            '{customer.briefanrede}' => self::contactSalutation($document, true),
            '{customer.name}' => (string)($document['customer_name'] ?? ''),
            '{customer.name_addition}' => (string)($document['customer_name_addition'] ?? ''),
            '{customer.number}' => self::customerNumber($document),
            '{customer.street}' => (string)($document['customer_street'] ?? ''),
            '{customer.street_addition}' => (string)($document['customer_street_addition'] ?? ''),
            '{customer.zip}' => (string)($document['customer_zip'] ?? ''),
            '{customer.city}' => (string)($document['customer_city'] ?? ''),
            '{customer.contact}' => $contactName,
            '{customer.contact_name}' => $contactName,
            '{customer.ansprechpartner}' => $contactName,
            '{contact.briefanrede}' => self::contactSalutation($document, true),
            '{contact.salutation_formal}' => self::contactSalutation($document, false),
            '{contact.name}' => $contactName,
            '{contact.title}' => (string)($document['contact_title'] ?? ''),
            '{contact.first_name}' => (string)($document['contact_first_name'] ?? ''),
            '{contact.last_name}' => (string)($document['contact_last_name'] ?? ''),
            '{contact.email}' => (string)($document['contact_email'] ?? ''),
            '{document.number}' => (string)($document['document_number'] ?? ''),
            '{document.title}' => (string)($document['title'] ?? ''),
            '{document.subject}' => (string)($document['subject'] ?? ''),
            '{document.date}' => $date,
            '{document.place}' => $place,
            '{document.page_break}' => '',
            '{page.break}' => '',
            '{offer.number}' => (string)($document['offer_number'] ?? ''),
            '{offer.title}' => (string)($document['offer_title'] ?? ''),
            '{offer.project}' => (string)($document['offer_project_name'] ?? ''),
            '{company.name}' => (string)($document['offer_company_name'] ?? ''),
            '{company.sender_name}' => (string)($document['offer_company_sender_name'] ?? ''),
            '{company.sender_address}' => (string)($document['offer_company_sender_address'] ?? ''),
            '{user.name}' => (string)(!empty($document['responsible_user_id']) ? ($document['responsible_user_name'] ?? '') : ($document['created_by_name'] ?? '')),
            '{user.signature}' => (string)($document['_user_signature_html'] ?? ''),
            '{user.signatur}' => (string)($document['_user_signature_html'] ?? ''),
        ];
        foreach ($variables as $key => $value) {
            $variables['{'.$key.'}'] = $value;
        }
        uksort($variables, static fn(string $left, string $right): int => strlen($right) <=> strlen($left));
        return $variables;
    }

    public static function applyTemplateVariables(string $html, array $document, string $place = ''): string
    {
        foreach ([
            '{user.signature}', '{{user.signature}}', '{user.signatur}', '{{user.signatur}}',
            '{document.page_break}', '{{document.page_break}}', '{page.break}', '{{page.break}}',
        ] as $rawBlockToken) {
            $html = preg_replace(
                '/<p>\s*'.preg_quote($rawBlockToken, '/').'\s*<\/p>/iu',
                $rawBlockToken,
                $html
            ) ?? $html;
        }
        $replacements = array_map(static fn(string $value): string => e($value), self::templateVariables($document, $place));
        $signatureHtml = (string)($document['_user_signature_html'] ?? '');
        $replacements['{user.signature}'] = $signatureHtml;
        $replacements['{{user.signature}}'] = $signatureHtml;
        $replacements['{user.signatur}'] = $signatureHtml;
        $replacements['{{user.signatur}}'] = $signatureHtml;
        $replacements['{document.page_break}'] = '<pagebreak />';
        $replacements['{{document.page_break}}'] = '<pagebreak />';
        $replacements['{page.break}'] = '<pagebreak />';
        $replacements['{{page.break}}'] = '<pagebreak />';
        return strtr($html, $replacements);
    }

    private static function documentSettingNumber(string $key, float $fallback, float $minimum, float $maximum): float
    {
        $raw = str_replace(',', '.', trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $key, (string)$fallback)));
        $value = is_numeric($raw) ? (float)$raw : $fallback;
        return max($minimum, min($maximum, $value));
    }

    private static function documentFont(string $key, string $fallback = 'Montserrat'): string
    {
        $font = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $key, $fallback));
        return in_array($font, ['Montserrat', 'Helvetica', 'Times', 'Courier'], true) ? $font : $fallback;
    }

    private static function documentFontCut(string $key, string $fallback): string
    {
        $cut = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $key, $fallback));
        return in_array($cut, ['regular', 'semibold', 'bold'], true) ? $cut : $fallback;
    }

    private static function documentCutWeight(string $font, string $cut): string
    {
        if ($font === 'Montserrat') {
            return 'normal';
        }
        return match ($cut) {
            'semibold' => '600',
            'bold' => '700',
            default => '400',
        };
    }

    private static function documentFontCss(string $font, string $cut = 'regular'): string
    {
        return match ($font) {
            'Helvetica' => 'helvetica,sans-serif',
            'Times' => 'times,serif',
            'Courier' => 'courier,monospace',
            default => match ($cut) {
                'semibold' => 'montserratsemibold,sans-serif',
                'bold' => 'montserratbold,sans-serif',
                default => 'montserratregular,sans-serif',
            },
        };
    }

    private static function documentMpdfFont(string $font, string $cut = 'regular'): string
    {
        return match ($font) {
            'Helvetica' => 'helvetica',
            'Times' => 'times',
            'Courier' => 'courier',
            default => match ($cut) {
                'semibold' => 'montserratsemibold',
                'bold' => 'montserratbold',
                default => 'montserratregular',
            },
        };
    }

    /** @return array<string,float|string|bool> */
    public static function documentLayoutSettings(): array
    {
        $globalMarginLeft = self::documentSettingNumber('pdf_margin_left_mm', 15, 0, 100);
        $globalMarginRight = self::documentSettingNumber('pdf_margin_right_mm', 15, 0, 100);
        $globalMarginTop = self::documentSettingNumber('pdf_margin_top_mm', 20, 0, 100);
        $globalMarginBottom = self::documentSettingNumber('pdf_margin_bottom_mm', 20, 0, 100);
        $marginLeft = self::documentSettingNumber('customer_document_first_margin_left_mm', $globalMarginLeft, 0, 100);
        $marginRight = self::documentSettingNumber('customer_document_first_margin_right_mm', $globalMarginRight, 0, 100);
        $marginTop = self::documentSettingNumber('customer_document_first_margin_top_mm', max(112, $globalMarginTop), 0, 250);
        $marginBottom = self::documentSettingNumber('customer_document_first_margin_bottom_mm', $globalMarginBottom, 0, 100);
        $followingMarginLeft = self::documentSettingNumber('customer_document_following_margin_left_mm', $globalMarginLeft, 0, 100);
        $followingMarginRight = self::documentSettingNumber('customer_document_following_margin_right_mm', $globalMarginRight, 0, 100);
        $followingMarginTop = self::documentSettingNumber('customer_document_following_margin_top_mm', $globalMarginTop, 0, 250);
        $followingMarginBottom = self::documentSettingNumber('customer_document_following_margin_bottom_mm', $globalMarginBottom, 0, 100);
        $metaWidth = self::documentSettingNumber('customer_document_meta_width_mm', 67, 35, 100);
        $metaHeight = self::documentSettingNumber('customer_document_meta_height_mm', 18, 8, 60);
        $metaX = self::documentSettingNumber('customer_document_meta_x_mm', 128, 10, 190);
        $metaY = self::documentSettingNumber('customer_document_meta_y_mm', 80, 20, 180);
        $metaX = min($metaX, 200 - $metaWidth);
        $metaY = min($metaY, 287 - $metaHeight, max(20, $marginTop - $metaHeight - 11));
        return [
            'font_family' => self::documentFont('customer_document_font_family'),
            'bold_font_family' => self::documentFont('customer_document_bold_font_family'),
            'heading_font_family' => self::documentFont('customer_document_heading_font_family'),
            'body_font_cut' => self::documentFontCut('customer_document_body_font_cut', 'regular'),
            'heading_font_cut' => self::documentFontCut('customer_document_heading_font_cut', 'bold'),
            'address_font_cut' => self::documentFontCut('customer_document_address_font_cut', 'regular'),
            'sender_font_cut' => self::documentFontCut('customer_document_sender_font_cut', 'regular'),
            'meta_label_font_cut' => self::documentFontCut('customer_document_meta_label_font_cut', 'semibold'),
            'meta_value_font_cut' => self::documentFontCut('customer_document_meta_value_font_cut', 'regular'),
            'heading_alignment' => in_array(($alignment = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'customer_document_heading_alignment', 'left'))), ['left', 'center', 'right'], true) ? $alignment : 'left',
            'body_alignment' => in_array(($bodyAlignment = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'customer_document_body_alignment', 'left'))), ['left', 'justify'], true) ? $bodyAlignment : 'left',
            'heading_italic' => (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'customer_document_heading_italic', '0') === '1',
            'heading_underline' => (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'customer_document_heading_underline', '0') === '1',
            'font_size' => self::documentSettingNumber('customer_document_font_size_pt', 9, 6, 16),
            'heading_size' => self::documentSettingNumber('customer_document_heading_size_pt', 11, 8, 24),
            'line_height' => self::documentSettingNumber('customer_document_line_height', 1.45, 1, 2.5),
            'paragraph_spacing' => self::documentSettingNumber('customer_document_paragraph_spacing_mm', 4, 0, 15),
            'address_font_size' => self::documentSettingNumber('customer_document_address_font_size_pt', 9, 5, 16),
            'address_line_height' => self::documentSettingNumber('customer_document_address_line_height_mm', 4.5, 2, 10),
            'sender_font_size' => self::documentSettingNumber('customer_document_sender_font_size_pt', 5.5, 4, 12),
            'sender_margin_bottom' => self::documentSettingNumber('customer_document_sender_margin_bottom_mm', 5, 0, 15),
            'sender_line' => trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(),
                'customer_document_sender_line',
                'Wenzel Logistics GmbH - Am Terminal 5A - 8402 Werndorf'
            )),
            'margin_left' => $marginLeft,
            'margin_right' => $marginRight,
            'margin_top' => $marginTop,
            'margin_bottom' => $marginBottom,
            'following_margin_left' => $followingMarginLeft,
            'following_margin_right' => $followingMarginRight,
            'following_margin_top' => $followingMarginTop,
            'following_margin_bottom' => $followingMarginBottom,
            'meta_x' => $metaX,
            'meta_y' => $metaY,
            'meta_width' => $metaWidth,
            'meta_height' => $metaHeight,
            'meta_font_size' => self::documentSettingNumber('customer_document_meta_font_size_pt', 7, 5, 12),
            'meta_line_height' => self::documentSettingNumber('customer_document_meta_line_height_mm', 4, 2, 10),
            'meta_date_gap' => self::documentSettingNumber('customer_document_meta_date_gap_mm', 3, 0, 30),
            'meta_rows' => trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(),
                'customer_document_meta_rows',
                "Kundennummer|{customer.number}\nDokumentnummer|{document.number}"
            )),
            // GM-5 (29.11.2026): place of the letter from the same tenant design context as the layout.
            'place' => trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'customer_document_place', 'Werndorf')) ?: 'Werndorf',
        ];
    }

    private static function documentMetaHtml(array $document, string $place, string $template): string
    {
        $rows = [];
        foreach (preg_split('/\R/u', $template, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            [$label, $value] = array_pad(explode('|', $line, 2), 2, '');
            $label = trim($label);
            $value = trim($value);
            if ($label === '' && $value === '') {
                continue;
            }
            $resolvedLabel = strtr($label, self::templateVariables($document, $place));
            $resolvedValue = strtr($value, self::templateVariables($document, $place));
            if (trim(strip_tags($resolvedValue)) === '') {
                continue;
            }
            $rows[] = '<tr><td class="meta-label">'.e($resolvedLabel).'</td><td class="meta-value">'.e($resolvedValue).'</td></tr>';
            if (count($rows) >= 10) {
                break;
            }
        }
        if (!$rows) {
            $rows = [
                '<tr><td class="meta-label">Kundennummer</td><td class="meta-value">'.e(self::customerNumber($document)).'</td></tr>',
                '<tr><td class="meta-label">Dokumentnummer</td><td class="meta-value">'.e((string)$document['document_number']).'</td></tr>',
            ];
        }
        return '<div class="meta"><table>'.implode('', $rows).'</table></div>';
    }

    public static function pdfBinary(PDO $pdo, int $documentId, bool $withAttachments = true): array
    {
        $document = self::document($pdo, $documentId);
        if ((string)$document['document_type'] === 'upload') {
            $binary = file_get_contents(self::absoluteStoredPath($document));
            if (!is_string($binary)) {
                throw new RuntimeException('Dokument konnte nicht gelesen werden.');
            }
            return [(string)($document['original_name'] ?: $document['title']), $binary, (string)($document['mime_type'] ?: 'application/octet-stream')];
        }
        return self::letterPdfBinary($pdo, $document, $withAttachments ? self::attachmentRows($pdo, $documentId) : []);
    }

    /** Prepared tenant entry. No route activation; never reload documents outside the capture. */
    public static function offerLetterPdfBinary(PDO $pdo, int $actor, int $tenant, int $offerId, int $documentId, bool $withAttachments = true): array
    {
        return (new \App\Tenancy\TenantOfferCustomerLetterCapture($pdo))->withSnapshot(
            $actor, $tenant, $offerId, $documentId,
            static function (array $captured, array $attachments) use ($pdo, $tenant, $offerId, $documentId, $withAttachments): array {
                self::requireReady($pdo);
                // Add the existing recipient/contact projection inside the same read-only
                // transaction, retaining explicit ownership constraints on this query too.
                $document = self::readDocument($pdo, $documentId, $tenant, $offerId);
                foreach ($captured as $key => $value) {
                    if (!array_key_exists($key, $document) || $document[$key] !== $value) {
                        throw new RuntimeException('Briefdatenstand stimmt nicht überein.');
                    }
                }
                $document['_user_signature_html'] = self::documentUserSignatureHtml($pdo, $document, false);
                return (new \App\Tenancy\TenantCustomerDocumentFileSnapshot(dirname(__DIR__, 2)))->withFiles(
                    $tenant, $withAttachments ? $attachments : [],
                    static fn(array $files): array => self::letterPdfBinary($pdo, $document,
                        $withAttachments ? $attachments : [],
                        static fn(array $attachment): string => $files[(int)$attachment['id']])
                );
            }
        );
    }

    /** Only for an already authorised tenant/token snapshot; preserves the existing PDF renderer. */
    public static function tenantBinaryInSnapshot(PDO $pdo,int $tenant,array $captured,array $attachments,bool $withAttachments=true): array
    {
        if (!$pdo->inTransaction() || (int)($captured['tenant_id']??0)!==$tenant || $tenant<1) throw new RuntimeException('Dokumentmomentaufnahme fehlt.');
        $files=new \App\Tenancy\TenantCustomerDocumentFileSnapshot(dirname(__DIR__,2));
        if ($captured['document_type']==='upload') {
            return $files->withFiles($tenant,[$captured],static function(array $paths)use($captured):array {
                $binary=file_get_contents($paths[(int)$captured['id']]);
                if (!is_string($binary)) throw new RuntimeException('Datei konnte nicht gelesen werden.');
                return [(string)($captured['original_name']?:$captured['title']),$binary,(string)($captured['mime_type']?:'application/octet-stream')];
            });
        }
        $document=self::readDocument($pdo,(int)$captured['id'],$tenant,(int)($captured['offer_id']??0));
        foreach ($captured as $key=>$value) if (!array_key_exists($key,$document) || $document[$key]!==$value) throw new RuntimeException('Dokumentstand stimmt nicht überein.');
        $document['_user_signature_html']=self::documentUserSignatureHtml($pdo,$document,false);
        return $files->withFiles($tenant,$withAttachments?$attachments:[],static fn(array $paths):array=>self::letterPdfBinary($pdo,$document,$withAttachments?$attachments:[],static fn(array $attachment):string=>$paths[(int)$attachment['id']]));
    }

    /** One unchanged renderer for the legacy projection and the verified tenant snapshot. */
    private static function letterPdfBinary(PDO $pdo, array $document, array $attachments, ?callable $attachmentPath = null): array
    {
        if (!class_exists(Mpdf::class)) {
            throw new RuntimeException('mPDF ist nicht verfügbar.');
        }
        $layout = self::layoutForDocument($pdo, $document);
        $offerCompany=OfferCompanyService::companyForDocument($pdo,$document);
        $companySenderName=trim((string)($offerCompany['sender_name']??$offerCompany['name']??''));
        $companySenderAddress=trim((string)($offerCompany['sender_address']??''));
        $companySenderAddress=trim((string)preg_replace('/\s*[\r\n]+\s*/u', ' · ', $companySenderAddress));
        if($companySenderAddress!==''&&$companySenderName!==''&&!str_starts_with(mb_strtolower($companySenderAddress,'UTF-8'),mb_strtolower($companySenderName,'UTF-8')))$companySenderAddress=$companySenderName.' - '.$companySenderAddress;
        if($companySenderAddress!=='')$layout['sender_line']=$companySenderAddress;
        $document['_user_signature_html'] ??= self::documentUserSignatureHtml($pdo, $document);
        $fontCss = self::documentFontCss((string)$layout['font_family']);
        $bodyFontCss = self::documentFontCss((string)$layout['font_family'], (string)$layout['body_font_cut']);
        $boldFontCss = self::documentFontCss((string)$layout['bold_font_family'], 'bold');
        $headingFontCss = self::documentFontCss((string)$layout['heading_font_family'], (string)$layout['heading_font_cut']);
        $addressFontCss = self::documentFontCss((string)$layout['font_family'], (string)$layout['address_font_cut']);
        $senderFontCss = self::documentFontCss((string)$layout['font_family'], (string)$layout['sender_font_cut']);
        $metaLabelFontCss = self::documentFontCss((string)$layout['font_family'], (string)$layout['meta_label_font_cut']);
        $metaValueFontCss = self::documentFontCss((string)$layout['font_family'], (string)$layout['meta_value_font_cut']);
        $bodyWeight = self::documentCutWeight((string)$layout['font_family'], (string)$layout['body_font_cut']);
        $boldWeight = self::documentCutWeight((string)$layout['bold_font_family'], 'bold');
        $headingWeight = self::documentCutWeight((string)$layout['heading_font_family'], (string)$layout['heading_font_cut']);
        $addressWeight = self::documentCutWeight((string)$layout['font_family'], (string)$layout['address_font_cut']);
        $senderWeight = self::documentCutWeight((string)$layout['font_family'], (string)$layout['sender_font_cut']);
        $metaLabelWeight = self::documentCutWeight((string)$layout['font_family'], (string)$layout['meta_label_font_cut']);
        $metaValueWeight = self::documentCutWeight((string)$layout['font_family'], (string)$layout['meta_value_font_cut']);
        $headingStyle = $layout['heading_italic'] ? 'italic' : 'normal';
        $headingDecoration = $layout['heading_underline'] ? 'underline' : 'none';
        $fontDir = dirname(__DIR__, 2).'/storage/fonts/montserrat';
        $mpdf = new CustomerDocumentPdf([
            'mode'=>'utf-8',
            'format'=>'A4',
            'tempDir'=>self::mpdfTempRoot(),
            'margin_left'=>$layout['margin_left'],
            'margin_right'=>$layout['margin_right'],
            'margin_top'=>$layout['margin_top'],
            'margin_bottom'=>$layout['margin_bottom'],
            'margin_footer'=>max(8, (float)$layout['margin_bottom'] - 9),
            'shrink_tables_to_fit'=>1,
            'fontDir'=>array_merge((new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'], [$fontDir]),
            'fontdata'=>array_merge((new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'], [
                'montserratregular'=>[
                    'R'=>'Montserrat-Regular.ttf',
                    'B'=>'Montserrat-Regular.ttf',
                    'I'=>'Montserrat-Italic.ttf',
                    'BI'=>'Montserrat-Italic.ttf',
                ],
                'montserratsemibold'=>[
                    'R'=>'Montserrat-SemiBold.ttf',
                    'B'=>'Montserrat-SemiBold.ttf',
                    'I'=>'Montserrat-SemiBoldItalic.ttf',
                    'BI'=>'Montserrat-SemiBoldItalic.ttf',
                ],
                'montserratbold'=>[
                    'R'=>'Montserrat-Bold.ttf',
                    'B'=>'Montserrat-Bold.ttf',
                    'I'=>'Montserrat-BoldItalic.ttf',
                    'BI'=>'Montserrat-BoldItalic.ttf',
                ],
            ]),
            'default_font'=>self::documentMpdfFont((string)$layout['font_family'], (string)$layout['body_font_cut']),
        ], [
            'left'=>(float)$layout['following_margin_left'],
            'right'=>(float)$layout['following_margin_right'],
            'top'=>(float)$layout['following_margin_top'],
            'bottom'=>(float)$layout['following_margin_bottom'],
            'footer'=>max(8, (float)$layout['following_margin_bottom'] - 9),
        ]);
        $mpdf->SetTitle((string)$document['document_number'].' - '.(string)$document['title']);
        $mpdf->SetAuthor($companySenderName!==''?$companySenderName:'Wenzel Logistics GmbH');
        $letterheadTemplate = self::documentLetterheadTemplatePath($pdo,$document);
        if ($letterheadTemplate !== '') $mpdf->SetDocTemplate($letterheadTemplate, true);
        $contactName = self::contactName($document);
        $addressLines = array_filter([
            (string)$document['customer_name'],
            (string)($document['customer_name_addition'] ?? ''),
            $contactName !== '' ? 'z. H. '.$contactName : '',
            (string)($document['customer_street'] ?? ''),
            (string)($document['customer_street_addition'] ?? ''),
            trim((string)($document['customer_zip'] ?? '').' '.(string)($document['customer_city'] ?? '')),
            self::countryNameForAddress((string)($document['customer_country_code'] ?? '')),
        ]);
        $attachmentNames = array_map(static fn(array $row): string => (string)($row['original_name'] ?: $row['title']), $attachments);
        $place = trim((string)($offerCompany['document_place']??''));
        if($place==='')$place=(string)($layout['place'] ?? 'Werndorf');
        $css = 'body{font-family:'.$bodyFontCss.';font-size:'.$layout['font_size'].'pt;font-weight:'.$bodyWeight.';color:#111}
            strong,b{font-family:'.$boldFontCss.';font-weight:'.$boldWeight.'}
            .address{font-family:'.$addressFontCss.';font-size:'.$layout['address_font_size'].'pt;font-weight:'.$addressWeight.';line-height:'.$layout['address_line_height'].'mm}
            .sender{font-family:'.$senderFontCss.';font-size:'.$layout['sender_font_size'].'pt;font-weight:'.$senderWeight.';color:#555;margin-bottom:'.$layout['sender_margin_bottom'].'mm;white-space:nowrap}
            .meta{font-family:'.$fontCss.';font-size:'.$layout['meta_font_size'].'pt}
            .meta table{border-collapse:collapse;width:100%;font-size:'.$layout['meta_font_size'].'pt}
            .meta td{padding:0;font-size:'.$layout['meta_font_size'].'pt;line-height:'.$layout['meta_line_height'].'mm}
            .meta td.meta-label{width:28mm;font-family:'.$metaLabelFontCss.';font-weight:'.$metaLabelWeight.'}
            .meta td.meta-value{font-family:'.$metaValueFontCss.';font-weight:'.$metaValueWeight.'}
            .date{font-family:'.$addressFontCss.';font-size:8pt;font-weight:'.$addressWeight.'}
            h1{font-family:'.$headingFontCss.';font-size:'.$layout['heading_size'].'pt;margin:0 0 10mm;font-weight:'.$headingWeight.';font-style:'.$headingStyle.';text-decoration:'.$headingDecoration.';text-align:'.$layout['heading_alignment'].'}
            p{margin:0 0 '.$layout['paragraph_spacing'].'mm;line-height:'.$layout['line_height'].';text-align:'.$layout['body_alignment'].'}
            ul,ol{margin:0 0 '.$layout['paragraph_spacing'].'mm 5mm;line-height:'.$layout['line_height'].'}li,blockquote{text-align:'.$layout['body_alignment'].'}table{border-collapse:collapse}
            .pipe-table{table-layout:fixed;margin:0 0 '.$layout['paragraph_spacing'].'mm;line-height:'.$layout['line_height'].';text-align:left}
            .pipe-table td{padding:0 8mm 0 0;vertical-align:top;font-size:'.$layout['font_size'].'pt;text-align:left}
            .pipe-table td:last-child{padding-right:0}
            .attachments{margin-top:10mm;font-size:8pt}.attachments strong{display:block;margin-bottom:2mm}';
        $addressHtml = '<div class="address"><div class="sender">'.e((string)$layout['sender_line']).'</div>'
            .implode('<br>', array_map(static fn(string $line): string => e($line), $addressLines)).'</div>';
        $metaHtml = self::documentMetaHtml($document, $place, (string)$layout['meta_rows']);
        $metaRowCount = max(1, substr_count($metaHtml, '<tr>'));
        $metaContentHeight = $metaRowCount * (float)$layout['meta_line_height'];
        $documentDate = trim((string)($document['document_date'] ?? '')) ?: (string)$document['created_at'];
        $dateHtml = '<div class="date">'.e($place.', '.date('d.m.Y', strtotime($documentDate))).'</div>';
        $html = '<h1>'.e((string)($document['subject'] ?: $document['title'])).'</h1>';
        $bodyHtml = self::applyTemplateVariables(self::sanitizeBodyHtml((string)$document['body_html']), $document, $place);
        $html .= self::pipeRowsToTables(
            $bodyHtml,
            210 - (float)$layout['margin_left'] - (float)$layout['margin_right']
        );
        if ($attachmentNames) {
            $html .= '<div class="attachments"><strong>Anlagen</strong>'.implode('<br>', array_map(static fn(string $name): string => e($name), $attachmentNames)).'</div>';
        }
        $mpdf->WriteHTML($css, HTMLParserMode::HEADER_CSS);
        $mpdf->SetHTMLFooter(
            '<table style="width:100%;font-family:'.$fontCss.';font-size:7pt"><tr><td>'
            .e((string)$document['document_number'])
            .'</td><td style="text-align:right">Seite {PAGENO} von {nbpg}</td></tr></table>'
        );
        $addressWidth = min(88, 210 - (float)$layout['margin_left'] - (float)$layout['margin_right']);
        $mpdf->WriteFixedPosHTML($addressHtml, (float)$layout['margin_left'], 49, $addressWidth, 45, 'visible');
        $mpdf->WriteFixedPosHTML($metaHtml, (float)$layout['meta_x'], (float)$layout['meta_y'], (float)$layout['meta_width'], (float)$layout['meta_height'], 'visible');
        $mpdf->WriteFixedPosHTML($dateHtml,
            (float)$layout['meta_x'],
            (float)$layout['meta_y'] + $metaContentHeight + (float)$layout['meta_date_gap'],
            (float)$layout['meta_width'],
            8,
            'visible'
        );
        $mpdf->WriteHTML($html, HTMLParserMode::HTML_BODY);
        if (!$attachments) {
            self::applyPdfProtection($mpdf);
            return [self::pdfFilename($document), $mpdf->Output('', Destination::STRING_RETURN), 'application/pdf'];
        }
        $letterBinary = $mpdf->Output('', Destination::STRING_RETURN);
        $merged = new Mpdf([
            'mode'=>'utf-8',
            'format'=>'A4',
            'tempDir'=>self::mpdfTempRoot(),
            'margin_left'=>0,
            'margin_right'=>0,
            'margin_top'=>0,
            'margin_bottom'=>0,
        ]);
        $tempMain = tempnam(sys_get_temp_dir(), 'customer-letter-');
        if ($tempMain === false || file_put_contents($tempMain, $letterBinary) === false) {
            throw new RuntimeException('Temporäre Brief-PDF konnte nicht erstellt werden.');
        }
        $tempFiles = [$tempMain];
        try {
            self::appendPdf($merged, $tempMain);
            $associated = [];
            foreach ($attachments as $attachment) {
                $path = $attachmentPath !== null ? $attachmentPath($attachment) : self::absoluteStoredPath($attachment);
                $name = (string)($attachment['original_name'] ?: $attachment['title']);
                $mime = (string)($attachment['mime_type'] ?: 'application/octet-stream');
                $associated[] = ['path'=>$path,'name'=>$name,'mime'=>$mime,'description'=>'Anlage zu '.$document['document_number'],'AFRelationship'=>'Data'];
                if ($mime === 'application/pdf' || strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf') {
                    self::appendPdf($merged, $path);
                }
            }
            if ($associated) {
                $merged->SetAssociatedFiles($associated);
            }
            self::applyPdfProtection($merged);
            return [self::pdfFilename($document), $merged->Output('', Destination::STRING_RETURN), 'application/pdf'];
        } finally {
            foreach ($tempFiles as $temp) {
                @unlink($temp);
            }
        }
    }

    public static function pdfOwnerPassword(): string
    {
        $encrypted = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'customer_document_pdf_owner_password_encrypted', ''));
        if ($encrypted === '') {
            throw new RuntimeException('In den Dokumenteinstellungen ist noch kein PDF-Schutzkennwort hinterlegt.');
        }
        return CustomerDocumentPasswordCrypto::decrypt($encrypted);
    }

    private static function applyPdfProtection(Mpdf $mpdf): void
    {
        $mpdf->SetProtection(
            ['print', 'print-highres', 'copy', 'extract'],
            '',
            self::pdfOwnerPassword(),
            128
        );
    }

    private static function appendPdf(Mpdf $target, string $path): void
    {
        $pageCount = $target->setSourceFile($path);
        for ($page = 1; $page <= $pageCount; $page++) {
            self::appendPdfPage($target, $path, $page);
        }
    }

    private static function appendPdfPage(Mpdf $target, string $path, int $page = 1): void
    {
        $pageCount = $target->setSourceFile($path);
        if ($page < 1 || $page > $pageCount) {
            throw new RuntimeException('Die PDF-Vorlage enthält keine verwendbare Seite.');
        }
        $template = $target->importPage($page);
        $size = $target->getTemplateSize($template);
        $width = (float)($size['width'] ?? 210);
        $height = (float)($size['height'] ?? 297);
        $target->AddPageByArray(['orientation'=>$width > $height ? 'L' : 'P','sheet-size'=>[$width,$height],'margin-left'=>0,'margin-right'=>0,'margin-top'=>0,'margin-bottom'=>0]);
        $target->useTemplate($template, 0, 0, $width, $height, true);
    }

    public static function pdfFilename(array $document): string
    {
        $base = trim((string)($document['document_number'] ?? 'Dokument')).'-'.trim((string)($document['title'] ?? 'Anschreiben'));
        return (preg_replace('/[^A-Za-z0-9._-]+/', '-', $base) ?: 'Dokument').'.pdf';
    }

    public static function publicUrl(array $document): string
    {
        $token = trim((string)($document['public_token'] ?? ''));
        return $token !== '' ? self::systemUrl('/dokument?token='.rawurlencode($token)) : '';
    }

    public static function systemUrl(string $path): string
    {
        $base = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(),
            'app_url',
            \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_base_url', 'https://weconnect.wenzel-logistics.com')
        ));
        if ($base === '') {
            $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
            if ($host !== '') {
                $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
                $base = $scheme.'://'.$host;
            }
        }
        return $base !== '' ? rtrim($base, '/').'/'.ltrim($path, '/') : $path;
    }

    public static function sendLinkMail(PDO $pdo, array $document, string $to, string $subject, string $message, bool $internal): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Eine gültige Empfängeradresse ist erforderlich.');
        }
        [$fromEmail, $fromName, $replyTo] = \App\Services\PublicRequestMailService::senderContext();
        $body = '<div style="font-family:Montserrat,Arial,sans-serif;color:#111429">'
            .'<p>'.nl2br(e($message)).'</p><p><a href="'.e(self::publicUrl($document)).'" style="display:inline-block;padding:10px 16px;background:#82bc21;color:#111429;text-decoration:none;font-weight:700;border-radius:6px">Dokument öffnen</a></p>'
            .'<p style="color:#667085;font-size:12px">'.e((string)$document['document_number']).'</p></div>';
        if (!\App\Services\MailDeliveryService::attachments($to, $subject, $body, $fromEmail, $fromName, $replyTo, [], '', '', true)) {
            throw new RuntimeException('Die Nachricht konnte nicht versendet werden.');
        }
        self::event($pdo, (int)$document['id'], $internal ? 'sent_internal' : 'sent_contact', current_user_id(), $message, $to);
        Audit::log('customer_document.'.($internal ? 'sent_internal' : 'sent_contact'), current_user_id(), 'customer_document', (string)$document['id'], ['to'=>$to]);
    }
}
