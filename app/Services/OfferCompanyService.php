<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class OfferCompanyService
{
    public static function ensureSchema(PDO $pdo): void
    {
        if(\App\Tenancy\OfferReadMode::enabled() || $pdo->inTransaction()){
            if(!\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_companies'))throw new \RuntimeException('Angebotsschema muss vor dem Mandantenbetrieb installiert werden.');
            return;
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS offer_companies (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(190) NOT NULL,
            number_prefix VARCHAR(20) NOT NULL,
            service_scope VARCHAR(30) NOT NULL DEFAULT 'all',
            letterhead_path VARCHAR(500) NULL,
            sender_name VARCHAR(190) NULL,
            sender_address VARCHAR(500) NULL,
            signature_website_url VARCHAR(500) NULL,
            signature_logo_url VARCHAR(500) NULL,
            signature_address VARCHAR(500) NULL,
            signature_extra TEXT NULL,
            signature_phone VARCHAR(100) NULL,
            signature_uid VARCHAR(100) NULL,
            signature_company_register VARCHAR(190) NULL,
            signature_court VARCHAR(190) NULL,
            signature_legal_notes TEXT NULL,
            signature_certifications TEXT NULL,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 100,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_offer_companies_prefix (number_prefix),
            INDEX idx_offer_companies_active (is_active, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'offer_company_id')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN offer_company_id INT UNSIGNED NULL AFTER offer_number, ADD INDEX idx_offers_offer_company (offer_company_id)');
        }
        foreach ([
            'document_letterhead_path'=>'VARCHAR(500) NULL AFTER letterhead_path',
            'document_following_letterhead_path'=>'VARCHAR(500) NULL AFTER document_letterhead_path',
            'document_place'=>'VARCHAR(190) NULL AFTER document_following_letterhead_path',
            'signature_website_url'=>'VARCHAR(500) NULL AFTER sender_address',
            'signature_logo_url'=>'VARCHAR(500) NULL AFTER signature_website_url',
            'signature_address'=>'VARCHAR(500) NULL AFTER signature_logo_url',
            'signature_extra'=>'TEXT NULL AFTER signature_address',
            'signature_phone'=>'VARCHAR(100) NULL AFTER signature_extra',
            'signature_uid'=>'VARCHAR(100) NULL AFTER signature_phone',
            'signature_company_register'=>'VARCHAR(190) NULL AFTER signature_uid',
            'signature_court'=>'VARCHAR(190) NULL AFTER signature_company_register',
            'signature_legal_notes'=>'TEXT NULL AFTER signature_court',
            'signature_certifications'=>'TEXT NULL AFTER signature_legal_notes',
        ] as $column=>$definition) {
            if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_companies', $column)) $pdo->exec('ALTER TABLE offer_companies ADD COLUMN '.$column.' '.$definition);
        }
        $count = (int)$pdo->query('SELECT COUNT(*) FROM offer_companies')->fetchColumn();
        if ($count === 0) {
            $prefix = self::cleanPrefix(\App\Services\OfferSettingStore::get($pdo, 'offer_number_prefix', 'AN'));
            $stmt = $pdo->prepare('INSERT INTO offer_companies (name,number_prefix,service_scope,is_default,is_active,sort_order,created_at,updated_at) VALUES (:name,:prefix,"all",1,1,10,NOW(),NOW())');
            $stmt->execute([':name'=>'Wenzel Logistics GmbH', ':prefix'=>$prefix]);
        }
        $defaultId = self::defaultId($pdo);
        if ($defaultId > 0) {
            $pdo->prepare('UPDATE offers SET offer_company_id=:company WHERE offer_company_id IS NULL')->execute([':company'=>$defaultId]);
        }
    }

    public static function all(PDO $pdo, bool $activeOnly = true): array
    {
        self::ensureSchema($pdo);
        $where = $activeOnly ? ' WHERE is_active=1' : '';
        return $pdo->query('SELECT * FROM offer_companies'.$where.' ORDER BY is_default DESC,sort_order,name,id')->fetchAll() ?: [];
    }

    /** Previous (legacy owner) path, decision E1 (09.11.2026): companies owned by another tenant are not offered. */
    public static function legacyPathAll(PDO $pdo, bool $activeOnly = true): array
    {
        self::ensureSchema($pdo);
        $where = ' WHERE 1=1'.($activeOnly ? ' AND c.is_active=1' : '').\App\Tenancy\LegacyOfferResourceFilter::condition($pdo, 'company', 'c');
        return $pdo->query('SELECT c.* FROM offer_companies c'.$where.' ORDER BY c.is_default DESC,c.sort_order,c.name,c.id')->fetchAll() ?: [];
    }

    /** Same rule as legacyPathAll() for a single company (saving on the previous path). */
    public static function legacyPathAllows(PDO $pdo, int $id): bool
    {
        if ($id < 1) return false;
        $stmt = $pdo->prepare('SELECT 1 FROM offer_companies c WHERE c.id=?'.\App\Tenancy\LegacyOfferResourceFilter::condition($pdo, 'company', 'c'));
        $stmt->execute([$id]);
        return (bool)$stmt->fetchColumn();
    }

    public static function find(PDO $pdo, int $id, bool $activeOnly = false): ?array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT * FROM offer_companies WHERE id=:id'.($activeOnly ? ' AND is_active=1' : '').' LIMIT 1');
        $stmt->execute([':id'=>$id]);
        return $stmt->fetch() ?: null;
    }

    public static function defaultId(PDO $pdo): int
    {
        $id = (int)$pdo->query('SELECT id FROM offer_companies WHERE is_active=1 ORDER BY is_default DESC,sort_order,id LIMIT 1')->fetchColumn();
        return $id;
    }

    public static function defaultIdForUser(PDO $pdo, int $userId): int
    {
        $intermodal = false;
        if ($userId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'users')) {
            try {
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) {
                    $departmentSources = [];
                    $joins = [];
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'department')) $departmentSources[] = 'NULLIF(wc.department,"")';
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'department_id') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments')) {
                        array_unshift($departmentSources, 'NULLIF(wcd.name,"")');
                        $joins[] = 'LEFT JOIN wenzel_contact_departments wcd ON wcd.id=wc.department_id';
                    }
                    if ($departmentSources) {
                        $select = 'COALESCE('.implode(', ', $departmentSources).', "") AS department_name';
                        $stmt = $pdo->prepare('SELECT '.$select.' FROM users u JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id '.implode(' ', $joins).' WHERE u.id=:id LIMIT 1');
                        $stmt->execute([':id'=>$userId]);
                        $intermodal = self::isIntermodalDepartment((string)($stmt->fetchColumn() ?: ''));
                    }
                }
            } catch (\Throwable $e) {
                error_log('Offer company user-department lookup failed: '.$e->getMessage());
            }
        }

        $scope = $intermodal ? 'intermodal' : 'all';
        $nameOrder = $intermodal
            ? "CASE WHEN LOWER(name) LIKE '%wecombi%' THEN 0 ELSE 1 END"
            : "CASE WHEN LOWER(name) LIKE '%wenzel%logistics%' THEN 0 ELSE 1 END";
        $stmt = $pdo->prepare('SELECT id FROM offer_companies WHERE is_active=1 AND service_scope=:scope ORDER BY '.$nameOrder.',is_default DESC,sort_order,id LIMIT 1');
        $stmt->execute([':scope'=>$scope]);
        $id = (int)($stmt->fetchColumn() ?: 0);
        return $id > 0 ? $id : self::defaultId($pdo);
    }

    public static function isIntermodalDepartment(string $department): bool
    {
        return str_contains(mb_strtolower(trim($department), 'UTF-8'), 'intermodal');
    }

    public static function offerNumberForCompanyChange(string $offerNumber, string $oldPrefix, string $newPrefix): string
    {
        $offerNumber = trim($offerNumber);
        $oldPrefix = self::cleanPrefix($oldPrefix);
        $newPrefix = self::cleanPrefix($newPrefix);
        if ($offerNumber === '' || $newPrefix === '' || $oldPrefix === $newPrefix) return $offerNumber;
        if ($oldPrefix !== '' && str_starts_with(strtoupper($offerNumber), strtoupper($oldPrefix))) {
            return $newPrefix.substr($offerNumber, strlen($oldPrefix));
        }
        return (string)(preg_replace('/^[A-Za-z]+/', $newPrefix, $offerNumber, 1) ?? $offerNumber);
    }

    public static function companyForOffer(PDO $pdo, array $offer): ?array
    {
        $id = (int)($offer['offer_company_id'] ?? 0);
        return $id > 0 ? self::find($pdo, $id) : self::find($pdo, self::defaultId($pdo));
    }

    public static function letterheadPath(PDO $pdo, array $offer): ?string
    {
        $company = self::companyForOffer($pdo, $offer);
        $path = trim((string)($company['letterhead_path'] ?? ''));
        if ($path !== '') {
            $absolute = str_starts_with($path, '/') ? $path : dirname(__DIR__, 2).'/'.ltrim($path, '/');
            if (is_file($absolute)) return $absolute;
        }
        return \App\Services\StoredAssetService::branding($pdo, 'offer_letterhead_pdf') ?: null;
    }

    public static function companyForDocument(PDO $pdo, array $document): ?array
    {
        $id = (int)($document['offer_company_id'] ?? 0);
        if ($id > 0) return self::find($pdo, $id);
        // GM-5 (29.11.2026, Nutzerentscheidung): a tenant's document without company uses that tenant's identity company,
        // never the global default (= the legacy owner's company). Documents without tenant keep the global default.
        $tenant = (int)($document['tenant_id'] ?? 0);
        if ($tenant > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'tenant_company_identity_assignments')) {
            $s = $pdo->prepare('SELECT company_id FROM tenant_company_identity_assignments WHERE tenant_id=? ORDER BY company_id LIMIT 2');
            $s->execute([$tenant]);
            $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
            return count($ids) === 1 ? self::find($pdo, $ids[0]) : null;
        }
        return self::find($pdo, self::defaultId($pdo));
    }

    public static function documentLetterheadPath(PDO $pdo, array $document, bool $followingPage = false, bool $includeOfferFallback = true): ?string
    {
        $company = self::companyForDocument($pdo, $document);
        $column = $followingPage ? 'document_following_letterhead_path' : 'document_letterhead_path';
        $path = trim((string)($company[$column] ?? ''));
        if ($path === '' && !$followingPage && $includeOfferFallback) $path = trim((string)($company['letterhead_path'] ?? ''));
        if ($path === '') return null;
        $absolute = str_starts_with($path, '/') ? $path : dirname(__DIR__, 2).'/'.ltrim($path, '/');
        return is_file($absolute) ? $absolute : null;
    }

    public static function assertOfferBlocksAllowed(PDO $pdo, int $offerId, ?array $candidate = null): void
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT o.offer_company_id,oc.service_scope FROM offers o LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id WHERE o.id=:id LIMIT 1');
        $stmt->execute([':id'=>$offerId]);
        $offer = $stmt->fetch();
        if (!$offer) throw new RuntimeException('Angebot nicht gefunden.');
        $rows = [];
        if ($candidate) $rows[] = $candidate;
        $blocks = $pdo->prepare('SELECT block_code,group_code,structure_area AS structure_area_key,data_json FROM offer_block_instances WHERE offer_id=:id AND COALESCE(is_enabled,1)=1');
        $blocks->execute([':id'=>$offerId]);
        $rows = array_merge($rows, $blocks->fetchAll() ?: []);
        $scope = (string)($offer['service_scope'] ?? 'all');
        self::assertServiceScopeAllowsRows($scope, $rows, $pdo);
    }

    public static function assertCompanyChangeAllowed(PDO $pdo, int $offerId, array $company): void
    {
        if ($offerId <= 0) return;
        $blocks = $pdo->prepare('SELECT block_code,group_code,structure_area AS structure_area_key,data_json FROM offer_block_instances WHERE offer_id=:id AND COALESCE(is_enabled,1)=1');
        $blocks->execute([':id'=>$offerId]);
        self::assertServiceScopeAllowsRows((string)($company['service_scope'] ?? 'all'), $blocks->fetchAll() ?: [], $pdo);
    }

    /** $overridePdo: Verbindung zum Lesen des globalen Schalters IntermodalCompanyLockOverride (nur bei Bedarf gelesen). */
    public static function assertServiceScopeAllowsRows(string $scope, array $rows, ?PDO $overridePdo = null): void
    {
        $hasIntermodal = false;
        $hasOtherService = false;
        foreach ($rows as $row) {
            if (!is_array($row)) continue;

            // Nur technische Baustein-Kennungen auswerten. data_json enthält bei
            // allen Editoren ein leeres Intermodal-Datenobjekt und ist daher kein
            // verlässlicher Hinweis auf eine tatsächlich gewählte Leistung.
            $identity = strtolower(implode(' ', [
                (string)($row['code'] ?? ''),
                (string)($row['block_code'] ?? ''),
                (string)($row['group_code'] ?? ''),
                (string)($row['structure_area_key'] ?? ''),
            ]));
            if (str_contains($identity, 'intermodal')) {
                $hasIntermodal = true;
                continue;
            }
            if (preg_match('/freight|fracht|ftl|ltl|warehouse|lager|sea|seefracht|air|luftfracht|daily[._ -]?price|tagespreis|destination|stueckgut|stückgut/', $identity)) {
                $hasOtherService = true;
            }
        }
        if ($scope === 'intermodal' && $hasOtherService) {
            throw new OfferCompanyRuleViolation('Intermodal-Angebote dürfen nicht mit Komplettladung, Teilladung, Stückgut, Lager-, See- oder anderen Transportleistungen kombiniert werden.');
        }
        if ($scope !== 'intermodal' && $hasIntermodal) {
            if ($overridePdo !== null && IntermodalCompanyLockOverride::lifted($overridePdo)) return;
            throw new OfferCompanyRuleViolation('Intermodal-Leistungen dürfen ausschließlich über eine dafür konfigurierte Intermodal-Firma angeboten werden.');
        }
    }

    public static function violationCode(OfferCompanyRuleViolation $exception): string
    {
        return str_starts_with($exception->getMessage(), 'Intermodal-Angebote dürfen nicht')
            ? 'standard_on_intermodal'
            : 'intermodal_on_standard';
    }

    public static function saveSettings(PDO $pdo, array $post, array $files): void
    {
        self::ensureSchema($pdo);
        $ids = array_map('intval', (array)($post['company_id'] ?? []));
        foreach ($ids as $index => $id) {
            if ($id <= 0) continue;
            $name = trim((string)($post['company_name'][$index] ?? ''));
            $prefix = self::cleanPrefix((string)($post['company_prefix'][$index] ?? ''));
            if ($name === '' || $prefix === '') continue;
            $scope = (string)($post['company_scope'][$index] ?? 'all');
            $scope = $scope === 'intermodal' ? 'intermodal' : 'all';
            $stmt = $pdo->prepare('UPDATE offer_companies SET name=:name,number_prefix=:prefix,service_scope=:scope,sender_name=:sender_name,sender_address=:sender_address,is_active=:active,sort_order=:sort,updated_at=NOW() WHERE id=:id');
            $stmt->execute([':name'=>$name,':prefix'=>$prefix,':scope'=>$scope,':sender_name'=>trim((string)($post['company_sender_name'][$index]??''))?:null,':sender_address'=>trim((string)($post['company_sender_address'][$index]??''))?:null,':active'=>isset($post['company_active'][$id])?1:0,':sort'=>(int)($post['company_sort'][$index]??100),':id'=>$id]);
            $pdo->prepare('UPDATE offer_companies SET document_place=:place WHERE id=:id')->execute([':place'=>trim((string)($post['company_document_place'][$index]??''))?:null,':id'=>$id]);
            self::storeLetterhead($pdo, $id, $files['company_letterhead']['name'][$index] ?? '', $files['company_letterhead']['tmp_name'][$index] ?? '', (int)($files['company_letterhead']['error'][$index] ?? UPLOAD_ERR_NO_FILE), 'letterhead_path', 'offer');
            self::storeLetterhead($pdo, $id, $files['company_document_letterhead']['name'][$index] ?? '', $files['company_document_letterhead']['tmp_name'][$index] ?? '', (int)($files['company_document_letterhead']['error'][$index] ?? UPLOAD_ERR_NO_FILE), 'document_letterhead_path', 'letter');
            self::storeLetterhead($pdo, $id, $files['company_document_following_letterhead']['name'][$index] ?? '', $files['company_document_following_letterhead']['tmp_name'][$index] ?? '', (int)($files['company_document_following_letterhead']['error'][$index] ?? UPLOAD_ERR_NO_FILE), 'document_following_letterhead_path', 'letter-following');
        }
        $newName = trim((string)($post['new_company_name'] ?? ''));
        $newPrefix = self::cleanPrefix((string)($post['new_company_prefix'] ?? ''));
        if ($newName !== '' && $newPrefix !== '') {
            $scope = ($post['new_company_scope'] ?? 'all') === 'intermodal' ? 'intermodal' : 'all';
            $stmt = $pdo->prepare('INSERT INTO offer_companies (name,number_prefix,service_scope,sender_name,sender_address,is_default,is_active,sort_order,created_at,updated_at) VALUES (:name,:prefix,:scope,:sender_name,:sender_address,0,1,:sort,NOW(),NOW())');
            $stmt->execute([':name'=>$newName,':prefix'=>$newPrefix,':scope'=>$scope,':sender_name'=>trim((string)($post['new_company_sender_name']??''))?:null,':sender_address'=>trim((string)($post['new_company_sender_address']??''))?:null,':sort'=>(int)($post['new_company_sort']??100)]);
            $newCompanyId=(int)$pdo->lastInsertIdForTable('offer_companies');
            self::storeLetterhead($pdo, $newCompanyId, $files['new_company_letterhead']['name'] ?? '', $files['new_company_letterhead']['tmp_name'] ?? '', (int)($files['new_company_letterhead']['error'] ?? UPLOAD_ERR_NO_FILE), 'letterhead_path', 'offer');
            self::storeLetterhead($pdo, $newCompanyId, $files['new_company_document_letterhead']['name'] ?? '', $files['new_company_document_letterhead']['tmp_name'] ?? '', (int)($files['new_company_document_letterhead']['error'] ?? UPLOAD_ERR_NO_FILE), 'document_letterhead_path', 'letter');
            self::storeLetterhead($pdo, $newCompanyId, $files['new_company_document_following_letterhead']['name'] ?? '', $files['new_company_document_following_letterhead']['tmp_name'] ?? '', (int)($files['new_company_document_following_letterhead']['error'] ?? UPLOAD_ERR_NO_FILE), 'document_following_letterhead_path', 'letter-following');
            $pdo->prepare('UPDATE offer_companies SET document_place=:place WHERE id=:id')->execute([':place'=>trim((string)($post['new_company_document_place']??''))?:null,':id'=>$newCompanyId]);
        }
        $default = (int)($post['default_company_id'] ?? 0);
        if ($default > 0) {
            $pdo->exec('UPDATE offer_companies SET is_default=0');
            $pdo->prepare('UPDATE offer_companies SET is_default=1,is_active=1 WHERE id=:id')->execute([':id'=>$default]);
        }
    }

    public static function saveSignatureSettings(PDO $pdo, array $post): void
    {
        if((new \App\Tenancy\TenantCompanyContacts($pdo))->ready())throw new \DomainException('Firmensignaturen ausschließlich über die Mandantenpflege speichern.');
        self::ensureSchema($pdo);
        $rows = is_array($post['company_signature'] ?? null) ? $post['company_signature'] : [];
        $stmt = $pdo->prepare('UPDATE offer_companies SET signature_website_url=:website_url,signature_logo_url=:logo_url,signature_address=:address,signature_extra=:extra,signature_phone=:phone,signature_uid=:uid,signature_company_register=:company_register,signature_court=:court,signature_legal_notes=:legal_notes,signature_certifications=:certifications,updated_at=NOW() WHERE id=:id');
        foreach ($rows as $companyId => $row) {
            $companyId = (int)$companyId;
            if ($companyId <= 0 || !is_array($row)) { continue; }
            $stmt->execute([
                ':website_url'=>trim((string)($row['website_url'] ?? '')) ?: null,
                ':logo_url'=>trim((string)($row['logo_url'] ?? '')) ?: null,
                ':address'=>trim((string)($row['address'] ?? '')) ?: null,
                ':extra'=>trim((string)($row['extra'] ?? '')) ?: null,
                ':phone'=>trim((string)($row['phone'] ?? '')) ?: null,
                ':uid'=>trim((string)($row['uid'] ?? '')) ?: null,
                ':company_register'=>trim((string)($row['company_register'] ?? '')) ?: null,
                ':court'=>trim((string)($row['court'] ?? '')) ?: null,
                ':legal_notes'=>trim((string)($row['legal_notes'] ?? '')) ?: null,
                ':certifications'=>trim((string)($row['certifications'] ?? '')) ?: null,
                ':id'=>$companyId,
            ]);
        }
    }

    private static function cleanPrefix(string $prefix): string
    {
        return substr((string)preg_replace('/[^A-Za-z0-9_-]+/', '', strtoupper(trim($prefix))), 0, 20);
    }

    private static function storeLetterhead(PDO $pdo, int $id, string $name, string $tmp, int $error, string $column, string $purpose): void
    {
        if ($id <= 0 || $error === UPLOAD_ERR_NO_FILE) return;
        if ($error !== UPLOAD_ERR_OK || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf' || !is_uploaded_file($tmp)) throw new RuntimeException('Briefpapier muss als gültige PDF-Datei hochgeladen werden.');
        $dir = dirname(__DIR__, 2).'/storage/offer-company-letterheads';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Briefpapier-Verzeichnis konnte nicht angelegt werden.');
        if (!in_array($column, ['letterhead_path','document_letterhead_path','document_following_letterhead_path'], true)) throw new RuntimeException('Ungültiges Briefpapier-Ziel.');
        $relative = 'storage/offer-company-letterheads/company-'.$id.'-'.$purpose.'-'.date('YmdHis').'.pdf';
        if (!move_uploaded_file($tmp, dirname(__DIR__, 2).'/'.$relative)) throw new RuntimeException('Briefpapier konnte nicht gespeichert werden.');
        $pdo->prepare('UPDATE offer_companies SET '.$column.'=:path,updated_at=NOW() WHERE id=:id')->execute([':path'=>$relative,':id'=>$id]);
    }
}
