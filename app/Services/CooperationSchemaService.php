<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CooperationSchemaService
{
    public static function ensure(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS cooperation_agreements (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            agreement_number VARCHAR(60) NOT NULL UNIQUE,
            offer_id INT UNSIGNED NOT NULL,
            original_offer_number VARCHAR(60) NOT NULL,
            intro_text LONGTEXT NULL,
            customer_contact_id INT UNSIGNED NULL,
            customer_signatory_name VARCHAR(255) NOT NULL,
            wenzel_contact_id INT UNSIGNED NULL,
            wenzel_signatory_name VARCHAR(255) NOT NULL,
            created_by INT UNSIGNED NULL,
            updated_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_cooperation_offer (offer_id),
            INDEX idx_cooperation_created (created_at),
            CONSTRAINT fk_cooperation_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        try {
            $idx = $pdo->query("SHOW INDEX FROM cooperation_agreements WHERE Key_name='uq_cooperation_offer'");
            if (!$idx || !$idx->fetch()) {
                $pdo->exec('ALTER TABLE cooperation_agreements ADD UNIQUE KEY uq_cooperation_offer (offer_id)');
            }
        } catch (Throwable $e) {
            error_log('Cooperation agreement unique offer index ensure failed: '.$e->getMessage());
        }
        if (DatabaseSchema::tableExists($pdo, 'offer_settings')) {
            \App\Services\OfferSettingStore::ensure($pdo, 'cooperation_number_format', 'KV{yy}-{number:5}', 'text', 'Format Kooperationsvereinbarung', 'Eigener Nummernkreis für Kooperationsvereinbarungen. Variablen: {yy}, {yyyy}, {number}, {number:5}.');
            \App\Services\OfferSettingStore::ensure($pdo, 'cooperation_number_next', '1', 'number', 'Nächste Kooperationsvereinbarung', 'Nächste laufende Nummer für Kooperationsvereinbarungen.');
            \App\Services\OfferSettingStore::ensure($pdo, 'cooperation_intro_template', \App\Services\CooperationTemplateService::defaultTemplate(), 'textarea', 'Einleitung Kooperationsvereinbarung', 'Standard-Einleitung für aus Angeboten erzeugte Kooperationsvereinbarungen.');
        }
        \App\Services\CooperationTemplateService::ensureBlock($pdo);
    }
}
