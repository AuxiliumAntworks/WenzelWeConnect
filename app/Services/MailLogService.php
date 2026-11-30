<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\{AuditedPDO, Database, Env};
use Closure;
use PDO;
use RuntimeException;
use Throwable;

/** Private message archive plus rebuildable SQL search index. Never stores transport credentials. */
final class MailLogService
{
    public const STATUSES = ['pending'=>'Versand offen', 'accepted'=>'An Mailserver übergeben', 'rejected'=>'Nicht angenommen', 'uncertain'=>'Versand ungewiss'];
    private static array $deferred = [];

    public function __construct(private readonly ?string $directory = null, private readonly ?Closure $indexWriter = null, private readonly ?AuthenticityService $authenticity = null) {}

    public function send(MailMessage $mail, string $transport, Closure $send): bool
    {
        $proof = $this->prepareProof($mail->tenantId);
        $body = MailAuthenticityVariableService::replace($mail->body, $proof, $mail->html);
        if ($body !== $mail->body) {
            $mail = new MailMessage($mail->to, $mail->subject, $body,
                $mail->fromEmail, $mail->fromName, $mail->replyTo, $mail->cc, $mail->bcc, $mail->html, $mail->attachments, $mail->format, $mail->tenantId);
        }
        $attachments = $mail->format === 'text' ? [] : ($mail->format === 'pdf' ? array_slice($mail->attachments, 0, 1) : $mail->attachments);
        $snapshot = ['from_email'=>$mail->fromEmail, 'from_name'=>$mail->fromName, 'reply_to'=>$mail->replyTo,
            'to'=>$mail->to, 'cc'=>$mail->cc, 'bcc'=>$mail->bcc, 'subject'=>$mail->subject, 'body'=>$mail->body,
            'html'=>$mail->html, 'attachments'=>array_map(static fn(array $a): array => [
                'name'=>(string)$a['name'], 'mime'=>(string)($a['mime'] ?? 'application/octet-stream'),
                'content_base64'=>base64_encode((string)$a['content']), 'inline'=>(bool)($a['inline'] ?? false),
                'content_id'=>(string)($a['content_id'] ?? ''),
            ], $attachments)];
        return $this->run($snapshot, $transport, static fn(): bool => $send($mail), $mail->tenantId, null, $proof);
    }

    public function sendGraph(array $message, string $sender, Closure $send, ?int $tenantId = null, ?int $actorId = null): bool
    {
        $proof = $this->prepareProof($tenantId);
        $body = (string)($message['body']['content'] ?? '');
        $resolved = MailAuthenticityVariableService::replace($body, $proof,
            strcasecmp((string)($message['body']['contentType'] ?? ''), 'HTML') === 0);
        if ($resolved !== $body) { $message['body']['content'] = $resolved; }
        $addresses = static fn(array $list): string => implode(', ', array_map(static function (array $r): string {
            $address = (string)($r['emailAddress']['address'] ?? '');
            $name = (string)($r['emailAddress']['name'] ?? '');
            return $name !== '' ? $name.' <'.$address.'>' : $address;
        }, $list));
        $snapshot = ['from_email'=>(string)($message['from']['emailAddress']['address'] ?? $sender),
            'from_name'=>(string)($message['from']['emailAddress']['name'] ?? ''),
            'reply_to'=>$addresses($message['replyTo'] ?? []), 'to'=>$addresses($message['toRecipients'] ?? []),
            'cc'=>$addresses($message['ccRecipients'] ?? []), 'bcc'=>$addresses($message['bccRecipients'] ?? []),
            'subject'=>(string)($message['subject'] ?? ''), 'body'=>(string)($message['body']['content'] ?? ''),
            'html'=>strcasecmp((string)($message['body']['contentType'] ?? ''), 'HTML') === 0,
            'attachments'=>array_map(static fn(array $a): array => [
                'name'=>(string)($a['name'] ?? 'Anhang'), 'mime'=>(string)($a['contentType'] ?? 'application/octet-stream'),
                'content_base64'=>$a['contentBytes'] ?? null, 'inline'=>(bool)($a['isInline'] ?? false),
                'content_id'=>(string)($a['contentId'] ?? ''),
                // Item/reference attachments retain their complete Graph representation.
                'graph_attachment'=>isset($a['contentBytes']) ? null : $a,
            ], $message['attachments'] ?? [])];
        return $this->run($snapshot, 'microsoft_graph', static fn(): bool => $send($message), $tenantId, $actorId, $proof);
    }

    private function run(array $snapshot, string $transport, Closure $send, ?int $tenantId, ?int $actorId = null, ?array $proof = null): bool
    {
        $actorId ??= (int)($_SESSION['user_id'] ?? 0);
        $tenantId = $proof['tenant_id'] ?? $tenantId;
        $workspace = $_SESSION['tenant_workspace'] ?? [];
        $tenantId ??= ($workspace['actor'] ?? null) === $actorId ? (int)($workspace['tenant'] ?? 0) : 0;
        $row = ['log_key'=>gmdate('Ym').'-'.bin2hex(random_bytes(16)), 'created_at'=>gmdate('Y-m-d H:i:s'),
            'finished_at'=>null, 'user_id'=>$actorId ?: null, 'tenant_id'=>$tenantId ?: null,
            'transport'=>$transport, 'status'=>'pending', 'duration_ms'=>null, 'error_code'=>null,
            'source'=>PHP_SAPI === 'cli' ? 'CLI' : (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: ''),
            'message'=>$snapshot];
        if ($proof !== null) {
            unset($proof['code']);
            $row['authenticity'] = $proof;
        }
        // A missing index cannot lose a mail; a missing archive prevents an unlogged send.
        $this->saveFile($row);
        $this->index($row);
        $start = hrtime(true);
        try {
            $ok = $send();
            $row['status'] = $ok ? 'accepted' : 'rejected';
            return $ok;
        } catch (Throwable $e) {
            $row['status'] = 'uncertain';
            $row['error_code'] = (int)$e->getCode();
            throw $e;
        } finally {
            $row['finished_at'] = gmdate('Y-m-d H:i:s');
            $row['duration_ms'] = max(0, (int)round((hrtime(true) - $start) / 1000000));
            $archived = false;
            try { $this->saveFile($row); $this->index($row); $archived = true; }
            catch (Throwable) {
                // Preserve the pending snapshot; never turn an accepted send into a retryable failure.
                error_log('Mail-Log: Abschlussstatus konnte nicht gespeichert werden; offenen Versand prüfen.');
            }
            if ($archived && $proof !== null) {
                try { ($this->authenticity ?? AuthenticityService::configured())?->publish($row); }
                catch (Throwable) { error_log('Echtheitsprüfung: Prüfnachweis nicht vollständig indiziert; tools/reindex-authenticity.php --mail-logs --apply ausführen.'); }
            }
        }
    }

    private function prepareProof(?int $tenant): ?array
    {
        try {
            $service = $this->authenticity ?? AuthenticityService::configured();
            if ($service === null) { return null; }
            $proof = $service->prepare($tenant);
            if ($proof === null) { error_log('Echtheitsprüfung: keine eindeutige freigeschaltete Mandantenzuordnung; Versand ohne Prüfcode.'); }
            return $proof;
        } catch (Throwable) {
            // Proof availability must not break an otherwise valid business send.
            error_log('Echtheitsprüfung: Prüfcode konnte nicht vorbereitet werden; Versand ohne Prüfcode.');
            return null;
        }
    }

    public function root(): string
    {
        return $this->directory ?? (string)Env::get('MAIL_LOG_DIRECTORY', dirname(__DIR__, 2).'/storage/mail-log');
    }

    private function path(string $key): string
    {
        if (!preg_match('/^[0-9]{6}-[a-f0-9]{32}$/D', $key)) { throw new RuntimeException('Ungültiger Mail-Log-Schlüssel.'); }
        return $this->root().'/'.substr($key, 0, 6).'/'.$key.'.json';
    }

    private function saveFile(array $row): void
    {
        $path = $this->path($row['log_key']);
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Mail-Log nicht beschreibbar. Nachricht wurde nicht versendet.');
        }
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $tmp = tempnam($directory, '.mail-');
        if ($tmp === false) { throw new RuntimeException('Mail-Log nicht beschreibbar.'); }
        try {
            if (!chmod($tmp, 0600)) { throw new RuntimeException('Mail-Log-Dateirechte konnten nicht gesetzt werden.'); }
            $file = fopen($tmp, 'wb');
            if ($file === false) { throw new RuntimeException('Mail-Log nicht beschreibbar.'); }
            try {
                if (fwrite($file, $json) !== strlen($json) || !fflush($file) || !fsync($file)) { throw new RuntimeException('Mail-Log nicht vollständig gespeichert.'); }
            } finally { fclose($file); }
            if (!rename($tmp, $path)) { throw new RuntimeException('Mail-Log konnte nicht gespeichert werden.'); }
        } finally { if (is_file($tmp)) { unlink($tmp); } }
    }

    public function read(string $key): array
    {
        $path = $this->path($key);
        if (!is_file($path) || is_link($path)) { throw new RuntimeException('Mailinhalt nicht verfügbar.'); }
        $row = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (($row['log_key'] ?? '') !== $key || !isset($row['message'], self::STATUSES[$row['status'] ?? ''])) { throw new RuntimeException('Mail-Log beschädigt.'); }
        return $row;
    }

    private function index(array $row): void
    {
        try {
            if ($this->indexWriter !== null) { ($this->indexWriter)($row); return; }
            $pdo = Database::pdo();
            if ($pdo->inTransaction()) {
                if (!self::$deferred) {
                    register_shutdown_function(static function (): void {
                        foreach (self::$deferred as [$logger, $key]) {
                            try {
                                $connection = Database::pdo();
                                if ($connection->inTransaction()) { throw new RuntimeException(); }
                                self::store($connection, $logger->read($key));
                            } catch (Throwable) { error_log('Mail-Log: Transaktionsnachlauf nicht indiziert; Archiv erneut einlesen.'); }
                        }
                    });
                }
                self::$deferred[$row['log_key']] = [$this, $row['log_key']];
                return;
            }
            self::store($pdo, $row);
        } catch (Throwable) {
            // No mail bodies, addresses, bearer links or SMTP authentication responses in PHP logs.
            error_log('Mail-Log: Suchindex nicht aktualisiert; Archiv mit tools/reindex-mail-log.php einlesen.');
        }
    }

    public static function store(PDO $pdo, array $row): void
    {
        $message = $row['message'];
        $values = array_intersect_key($row, array_flip(['log_key','created_at','finished_at','user_id','tenant_id','transport','status']));
        $values += ['from_email'=>$message['from_email'], 'subject'=>$message['subject'],
            'recipients'=>implode("\n", ['An: '.$message['to'], 'Cc: '.($message['cc'] ?: '—'), 'Bcc: '.($message['bcc'] ?: '—')])];
        $save = static function () use ($pdo, $values): void {
            $columns = array_keys($values);
            $update = implode(',', array_map(static fn(string $c): string => $c.'=IF(finished_at IS NOT NULL AND VALUES(finished_at) IS NULL,'.$c.',VALUES('.$c.'))', array_diff($columns, ['log_key'])));
            $statement = $pdo->prepare('INSERT INTO mail_logs ('.implode(',', $columns).') VALUES (:'.implode(',:', $columns).') ON DUPLICATE KEY UPDATE '.$update);
            $statement->execute($values);
        };
        if ($pdo instanceof AuditedPDO) { $pdo->withoutAudit($save); } else { $save(); }
    }

    /** @param int|null $onlyTenant Nutzerentscheidung 28.11.2026 (GM-5): fester Mandant für Nicht-Sysadmins; null = alle. */
    public function pageData(PDO $pdo, array $query, ?int $onlyTenant = null): array
    {
        $scalar = static fn(string $key): string => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $search = mb_substr($scalar('q'), 0, 200);
        $status = isset(self::STATUSES[$scalar('status')]) ? $scalar('status') : '';
        $tenantId = max(0, (int)$scalar('tenant_id'));
        $beforeId = max(0, (int)$scalar('before_id'));
        $where = []; $params = [];
        if ($search !== '') {
            $where[] = '(subject LIKE :subject OR recipients LIKE :recipients OR from_email LIKE :sender)';
            foreach (['subject','recipients','sender'] as $key) { $params[$key] = '%'.strtr($search, ['\\'=>'\\\\', '%'=>'\\%', '_'=>'\\_']).'%'; }
        }
        if ($status !== '') { $where[] = 'status=:status'; $params['status'] = $status; }
        if ($tenantId > 0) { $where[] = 'tenant_id=:tenant'; $params['tenant'] = $tenantId; }
        if ($onlyTenant !== null) { $where[] = 'tenant_id=:only_tenant'; $params['only_tenant'] = $onlyTenant; }
        $clause = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $count = $pdo->prepare('SELECT COUNT(*) FROM mail_logs'.$clause); $count->execute($params); $total = (int)$count->fetchColumn();
        if ($beforeId > 0) { $where[] = 'id<:before'; $params['before'] = $beforeId; }
        $statement = $pdo->prepare('SELECT * FROM mail_logs'.($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY id DESC LIMIT 51');
        $statement->execute($params); $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($rows) > 50; $rows = array_slice($rows, 0, 50);
        return compact('rows','total','hasMore','search','status','tenantId','beforeId') + ['nextBeforeId'=>$rows ? (int)end($rows)['id'] : 0];
    }
}
