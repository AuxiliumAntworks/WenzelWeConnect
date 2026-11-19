<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\DatabaseSchema;
use App\Tenancy\LegacyOfferTenantGate;
use App\Tenancy\TenantCustomerRelation;
use App\Tenancy\TenantOfferAccess;
use App\Tenancy\TenantOfferArchiveWriter;
use App\Tenancy\TenantOfferContentSnapshot;
use App\Tenancy\TenantOfferPdfOutput;
use Closure;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Nutzerauftrag 11.11.2026: Preiserhöhung nur auf Knopfdruck nach bestätigter Vorschau, nur in nicht gesperrten Angeboten,
 * jede Erhöhung einzeln rückgängig (nur rückwärts, nur solange die betroffenen Teile danach nicht bearbeitet wurden).
 * Recht: wer das Angebot bearbeiten darf (Mandantenaktion „edit“ bzw. bisher offers.edit).
 *
 * Nutzerauftrag 13.11.2026: Vor jeder Erhöhung wird der aktuelle Angebotsstand als unveränderbares PDF unter „Dokumente“
 * abgelegt (offer_documents, Anlass „price_increase“), für alle Mandanten. Gelingt das nicht, wird die Erhöhung nicht
 * übernommen. Vor „Rückgängig“ wird kein zusätzlicher Stand archiviert.
 *
 * Nutzerauftrag 16.11.2026: Vorher wird das Ausgangsangebot wie mit „Duplizieren“ kopiert (neue Angebotsnummer, Titel „ · Kopie“,
 * Angebotsdatum heute, ohne Zahlungsbedingungs-Übersteuerung). Die Erhöhung wird in der Kopie gespeichert, das Ausgangsangebot
 * bleibt unverändert und darf auch gesperrt sein (Recht „Duplizieren“). Die Kopie übernimmt „Gültig von/bis“ des Ausgangsangebots,
 * danach gilt wie bisher +1 Jahr per Häkchen. Der Ist-Stand-PDF des Ausgangsangebots wird unter „Dokumente“ der Kopie abgelegt.
 * „Rückgängig“ setzt nur die Preise der Kopie zurück; die Kopie bleibt bestehen. Alle Mandanten.
 */
final class OfferPriceIncreaseService
{
    public const ARCHIVE_EVENT = 'price_increase';

    private readonly string $root;

    /**
     * @param Closure(int $offerId, int $actor): array{binary:string,content_hash:string}|null $archivePdf
     *        erzeugt das PDF des aktuellen Stands; content_hash = sha256(JSON des TenantOfferContentSnapshot)
     */
    /**
     * @param Closure(int $sourceId, int $actor): int|null $duplicate ersetzt im bisherigen Weg nur das Kopieren selbst
     *        (OfferCloneService::create, nur für Tests); Prüfungen und Transaktion bleiben unverändert
     */
    public function __construct(private readonly PDO $pdo, private readonly ?Closure $archivePdf = null, ?string $root = null, private readonly ?Closure $duplicate = null)
    {
        $this->root = $root ?? dirname(__DIR__, 2);
    }

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::cachedTableExists($pdo, 'offer_price_increase_runs')
            && DatabaseSchema::cachedTableExists($pdo, 'offer_price_increase_items');
    }

    /**
     * Angebot zur Anzeige und ob es derzeit bearbeitbar ist (nur für „Rückgängig“ früherer Erhöhungen relevant).
     * Nutzerentscheidung 16.11.2026: Die Erhöhung entsteht in einer Kopie, daher genügt am Ausgangsangebot das Recht „Duplizieren“.
     */
    public function offerForPage(int $offerId): array
    {
        $offer = LegacyOfferTenantGate::active() ? LegacyOfferTenantGate::offer($offerId, 'duplicate') : $this->legacyOffer($offerId, false);
        if (!$offer) {
            throw new DomainException('Angebot nicht verfügbar.');
        }
        return ['offer' => $offer, 'locked' => self::isLocked($offer)];
    }

    public static function isLocked(array $offer): bool
    {
        return OfferEditLockService::isLocked($offer) || in_array((string)($offer['approval_status'] ?? ''), ['requested', 'approved'], true);
    }

    /** Vorschau für die Bestätigung: Plan und Prüfwert über Ausgangsstand und neue Werte. */
    public function preview(int $offerId, array $percents, bool $extendValidity = false): array
    {
        $state = OfferPriceIncreasePlan::load($this->pdo, $offerId);
        $plan = OfferPriceIncreasePlan::build($state, $percents, $extendValidity);
        $plan['state_fingerprint'] = OfferPriceIncreasePlan::fingerprint($state);
        $plan['token'] = hash('sha256', json_encode([$plan['state_fingerprint'], $percents, $extendValidity,
            array_map(static fn(array $t): array => $t['type'] === 'freight' ? $t['lines'] : $t['after'], $plan['targets'])], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $plan;
    }

    /**
     * Bestätigte Erhöhung übernehmen. Nutzerauftrag 18.11.2026: In der Maske wird festgelegt, ob vorher eine Kopie angelegt wird
     * ($copy, Standard nein). Ohne Kopie direkt im Angebot (nur nicht gesperrt), mit Kopie wie seit 16.11.2026.
     * @return array{run_id:int, offer_id:int, offer_number:string} Lauf und Angebot (bei Kopie: die Kopie)
     */
    public function apply(int $offerId, array $percents, string $token, int $actor, bool $extendValidity = false, bool $copy = false): array
    {
        if (!$percents) {
            throw new InvalidArgumentException('Bitte mindestens einen Prozentsatz angeben.');
        }
        // Vor der Transaktion: Katalog- und Matrixschemaprüfungen können DDL ausführen.
        OfferFreightMatrixSchemaService::ensure($this->pdo);
        $plan = $this->preview($offerId, $percents, $extendValidity);
        if (!hash_equals($plan['token'], $token)) {
            throw new DomainException('Das Angebot oder der Leistungskatalog wurde seit der Vorschau geändert. Bitte die Vorschau neu berechnen.');
        }
        if (!$plan['targets']) {
            throw new DomainException('Es gibt keine Preise, die erhöht werden können.');
        }
        return $copy ? $this->applyInCopy($offerId, $percents, $plan, $actor, $extendValidity)
            : $this->applyDirect($offerId, $percents, $plan, $actor, $extendValidity);
    }

    /**
     * Erhöhung direkt im Angebot (Weg wie vor dem 16.11.2026, Nutzerentscheidung 18.11.2026 bei nicht gesetztem Häkchen „Kopie“).
     * Bearbeitbarkeit und Bearbeitungsrecht werden in der Transaktion geprüft; gesperrte Angebote nur mit Kopie.
     * @return array{run_id:int, offer_id:int, offer_number:string}
     */
    private function applyDirect(int $offerId, array $percents, array $plan, int $actor, bool $extendValidity): array
    {
        // PDF außerhalb der Schreibtransaktion erzeugen (wie bei den übrigen Archivanlässen), Bindung an den Stand unten.
        $archive = $this->archivePdf($offerId, $actor);
        $writer = new TenantOfferArchiveWriter($this->pdo, $this->root);
        $this->pdo->beginTransaction();
        try {
            $offer = $this->editableOffer($offerId);
            $state = OfferPriceIncreasePlan::load($this->pdo, $offerId, true);
            if (!hash_equals($plan['state_fingerprint'], OfferPriceIncreasePlan::fingerprint($state))) {
                throw new DomainException('Das Angebot wurde soeben geändert. Bitte die Vorschau neu berechnen.');
            }
            $documentId = $this->archiveBeforeIncrease($writer, $offerId, (int)($offer['tenant_id'] ?? 0), $actor, $archive);
            $this->pdo->prepare('INSERT INTO offer_price_increase_runs (offer_id, tenant_id, percents_json, summary_json, status, created_by, created_at)
                VALUES (?, ?, ?, ?, "applied", ?, NOW())')->execute([$offerId, (int)($offer['tenant_id'] ?? 0) ?: null,
                json_encode($percents, JSON_THROW_ON_ERROR), json_encode($plan['counts'] + ['validity' => $extendValidity && $plan['validity'] !== [], 'archive_document_id' => $documentId], JSON_THROW_ON_ERROR), $actor ?: null]);
            $runId = (int)(method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable('offer_price_increase_runs') : $this->pdo->lastInsertId());
            if ($runId <= 0) {
                throw new \RuntimeException('Die Preiserhöhung konnte nicht protokolliert werden.');
            }
            $item = $this->pdo->prepare('INSERT INTO offer_price_increase_items (run_id, target_type, block_instance_id, tariff_set_id, before_json, after_sha256, changes_json) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($plan['targets'] as $target) {
                if ($target['type'] === 'block') {
                    $this->writeBlock($offerId, $target['block_id'], $target['after']['content'], $target['after']['data_json'], $actor);
                    $after = self::blockHash($target['after']['content'], $target['after']['data_json']);
                    $before = $target['before'];
                } elseif ($target['type'] === 'offer') {
                    // Ohne Schemaänderung: Protokollzeile „block“ ohne Baustein-ID mit Kennzeichen target=offer.
                    $this->writeValidity($offerId, $target['after'], $actor);
                    $after = $this->offerHash($offerId);
                    $before = $target['before'] + ['target' => 'offer'];
                } else {
                    $update = $this->pdo->prepare('UPDATE offer_freight_tariff_lines SET net_price=?, net_total=?, updated_by=?, updated_at=NOW() WHERE id=? AND offer_id=?');
                    foreach ($target['lines'] as $line) {
                        $update->execute([$line['net_price'], $line['net_total'], $actor ?: null, $line['id'], $offerId]);
                    }
                    $after = $this->freightHash($offerId, array_column($target['before'], 0));
                    $before = ['lines' => $target['before']];
                }
                $item->execute([$runId, $target['type'] === 'freight' ? 'freight' : 'block', $target['block_id'] ?: null, $target['tariff_set_id'] ?? null,
                    json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $after, json_encode($percents, JSON_THROW_ON_ERROR)]);
            }
            $this->pdo->commit();
            $writer->committed();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // Nicht übernommene Erhöhung: neu angelegte, nicht referenzierte Archivdatei wieder entfernen.
            $writer->rollback();
            throw $error;
        }
        $this->syncFreight($offerId, $plan['targets'], $actor);
        Audit::log('offer.price_increase.applied', $actor ?: null, 'offer', (string)$offerId, ['run_id' => $runId, 'percents' => $percents, 'counts' => $plan['counts'], 'archive_document_id' => $documentId]);
        return ['run_id' => $runId, 'offer_id' => $offerId, 'offer_number' => $this->offerNumber($offerId)];
    }

    /**
     * Kopie des Ausgangsangebots anlegen und die bestätigte Erhöhung dort übernehmen (Nutzerauftrag 16.11.2026).
     * @return array{run_id:int, offer_id:int, offer_number:string} Lauf und Kopie
     */
    private function applyInCopy(int $offerId, array $percents, array $plan, int $actor, bool $extendValidity): array
    {
        $this->offerForPage($offerId);
        $source = OfferPriceIncreasePlan::load($this->pdo, $offerId)['offer'];
        // PDF außerhalb der Schreibtransaktion erzeugen (wie bei den übrigen Archivanlässen). Die Kopie wird nur angelegt,
        // wenn das Ausgangsangebot noch genau diesem Stand entspricht; die Kopie hat damit den archivierten Ist-Stand.
        $archive = $this->archivePdf($offerId, $actor);
        $copyId = $this->duplicateOffer($offerId, $actor, $archive, $plan['state_fingerprint']);
        $writer = new TenantOfferArchiveWriter($this->pdo, $this->root);
        $this->pdo->beginTransaction();
        try {
            $copy = $this->editableOffer($copyId);
            // Nutzerentscheidung 16.11.2026: Gültigkeit der Kopie = Werte des Ausgangsangebots (danach ggf. +1 Jahr).
            $this->writeValidity($copyId, ['valid_from' => $source['valid_from'] ?? null, 'valid_until' => $source['valid_until'] ?? null], $actor);
            $copyPlan = OfferPriceIncreasePlan::build(OfferPriceIncreasePlan::load($this->pdo, $copyId, true), $percents, $extendValidity);
            if (!hash_equals(self::planSignature($plan), self::planSignature($copyPlan)) || !$copyPlan['targets']) {
                throw new DomainException('Die Kopie entspricht nicht der Vorschau.');
            }
            $tenant = (int)($copy['tenant_id'] ?? 0);
            $documentId = $this->archiveInCopy($writer, $copyId, $tenant, $actor, $archive);
            $this->pdo->prepare('INSERT INTO offer_price_increase_runs (offer_id, tenant_id, percents_json, summary_json, status, created_by, created_at)
                VALUES (?, ?, ?, ?, "applied", ?, NOW())')->execute([$copyId, $tenant ?: null,
                json_encode($percents, JSON_THROW_ON_ERROR), json_encode($copyPlan['counts'] + ['validity' => $extendValidity && $copyPlan['validity'] !== [],
                    'archive_document_id' => $documentId, 'source_offer_id' => $offerId], JSON_THROW_ON_ERROR), $actor ?: null]);
            $runId = (int)(method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable('offer_price_increase_runs') : $this->pdo->lastInsertId());
            if ($runId <= 0) {
                throw new \RuntimeException('Die Preiserhöhung konnte nicht protokolliert werden.');
            }
            $item = $this->pdo->prepare('INSERT INTO offer_price_increase_items (run_id, target_type, block_instance_id, tariff_set_id, before_json, after_sha256, changes_json) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($copyPlan['targets'] as $target) {
                if ($target['type'] === 'block') {
                    $this->writeBlock($copyId, $target['block_id'], $target['after']['content'], $target['after']['data_json'], $actor);
                    $after = self::blockHash($target['after']['content'], $target['after']['data_json']);
                    $before = $target['before'];
                } elseif ($target['type'] === 'offer') {
                    // Ohne Schemaänderung: Protokollzeile „block“ ohne Baustein-ID mit Kennzeichen target=offer.
                    $this->writeValidity($copyId, $target['after'], $actor);
                    $after = $this->offerHash($copyId);
                    $before = $target['before'] + ['target' => 'offer'];
                } else {
                    $update = $this->pdo->prepare('UPDATE offer_freight_tariff_lines SET net_price=?, net_total=?, updated_by=?, updated_at=NOW() WHERE id=? AND offer_id=?');
                    foreach ($target['lines'] as $line) {
                        $update->execute([$line['net_price'], $line['net_total'], $actor ?: null, $line['id'], $copyId]);
                    }
                    $after = $this->freightHash($copyId, array_column($target['before'], 0));
                    $before = ['lines' => $target['before']];
                }
                $item->execute([$runId, $target['type'] === 'freight' ? 'freight' : 'block', $target['block_id'] ?: null, $target['tariff_set_id'] ?? null,
                    json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $after, json_encode($percents, JSON_THROW_ON_ERROR)]);
            }
            $this->pdo->commit();
            $writer->committed();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // Nicht übernommene Erhöhung: neu angelegte, nicht referenzierte Archivdatei wieder entfernen.
            $writer->rollback();
            error_log('Price increase on copy '.$copyId.' of offer '.$offerId.' failed: '.get_class($error).': '.$error->getMessage());
            // Die Kopie bleibt wie nach „Duplizieren“ bestehen; das ehrlich melden.
            throw new DomainException('Die Kopie '.$this->offerNumber($copyId).' wurde angelegt, die Preiserhöhung aber nicht übernommen'
                .($error instanceof DomainException ? ': '.$error->getMessage() : '.').' Das Ausgangsangebot ist unverändert.');
        }
        $this->syncFreight($copyId, $copyPlan['targets'], $actor);
        Audit::log('offer.price_increase.applied', $actor ?: null, 'offer', (string)$copyId, ['run_id' => $runId, 'source_offer_id' => $offerId,
            'percents' => $percents, 'counts' => $copyPlan['counts'], 'archive_document_id' => $documentId]);
        return ['run_id' => $runId, 'offer_id' => $copyId, 'offer_number' => $this->offerNumber($copyId)];
    }

    /** Vergleichswert der Vorschau ohne IDs: angezeigte Positionen mit bisherigen und neuen Werten, Gültigkeit, Anzahl. */
    private static function planSignature(array $plan): string
    {
        return hash('sha256', json_encode([$plan['changes'], $plan['validity'], $plan['counts']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Kopie wie „Duplizieren“. Mandantenpfad: TenantOfferClone mit dem archivierten Stand als erwarteter Version.
     * Bisheriger Weg: Ausgangsangebot sperren, Stand gegen PDF und Vorschau prüfen, OfferCloneService in derselben Transaktion.
     */
    private function duplicateOffer(int $sourceId, int $actor, array $archive, string $stateFingerprint): int
    {
        if (LegacyOfferTenantGate::active()) {
            $context = TenantCustomerRelation::context($this->pdo);
            if (!is_array($context)) {
                throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
            }
            try {
                $id = (new \App\Tenancy\TenantOfferClone($this->pdo))->create((int)$context['actor'], (int)$context['tenant'], $sourceId, 'duplicate',
                    $archive['content_hash'], bin2hex(random_bytes(16)));
            } catch (\App\Tenancy\PermissionConflict) {
                throw new DomainException('Das Angebot wurde während der PDF-Erstellung geändert. Bitte erneut übernehmen.');
            }
        } else {
            $id = $this->duplicateLegacy($sourceId, $actor, $archive, $stateFingerprint);
        }
        if ($id <= 0) {
            throw new \RuntimeException('Die Kopie wurde ohne ID angelegt.');
        }
        return $id;
    }

    private function duplicateLegacy(int $sourceId, int $actor, array $archive, string $stateFingerprint): int
    {
        $this->pdo->beginTransaction();
        try {
            $source = $this->legacyOffer($sourceId, true);
            if (!$source) {
                throw new DomainException('Angebot nicht verfügbar.');
            }
            $current = self::contentHash((new TenantOfferContentSnapshot($this->pdo))->capture((int)($source['tenant_id'] ?? 0), $sourceId), $archive['ignore_block_timestamps']);
            if (!hash_equals($archive['content_hash'], $current)
                || !hash_equals($stateFingerprint, OfferPriceIncreasePlan::fingerprint(OfferPriceIncreasePlan::load($this->pdo, $sourceId, true)))) {
                throw new DomainException('Das Angebot wurde während der PDF-Erstellung geändert. Bitte erneut übernehmen.');
            }
            $id = $this->duplicate !== null ? (int)($this->duplicate)($sourceId, $actor) : OfferCloneService::create($this->pdo, $sourceId, $actor ?: null, 'duplicate');
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        // Benachrichtigung wie nach „Duplizieren“; sie unterbleibt innerhalb einer offenen Transaktion, daher nach dem Commit.
        if ($this->duplicate === null) {
            CustomerActivityNotificationService::notify($this->pdo, 'customer_offer_created', $id, $actor ?: null);
        }
        return $id;
    }

    private function offerNumber(int $offerId): string
    {
        $stmt = $this->pdo->prepare('SELECT offer_number FROM offers WHERE id=?');
        $stmt->execute([$offerId]);
        return trim((string)($stmt->fetchColumn() ?: '')) ?: '#'.$offerId;
    }

    /**
     * PDF des aktuellen Stands vor der Schreibtransaktion. Jeder Fehler blockiert die Erhöhung (Nutzerentscheidung 13.11.2026).
     * @return array{binary:string,content_hash:string}
     */
    private function archivePdf(int $offerId, int $actor): array
    {
        try {
            if ($actor <= 0) {
                throw new DomainException('Kein angemeldeter Benutzer.');
            }
            $result = $this->archivePdf !== null ? ($this->archivePdf)($offerId, $actor) : $this->renderCurrentPdf($offerId, $actor);
            if (!is_string($result['binary'] ?? null) || !str_starts_with($result['binary'], '%PDF-')
                || !preg_match('/\A[a-f0-9]{64}\z/D', (string)($result['content_hash'] ?? ''))) {
                throw new \RuntimeException('Ungültiger PDF-Stand.');
            }
            return ['binary' => $result['binary'], 'content_hash' => (string)$result['content_hash'],
                'ignore_block_timestamps' => ($result['ignore_block_timestamps'] ?? false) === true];
        } catch (Throwable $error) {
            error_log('Price increase archive PDF failed for offer '.$offerId.': '.get_class($error).': '.$error->getMessage());
            throw new DomainException(self::archiveFailure($error));
        }
    }

    /**
     * Prüfwert des Angebotsinhalts. Bisheriger Weg (Korrektur 13.11.2026): Die bestehende PDF-Erzeugung sichert bei jedem
     * Aufruf den Kontaktbaustein ab (OfferContactBlockService::ensureChildren) und setzt dabei updated_at neu, ohne Inhalt
     * zu ändern. Deshalb dort nur den reinen Zeitstempel der Bausteine ausklammern; Inhalte, Daten und Bearbeiter zählen.
     */
    public static function contentHash(array $snapshot, bool $ignoreBlockTimestamps): string
    {
        if ($ignoreBlockTimestamps && is_array($snapshot['offer_block_instances'] ?? null)) {
            foreach ($snapshot['offer_block_instances'] as $i => $row) {
                unset($snapshot['offer_block_instances'][$i]['updated_at']);
            }
        }
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    private function renderCurrentPdf(int $offerId, int $actor): array
    {
        if (LegacyOfferTenantGate::active()) {
            $context = TenantCustomerRelation::context($this->pdo);
            if (!is_array($context)) {
                throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
            }
            // Gleicher PDF-Weg und gleiche Aktion wie beim Archiv „Versand“ im Mandantenpfad.
            $result = (new TenantOfferPdfOutput($this->pdo, $this->root))->create((int)$context['actor'], (int)$context['tenant'], $offerId, 'pdf.open');
            return ['binary' => $result['binary'], 'content_hash' => $result['content_hash']];
        }
        // Bisheriger Weg: bestehende PDF-Erzeugung; Stand vor und nach dem Rendern muss gleich sein.
        $stmt = $this->pdo->prepare('SELECT tenant_id FROM offers WHERE id=?');
        $stmt->execute([$offerId]);
        $tenant = (int)$stmt->fetchColumn();
        // Dieselbe Kontakt-Absicherung, die die PDF-Erzeugung gleich selbst ausführt, vorab: danach ist sie inhaltlich ohne Wirkung.
        OfferContactBlockService::ensureChildren($this->pdo, $offerId, $actor);
        $snapshot = new TenantOfferContentSnapshot($this->pdo);
        $before = self::contentHash($snapshot->capture($tenant, $offerId), true);
        [, , $binary] = OfferPdfAttachmentService::create($this->pdo, $actor, $offerId);
        if (!hash_equals($before, self::contentHash($snapshot->capture($tenant, $offerId), true))) {
            throw new DomainException('Das Angebot wurde während der PDF-Erstellung geändert. Bitte erneut übernehmen.');
        }
        return ['binary' => $binary, 'content_hash' => $before, 'ignore_block_timestamps' => true];
    }

    /** Innerhalb der Transaktion: Stand muss dem erzeugten PDF entsprechen, dann unveränderbar ablegen. */
    private function archiveBeforeIncrease(TenantOfferArchiveWriter $writer, int $offerId, int $tenant, int $actor, array $archive): int
    {
        try {
            $current = self::contentHash((new TenantOfferContentSnapshot($this->pdo))->capture($tenant, $offerId), $archive['ignore_block_timestamps']);
            if (!hash_equals($archive['content_hash'], $current)) {
                throw new DomainException('Das Angebot wurde während der PDF-Erstellung geändert. Bitte erneut übernehmen.');
            }
            $documentId = $writer->append($actor, $tenant, $offerId, self::ARCHIVE_EVENT, $archive['binary']);
            if ($documentId <= 0) {
                throw new \RuntimeException('Archivstand ohne Dokument-ID.');
            }
            return $documentId;
        } catch (Throwable $error) {
            error_log('Price increase archive failed for offer '.$offerId.': '.get_class($error).': '.$error->getMessage());
            throw new DomainException(self::archiveFailure($error));
        }
    }

    /**
     * Innerhalb der Transaktion: Ist-Stand-PDF des Ausgangsangebots unveränderbar unter „Dokumente“ der Kopie ablegen
     * (Nutzerentscheidung 16.11.2026). Die Bindung an den Stand prüft bereits das Anlegen der Kopie.
     */
    private function archiveInCopy(TenantOfferArchiveWriter $writer, int $copyId, int $tenant, int $actor, array $archive): int
    {
        try {
            $documentId = $writer->append($actor, $tenant, $copyId, self::ARCHIVE_EVENT, $archive['binary']);
            if ($documentId <= 0) {
                throw new \RuntimeException('Archivstand ohne Dokument-ID.');
            }
            return $documentId;
        } catch (Throwable $error) {
            error_log('Price increase archive failed for copy '.$copyId.': '.get_class($error).': '.$error->getMessage());
            throw new DomainException(self::archiveFailure($error));
        }
    }

    private static function archiveFailure(Throwable $error): string
    {
        return 'Der aktuelle Angebotsstand konnte nicht als PDF unter „Dokumente“ abgelegt werden'
            .($error instanceof DomainException ? ': '.$error->getMessage() : '.').' Die Preiserhöhung wurde nicht übernommen.';
    }

    public function undo(int $offerId, int $runId, int $actor): void
    {
        OfferFreightMatrixSchemaService::ensure($this->pdo);
        $this->pdo->beginTransaction();
        try {
            $this->editableOffer($offerId);
            $runStmt = $this->pdo->prepare('SELECT * FROM offer_price_increase_runs WHERE offer_id=? AND status="applied" ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $runStmt->execute([$offerId]);
            $run = $runStmt->fetch(PDO::FETCH_ASSOC);
            if (!$run || (int)$run['id'] !== $runId) {
                throw new DomainException('Rückgängig ist nur für die letzte noch wirksame Erhöhung möglich.');
            }
            $items = $this->items($runId);
            $changed = $this->changedTargets($offerId, $items, true);
            if ($changed) {
                throw new DomainException('Nicht mehr rückgängig möglich: danach bearbeitet – '.implode(', ', $changed).'.');
            }
            $targets = [];
            foreach ($items as $item) {
                $before = json_decode((string)$item['before_json'], true, 512, JSON_THROW_ON_ERROR);
                if (self::isOfferItem($item)) {
                    $this->writeValidity($offerId, $before, $actor);
                } elseif ($item['target_type'] === 'block') {
                    $this->writeBlock($offerId, (int)$item['block_instance_id'], (string)$before['content'], (string)$before['data_json'], $actor);
                    $data = json_decode((string)$before['data_json'], true);
                    if (is_array($data) && (int)($data['freight_tariff_set_id'] ?? 0) > 0 && OfferBlockEditorRegistry::isFreightMatrix(['block_code' => $this->blockCode((int)$item['block_instance_id'])])) {
                        $targets[] = ['type' => 'freight', 'block_id' => (int)$item['block_instance_id'], 'tariff_set_id' => (int)$data['freight_tariff_set_id']];
                    }
                } else {
                    $update = $this->pdo->prepare('UPDATE offer_freight_tariff_lines SET net_price=?, net_total=?, updated_by=?, updated_at=NOW() WHERE id=? AND offer_id=?');
                    foreach ($before['lines'] as [$id, $price, $total]) {
                        $update->execute([$price, $total, $actor ?: null, (int)$id, $offerId]);
                    }
                    $targets[] = ['type' => 'freight', 'block_id' => (int)$item['block_instance_id'], 'tariff_set_id' => (int)$item['tariff_set_id']];
                }
            }
            $this->pdo->prepare('UPDATE offer_price_increase_runs SET status="undone", undone_by=?, undone_at=NOW() WHERE id=?')->execute([$actor ?: null, $runId]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        $this->syncFreight($offerId, $targets, $actor);
        Audit::log('offer.price_increase.undone', $actor ?: null, 'offer', (string)$offerId, ['run_id' => $runId]);
    }

    /** Verlauf mit Angabe, ob die letzte wirksame Erhöhung rückgängig gemacht werden kann. */
    public function history(int $offerId): array
    {
        $stmt = $this->pdo->prepare('SELECT r.*, u.name AS created_by_name, uu.name AS undone_by_name FROM offer_price_increase_runs r
            LEFT JOIN users u ON u.id=r.created_by LEFT JOIN users uu ON uu.id=r.undone_by WHERE r.offer_id=? ORDER BY r.id DESC LIMIT 50');
        $stmt->execute([$offerId]);
        $runs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($runs as $i => $run) {
            $runs[$i]['undo_blocked'] = null;
        }
        foreach ($runs as $i => $run) {
            if ($run['status'] === 'applied') {
                $changed = $this->changedTargets($offerId, $this->items((int)$run['id']), false);
                $runs[$i]['undoable'] = $changed === [];
                $runs[$i]['undo_blocked'] = $changed ? 'Danach bearbeitet: '.implode(', ', $changed) : null;
                break;
            }
        }
        return $runs;
    }

    private function items(int $runId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM offer_price_increase_items WHERE run_id=? ORDER BY id');
        $stmt->execute([$runId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<string> Bezeichnungen der seit der Erhöhung veränderten Teile */
    private function changedTargets(int $offerId, array $items, bool $lock): array
    {
        $changed = [];
        $titles = OfferPriceIncreasePlan::load($this->pdo, $offerId)['titles'];
        $blockStmt = $this->pdo->prepare('SELECT content, data_json FROM offer_block_instances WHERE id=? AND offer_id=?'.($lock ? ' FOR UPDATE' : ''));
        foreach ($items as $item) {
            $blockId = (int)$item['block_instance_id'];
            if (self::isOfferItem($item)) {
                if (!hash_equals((string)$item['after_sha256'], $this->offerHash($offerId))) {
                    $changed[] = 'Angebot (Gültigkeit)';
                }
                continue;
            }
            if ($item['target_type'] === 'block') {
                $blockStmt->execute([$blockId, $offerId]);
                $row = $blockStmt->fetch(PDO::FETCH_ASSOC);
                $current = $row ? self::blockHash((string)$row['content'], (string)$row['data_json']) : '';
            } else {
                $before = json_decode((string)$item['before_json'], true);
                $current = $this->freightHash($offerId, array_column(is_array($before['lines'] ?? null) ? $before['lines'] : [], 0), $lock);
            }
            if (!hash_equals((string)$item['after_sha256'], $current)) {
                $changed[] = $titles[$blockId] ?? ($item['target_type'] === 'freight' ? 'Frachtmatrix' : 'Baustein');
            }
        }
        return array_values(array_unique($changed));
    }

    private static function isOfferItem(array $item): bool
    {
        if ($item['target_type'] !== 'block' || (int)($item['block_instance_id'] ?? 0) > 0) {
            return false;
        }
        $before = json_decode((string)$item['before_json'], true);
        return is_array($before) && ($before['target'] ?? '') === 'offer';
    }

    private function offerHash(int $offerId): string
    {
        $stmt = $this->pdo->prepare('SELECT valid_from, valid_until FROM offers WHERE id=?');
        $stmt->execute([$offerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return hash('sha256', (string)($row['valid_from'] ?? '')."\0".(string)($row['valid_until'] ?? ''));
    }

    private function writeValidity(int $offerId, array $values, int $actor): void
    {
        $this->pdo->prepare('UPDATE offers SET valid_from=?, valid_until=?, updated_by=?, updated_at=NOW() WHERE id=?')
            ->execute([$values['valid_from'] ?? null, $values['valid_until'] ?? null, $actor ?: null, $offerId]);
    }

    private function blockCode(int $blockId): string
    {
        $stmt = $this->pdo->prepare('SELECT block_code FROM offer_block_instances WHERE id=?');
        $stmt->execute([$blockId]);
        return (string)($stmt->fetchColumn() ?: '');
    }

    private static function blockHash(string $content, string $dataJson): string
    {
        return hash('sha256', $content."\0".$dataJson);
    }

    private function freightHash(int $offerId, array $lineIds, bool $lock = false): string
    {
        if (!$lineIds) {
            return hash('sha256', '[]');
        }
        $marks = implode(',', array_fill(0, count($lineIds), '?'));
        $stmt = $this->pdo->prepare('SELECT id, net_price, net_total FROM offer_freight_tariff_lines WHERE offer_id=? AND id IN ('.$marks.') ORDER BY id'.($lock ? ' FOR UPDATE' : ''));
        $stmt->execute(array_merge([$offerId], array_map('intval', $lineIds)));
        $rows = array_map(static fn(array $r): array => [(int)$r['id'], (string)$r['net_price'], (string)$r['net_total']], $stmt->fetchAll(PDO::FETCH_ASSOC));
        return count($rows) === count($lineIds) ? hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)) : 'missing';
    }

    private function writeBlock(int $offerId, int $blockId, string $content, string $dataJson, int $actor): void
    {
        $stmt = $this->pdo->prepare('UPDATE offer_block_instances SET content=?, data_json=?, updated_by=?, updated_at=NOW() WHERE id=? AND offer_id=?');
        $stmt->execute([$content, $dataJson, $actor ?: null, $blockId, $offerId]);
    }

    /** Frachtmatrix-PDF-Stand wie im bestehenden Zonenwerkzeug nach dem Speichern abgleichen. */
    private function syncFreight(int $offerId, array $targets, int $actor): void
    {
        $done = [];
        foreach ($targets as $target) {
            $setId = ($target['type'] ?? '') === 'freight' ? (int)($target['tariff_set_id'] ?? 0) : (int)($target['sync_tariff_set_id'] ?? 0);
            $key = (int)$target['block_id'].':'.$setId;
            if ($setId <= 0 || isset($done[$key])) {
                continue;
            }
            $done[$key] = true;
            try {
                OfferFreightMatrixService::syncSnapshot($this->pdo, $offerId, $setId, (int)$target['block_id'], $actor ?: null);
            } catch (Throwable $error) {
                error_log('Price increase matrix sync failed for offer '.$offerId.': '.get_class($error));
            }
        }
    }

    /** Innerhalb der Transaktion: Angebot sperren und Bearbeitbarkeit aktuell prüfen. */
    private function editableOffer(int $offerId): array
    {
        if (LegacyOfferTenantGate::active()) {
            $context = TenantCustomerRelation::context($this->pdo);
            if (!is_array($context)) {
                throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
            }
            return (new TenantOfferAccess($this->pdo))->editable((int)$context['actor'], (int)$context['tenant'], $offerId, true);
        }
        $offer = $this->legacyOffer($offerId, true);
        if (!$offer || self::isLocked($offer)) {
            throw new DomainException('Angebot ist durch Versand, Status oder Freigabe gesperrt.');
        }
        return $offer;
    }

    private function legacyOffer(int $offerId, bool $lock): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM offers WHERE id=? AND hidden_at IS NULL'.($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$offerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
