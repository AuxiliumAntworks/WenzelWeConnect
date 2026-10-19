<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/** Independent correspondence contact; the creator and audit actor never change. */
final class CustomerDocumentContactService
{
    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::cachedHasColumn($pdo, 'customer_documents', 'responsible_user_id');
    }

    public static function effectiveUserId(array $document): int
    {
        return (int)($document['responsible_user_id'] ?? $document['created_by'] ?? 0);
    }

    public static function choices(PDO $pdo, ?int $selected): array
    {
        // Same candidate pool as the existing internal document workflow.
        $stmt = $pdo->prepare('SELECT id,name,email,status,'.PersonNameQueryService::columns($pdo, 'users').'
            FROM users WHERE status="active" OR id=:selected ORDER BY name');
        $stmt->execute([':selected'=>$selected ?? 0]);
        return PersonNameService::forList($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function assertWriter(PDO $pdo): void
    {
        if (!$pdo->inTransaction()) {
            throw new RuntimeException('Bearbeitung benötigt eine Transaktion.');
        }
        $actor = (int)($_SESSION['user_id'] ?? 0);
        $active = $pdo->prepare('SELECT id FROM users WHERE id=:id AND status="active" FOR UPDATE');
        $active->execute([':id'=>$actor]);
        if (!$active->fetchColumn()) {
            throw new RuntimeException('Keine Berechtigung zum Bearbeiten des Anschreibens.');
        }
        if (Auth::viewAsRoleId() === null && \App\Auth\SysadminAccess::allows($pdo, $actor, true)) { return; }
        if (!Auth::can('customers.edit')) {
            throw new RuntimeException('Keine Berechtigung zum Bearbeiten des Anschreibens.');
        }
    }

    /** Called under the document row lock, before the new version is captured. */
    public static function save(PDO $pdo, int $id, array $input, int $actor, bool $restore = false): void
    {
        self::assertWriter($pdo);
        if ($actor !== (int)($_SESSION['user_id'] ?? 0)) { throw new RuntimeException('Ungültiger Bearbeiter.'); }
        self::saveSelection($pdo,$id,$input,$actor,$restore);
    }

    /** Explicit tenant boundary replaces the legacy customers.edit grant, preserving selection semantics. */
    public static function saveTenant(PDO $pdo,int $tenant,int $id,array $input,int $actor,bool $restore=false): void
    {
        if (!$pdo->inTransaction()) throw new RuntimeException('Bearbeitung benötigt eine Transaktion.');
        (new \App\Tenancy\TenantCustomerDocumentAccess($pdo))->document($actor,$tenant,$id,
            $restore?'documents.version.restore':'documents.edit',true);
        self::saveSelection($pdo,$id,$input,$actor,$restore);
    }

    private static function saveSelection(PDO $pdo,int $id,array $input,int $actor,bool $restore): void
    {
        if (!array_key_exists('responsible_user_id', $input)) { return; } // Old open forms retain the selection.
        if (!self::ready($pdo)) {
            throw new RuntimeException('Für die Ansprechpartner-Auswahl fehlt Migration 438.');
        }
        $raw = $input['responsible_user_id'];
        if ($raw !== null && $raw !== '' && (!is_scalar($raw) || !preg_match('/^[1-9][0-9]*$/D', (string)$raw))) {
            throw new RuntimeException('Bitte einen gültigen Ansprechpartner auswählen.');
        }
        $selected = ($raw === null || $raw === '') ? null : (int)$raw;
        $stmt = $pdo->prepare('SELECT responsible_user_id FROM customer_documents WHERE id=:id AND document_type="letter" FOR UPDATE');
        $stmt->execute([':id'=>$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new RuntimeException('Das Anschreiben wurde nicht gefunden.'); }
        $old = $row['responsible_user_id'] === null ? null : (int)$row['responsible_user_id'];
        if (!$restore && (!array_key_exists('responsible_user_original', $input)
            || !is_scalar($input['responsible_user_original'])
            || (string)$input['responsible_user_original'] !== (string)$old)) {
            throw new RuntimeException('Der Ansprechpartner wurde inzwischen geändert. Bitte das Anschreiben neu laden.');
        }
        if ($selected === $old) { return; }
        if ($selected !== null) {
            $user = $pdo->prepare('SELECT status FROM users WHERE id=:id FOR UPDATE');
            $user->execute([':id'=>$selected]);
            $status = $user->fetchColumn();
            if ($status === false || (!$restore && $status !== 'active')) {
                throw new RuntimeException('Der ausgewählte Ansprechpartner ist nicht mehr verfügbar.');
            }
        }
        $pdo->prepare('UPDATE customer_documents SET responsible_user_id=:selected WHERE id=:id')
            ->execute([':selected'=>$selected, ':id'=>$id]);
        CustomerDocumentService::event($pdo, $id, 'responsible_contact_changed', $actor, '', '', [
            'previous_user_id'=>$old, 'responsible_user_id'=>$selected,
        ]);
    }
}
