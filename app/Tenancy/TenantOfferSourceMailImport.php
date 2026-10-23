<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\GraphClient;
use App\Services\M365ConnectionTokenService;
use App\Services\M365MailboxService;
use App\Services\OfferSourceMailStorageService;
use Closure;
use DomainException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/** Exact readable Microsoft source; the target is always an authorized tenant offer. */
final class TenantOfferSourceMailImport
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot,
        private readonly ?Closure $transport = null) {}

    /** Prepare an identity binding, without tokens, Graph requests or default-mailbox selection. */
    public function source(int $actor, int $tenant, int $offer, int $connection, int $mailbox): array
    {
        $this->ready($actor, $tenant, $offer, $connection, $mailbox);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $source = $this->authorizedSource($actor, $tenant, $offer, $connection, $mailbox);
            $this->pdo->commit();
            return $source;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public static function fingerprint(array $source, string $message): string
    {
        if ($message === '' || strlen($message) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $message)) {
            throw new DomainException('Ungültige Mailauswahl.');
        }
        return hash('sha256', json_encode([$source['identity'], $message], JSON_THROW_ON_ERROR));
    }

    /** The caller verifies its session-bound form and CSRF before calling this write boundary. */
    public function attach(int $actor, int $tenant, int $offer, int $connection, int $mailbox,
        string $message, string $expectedSource, string $request, ?string $ip = null, ?string $userAgent = null): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $expectedSource) || !preg_match('/^[a-f0-9]{32}$/D', $request)) {
            throw new DomainException('Ungültiger Originalmail-Auftrag.');
        }
        $source = $this->source($actor, $tenant, $offer, $connection, $mailbox);
        $this->sameSource($source, $message, $expectedSource);
        // No database transaction or offer lock is held while Microsoft is contacted.
        if ($this->transport !== null) {
            $mail = ($this->transport)($source, $message);
        } else {
            $token = M365ConnectionTokenService::pinned($this->pdo, $actor, $connection,
                $source['identity']['provider_tenant'], $source['identity']['provider_user']);
            $this->sameSource($this->source($actor, $tenant, $offer, $connection, $mailbox), $message, $expectedSource);
            $url = M365MailboxService::messageUrl($source['mailbox'], $message);
            $meta = GraphClient::request('GET', $url.'?%24select=subject', $token);
            $mail = ['subject'=>(string)($meta['subject'] ?? 'Kundenmail'),
                'mime'=>GraphClient::raw($url.'/$value', $token, 'message/rfc822')];
        }
        if (!is_array($mail) || !is_string($mail['subject'] ?? null)
            || !is_string($mail['mime'] ?? null) || $mail['mime'] === '') {
            throw new RuntimeException('Originalmail konnte nicht vollständig geladen werden.');
        }
        $this->ready($actor, $tenant, $offer, $connection, $mailbox);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        $created = null; $committing = false;
        try {
            $current = $this->authorizedSource($actor, $tenant, $offer, $connection, $mailbox, true);
            $this->sameSource($current, $message, $expectedSource);
            // The offer lock serializes retries. The committed audit is the durable request receipt.
            $q = $this->pdo->prepare('SELECT new_data FROM audit_logs WHERE user_id=? AND entity_type="offer"
                AND entity_id=? AND event_type="offer.source_mail.saved"
                AND JSON_UNQUOTE(JSON_EXTRACT(new_data,"$.request_key"))=? ORDER BY id DESC LIMIT 1');
            $q->execute([$actor, (string)$offer, $request]);
            $receipt = $q->fetchColumn();
            if ($receipt !== false) {
                $old = json_decode((string)$receipt, true, 512, JSON_THROW_ON_ERROR);
                if (($old['tenant_id'] ?? null) !== $tenant || ($old['source_sha256'] ?? null) !== $expectedSource) {
                    throw new PermissionConflict('Originalmail-Auftrag wurde bereits anders verwendet.');
                }
                $q = $this->pdo->prepare('SELECT id,file_name,file_path,sha256,file_size AS size FROM offer_documents
                    WHERE id=? AND offer_id=? AND document_type="attachment" AND mime_type="message/rfc822"');
                $q->execute([(int)$old['document_id'], $offer]); $stored = $q->fetch(PDO::FETCH_ASSOC);
                if (!$stored || $stored['sha256'] !== $old['sha256']) throw new PermissionConflict('Gespeicherte Originalmail ist nicht mehr unverändert verfügbar.');
                $this->verifyFile($stored, $offer);
                $this->pdo->commit();
                return $stored;
            }
            $this->prepareDirectory($offer);
            $stored = OfferSourceMailStorageService::store($this->pdo, $offer, $mail['mime'], $mail['subject'], $actor, $this->projectRoot);
            $created = ['path'=>realpath($this->projectRoot).'/'.$stored['file_path'], 'stat'=>null];
            $created['stat'] = @lstat($created['path']);
            if ((int)$stored['id'] < 1) throw new RuntimeException('Originalmail konnte nicht eindeutig gespeichert werden.');
            $this->verifyFile($stored, $offer);
            $this->sameSource($this->authorizedSource($actor, $tenant, $offer, $connection, $mailbox, true), $message, $expectedSource);
            $data = ['message_id'=>$message, 'document_id'=>(int)$stored['id'], 'sha256'=>$stored['sha256'],
                'size'=>$stored['size'], 'tenant_id'=>$tenant, 'connection_id'=>$connection, 'mailbox_id'=>$mailbox,
                'request_key'=>$request, 'source_sha256'=>$expectedSource];
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,ip_address,user_agent,new_data,created_at)
                VALUES(?,"offer.source_mail.saved","offer",?,?,?,?,NOW())')
                ->execute([$actor, (string)$offer, $ip, $userAgent, json_encode($data, JSON_THROW_ON_ERROR)]);
            $committing = true;
            $this->pdo->commit();
            return $stored;
        } catch (Throwable $error) {
            // A failed commit/rollback may have an unknown outcome: retain the file for reconciliation.
            $rolledBack = false;
            if ($this->pdo->inTransaction()) $rolledBack = $this->pdo->rollBack();
            if (!$committing && $rolledBack && $created !== null && $created['stat'] !== false) {
                $now = @lstat($created['path']);
                if ($now !== false && !is_link($created['path']) && $now['dev'] === $created['stat']['dev']
                    && $now['ino'] === $created['stat']['ino'] && !@unlink($created['path'])) {
                    error_log('Originalmail rollback file cleanup incomplete.');
                }
            }
            if ($committing) {
                error_log('Originalmail commit outcome unknown: tenant='.$tenant.' offer='.$offer.' actor='.$actor.' request='.$request);
                throw new PermissionConflict('Das Speicherergebnis ist noch nicht sicher bestätigt. Bitte zuerst die Dokumentübersicht prüfen; die Originalmail kann bereits gespeichert sein.', 0, $error);
            }
            throw $error;
        }
    }

    private function ready(int ...$ids): void
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if (min($ids) < 1) throw new DomainException('Ungültiger Originalmail-Bezug.');
        if ($this->pdo->inTransaction()) throw new LogicException('Originalmail benötigt eine eigene Transaktion.');
    }

    private function authorizedSource(int $actor, int $tenant, int $offer, int $connection, int $mailbox, bool $lock = false): array
    {
        $access = new TenantOfferAccess($this->pdo);
        $access->offer($actor, $tenant, $offer, 'view');
        $access->offer($actor, $tenant, $offer, 'source_mail.attach', $lock);
        $q = $this->pdo->prepare('SELECT m.*,c.user_id,c.connection_status,c.granted_scopes,
            c.tenant_id AS provider_tenant,c.microsoft_user_id AS provider_user
            FROM user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id
            WHERE m.id=? AND c.id=? AND c.user_id=?'.($lock ? ' FOR UPDATE' : ''));
        $q->execute([$mailbox, $connection, $actor]); $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row || !M365MailboxService::canRead($row) || trim((string)$row['provider_tenant']) === ''
            || trim((string)$row['provider_user']) === '') throw new DomainException('Die ausgewählte Mailquelle ist nicht mehr lesbar.');
        $identity = ['actor'=>$actor, 'tenant'=>$tenant, 'offer'=>$offer, 'connection'=>$connection, 'mailbox'=>$mailbox,
            'provider_tenant'=>(string)$row['provider_tenant'], 'provider_user'=>(string)$row['provider_user'],
            'type'=>(string)$row['mailbox_type'], 'address'=>mb_strtolower(trim((string)$row['mailbox_address']), 'UTF-8'),
            'graph_base'=>M365MailboxService::graphBase($row)];
        return ['identity'=>$identity, 'mailbox'=>$row];
    }

    private function sameSource(array $source, string $message, string $expected): void
    {
        if (!hash_equals($expected, self::fingerprint($source, $message))) throw new PermissionConflict('Die Mailquelle wurde geändert. Bitte erneut auswählen.');
    }

    private function prepareDirectory(int $offer): void
    {
        $root = realpath($this->projectRoot);
        if ($root === false) throw new RuntimeException('Originalmail-Ablage fehlt.');
        $relative = 'storage/offer_mail_originals/'.(new \DateTimeImmutable('now', new \DateTimeZone('Europe/Vienna')))->format('Y/m').'/'.$offer;
        foreach (explode('/', $relative) as $part) {
            $root .= '/'.$part;
            if (is_link($root)) throw new DomainException('Originalmail-Ablage enthält eine Verknüpfung.');
            if (!is_dir($root) && !@mkdir($root, 0770) && !is_dir($root)) throw new RuntimeException('Originalmail-Ablage ist nicht verfügbar.');
        }
    }

    private function verifyFile(array $stored, int $offer): void
    {
        if (!preg_match('~\Astorage/offer_mail_originals/[0-9]{4}/(?:0[1-9]|1[0-2])/'.$offer.'/[\p{L}\p{N}_.-]+\.eml\z~uD', (string)$stored['file_path'])) {
            throw new DomainException('Originalmail-Pfad ist ungültig.');
        }
        $path = realpath($this->projectRoot);
        if ($path === false) throw new RuntimeException('Originalmail-Ablage fehlt.');
        foreach (explode('/', $stored['file_path']) as $part) {
            $path .= '/'.$part;
            if (is_link($path)) throw new DomainException('Originalmail-Verknüpfung ist nicht zulässig.');
        }
        if (!is_file($path) || filesize($path) !== (int)$stored['size'] || !hash_equals($stored['sha256'], (string)hash_file('sha256', $path))) {
            throw new DomainException('Originalmail-Datei ist nicht mehr unverändert verfügbar.');
        }
    }
}
