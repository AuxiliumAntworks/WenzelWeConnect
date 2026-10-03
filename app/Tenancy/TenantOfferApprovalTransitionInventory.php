<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;

/** Read-only classification of historical approval states before tenant workflow activation. */
final class TenantOfferApprovalTransitionInventory
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    /** @return array<string,mixed> */
    public function inspect(?int $tenantId = null): array
    {
        if ($tenantId !== null && $tenantId <= 0) throw new DomainException('Mandanten-ID muss positiv sein.');
        $this->requireTables(['offers','offer_approvals','offer_documents','tenant_offer_approval_documents']);

        if ($this->pdo->inTransaction()) throw new RuntimeException('Freigabe-Bestandsprüfung benötigt eine eigene Nur-Lese-Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $where = "o.approval_status IN ('approved','requested')";
            $parameters = [];
            if ($tenantId !== null) { $where .= ' AND o.tenant_id=?'; $parameters[] = $tenantId; }
            $query = $this->pdo->prepare(
                'SELECT o.id,o.tenant_id,o.offer_number,o.title,o.status,o.approval_status,o.approval_mode '
                .'FROM offers o WHERE '.$where.' ORDER BY o.tenant_id,o.id'
            );
            $query->execute($parameters);

            $cases = [];
            $counts = [
                'total'=>0,
                'approved'=>0,
                'requested'=>0,
                'already_bound_current'=>0,
                'historical_approved_archive_unbound'=>0,
                'historical_approved_without_archive'=>0,
                'historical_request_unbound'=>0,
                'archive_integrity_review_required'=>0,
                'binding_review_required'=>0,
            ];
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $offer) {
                $case = $this->classify($offer);
                $cases[] = $case;
                $counts['total']++;
                $counts[(string)$offer['approval_status']]++;
                $counts[$case['classification']]++;
            }

            return [
                'report_version'=>2,
                'mode'=>'read_only',
                'tenant_filter'=>$tenantId,
                'counts'=>$counts,
                'requires_compatible_transition'=>$counts['historical_approved_archive_unbound']
                    +$counts['historical_approved_without_archive']
                    +$counts['historical_request_unbound'],
                'requires_manual_review'=>$counts['archive_integrity_review_required']+$counts['binding_review_required'],
                'cases'=>$cases,
            ];
        } finally {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
        }
    }

    /** @param array<string,mixed> $offer @return array<string,mixed> */
    private function classify(array $offer): array
    {
        $offerId = (int)$offer['id'];
        $tenantId = (int)$offer['tenant_id'];
        if ($tenantId <= 0) throw new RuntimeException('Historisches Angebot '.$offerId.' besitzt keinen gültigen Mandanten.');

        $documents = $this->documents($offerId);
        $approved = array_values(array_filter($documents, static fn(array $row): bool => $row['archive_event'] === 'approved'));
        $requested = array_values(array_filter($documents, static fn(array $row): bool => $row['archive_event'] === 'approval_requested'));
        $damaged = array_values(array_filter($documents, static fn(array $row): bool => $row['integrity'] !== 'ok'));
        $binding = $this->binding($tenantId, $offerId);
        $bindingState = 'missing';
        $classification = '';
        $reason = '';

        if ($binding !== null) {
            $snapshot = (new TenantOfferContentSnapshot($this->pdo))->capture($tenantId, $offerId);
            $currentHash = TenantOfferApprovalWorkflow::businessHash($snapshot);
            $expectedEvent = $offer['approval_status'] === 'approved' ? 'approved' : 'approval_requested';
            $document = null;
            foreach ($documents as $candidate) if ((int)$candidate['id'] === (int)$binding['document_id']) { $document = $candidate; break; }
            $bindingState = $document !== null
                && $document['archive_event'] === $expectedEvent
                && $document['integrity'] === 'ok'
                && preg_match('/^[a-f0-9]{64}$/D', (string)$binding['business_hash']) === 1
                && hash_equals((string)$binding['business_hash'], $currentHash)
                ? 'current'
                : 'review_required';
            if ($bindingState === 'current') {
                $classification = 'already_bound_current';
                $reason = 'Freigabedokument, Archivdatei und heutiger fachlicher Inhaltsstand sind gebunden.';
            } else {
                $classification = 'binding_review_required';
                $reason = 'Eine neue Bindung ist vorhanden, aber Dokumentereignis, Datei oder Inhalts-Hash ist nicht belastbar.';
            }
        } elseif ($damaged !== []) {
            $classification = 'archive_integrity_review_required';
            $reason = 'Mindestens ein historisches Freigabe-/Anforderungsarchiv stimmt nicht mit seinem gespeicherten Nachweis überein.';
        } elseif ($offer['approval_status'] === 'requested') {
            $classification = 'historical_request_unbound';
            $reason = 'Die historische Anforderung besitzt keine neue Inhaltsbindung. Bestehende Prüfer und Entscheidungen erhalten; kompatiblen Übergang vorbereiten.';
        } elseif ($approved !== []) {
            $classification = 'historical_approved_archive_unbound';
            $reason = 'Ein intaktes historisches Freigabearchiv ist vorhanden. Es belegt ohne neue Inhaltsbindung nicht die Gleichheit mit dem heutigen Angebotsinhalt. Freigabe erhalten; kompatiblen Übergang vorbereiten.';
        } else {
            $classification = 'historical_approved_without_archive';
            $reason = 'Der historische Status ist freigegeben, aber ein Freigabearchiv und die neue Inhaltsbindung fehlen. Die fehlenden technischen Nachweise heben die bestehende Freigabe nicht auf; kompatiblen Übergang vorbereiten.';
        }

        return [
            'offer_id'=>$offerId,
            'tenant_id'=>$tenantId,
            'offer_number'=>(string)($offer['offer_number'] ?? ''),
            'title'=>(string)($offer['title'] ?? ''),
            'status'=>(string)$offer['status'],
            'approval_status'=>(string)$offer['approval_status'],
            'approval_mode'=>(string)($offer['approval_mode'] ?? 'all'),
            'approval_decisions'=>$this->decisions($offerId),
            'archives'=>[
                'approved'=>array_map(fn(array $row): array => $this->documentSummary($row), $approved),
                'approval_requested'=>array_map(fn(array $row): array => $this->documentSummary($row), $requested),
            ],
            'binding'=>[
                'state'=>$bindingState,
                'current_content_verified'=>$bindingState === 'current',
                'document_id'=>$binding === null ? null : (int)$binding['document_id'],
                'created_at'=>$binding['created_at'] ?? null,
            ],
            'classification'=>$classification,
            'next_action'=>$classification === 'already_bound_current'
                ? 'none'
                : (in_array($classification,['archive_integrity_review_required','binding_review_required'],true) ? 'manual_review' : 'prepare_compatible_transition'),
            'reason'=>$reason,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function documents(int $offerId): array
    {
        $query = $this->pdo->prepare(
            "SELECT id,archive_event,file_path,file_size,sha256,is_immutable,archived_at,created_at FROM offer_documents "
            ."WHERE offer_id=? AND document_type='pdf' AND archive_event IN ('approval_requested','approved') ORDER BY id"
        );
        $query->execute([$offerId]);
        $documents = $query->fetchAll(PDO::FETCH_ASSOC);
        foreach ($documents as &$document) $document['integrity'] = $this->documentIntegrity($offerId, $document);
        unset($document);
        return $documents;
    }

    /** @return array<string,mixed>|null */
    private function binding(int $tenantId, int $offerId): ?array
    {
        $query = $this->pdo->prepare('SELECT document_id,business_hash,requested_by,created_at FROM tenant_offer_approval_documents WHERE tenant_id=? AND offer_id=?');
        $query->execute([$tenantId,$offerId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return array<string,int> */
    private function decisions(int $offerId): array
    {
        $query = $this->pdo->prepare('SELECT status,COUNT(*) count FROM offer_approvals WHERE offer_id=? GROUP BY status ORDER BY status');
        $query->execute([$offerId]);
        $result = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) $result[(string)$row['status']] = (int)$row['count'];
        return $result;
    }

    /** @param array<string,mixed> $document */
    private function documentIntegrity(int $offerId, array $document): string
    {
        if ((int)$document['is_immutable'] !== 1) return 'not_immutable';
        $relative = ltrim(str_replace('\\','/',(string)$document['file_path']),'/');
        if (!preg_match('~^storage/offer_pdf_archive/[0-9]{4}/[0-9]{2}/'.$offerId.'/[^/]+\.pdf$~D', $relative)) return 'invalid_path';
        $archiveRoot = realpath($this->projectRoot.'/storage/offer_pdf_archive');
        $absolute = realpath($this->projectRoot.'/'.$relative);
        if ($archiveRoot === false || $absolute === false || !str_starts_with($absolute,$archiveRoot.DIRECTORY_SEPARATOR) || !is_file($absolute)) return 'missing_file';
        $binary = file_get_contents($absolute);
        if (!is_string($binary) || !str_starts_with($binary,'%PDF-')) return 'invalid_pdf';
        if (strlen($binary) !== (int)$document['file_size']) return 'size_mismatch';
        $expected = strtolower(trim((string)$document['sha256']));
        if (preg_match('/^[a-f0-9]{64}$/D',$expected) !== 1 || !hash_equals($expected,hash('sha256',$binary))) return 'hash_mismatch';
        return 'ok';
    }

    /** @param array<string,mixed> $document @return array<string,mixed> */
    private function documentSummary(array $document): array
    {
        return [
            'document_id'=>(int)$document['id'],
            'archived_at'=>$document['archived_at'] ?? $document['created_at'] ?? null,
            'integrity'=>$document['integrity'],
        ];
    }

    /** @param list<string> $tables */
    private function requireTables(array $tables): void
    {
        $query = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        foreach ($tables as $table) {
            $query->execute([$table]);
            if ((int)$query->fetchColumn() !== 1) throw new RuntimeException('Erforderliche Tabelle fehlt: '.$table);
        }
    }
}
