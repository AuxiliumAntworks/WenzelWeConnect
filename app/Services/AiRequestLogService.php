<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\AuditedPDO;
use App\Core\Database;
use Closure;
use PDO;
use Throwable;

final class AiRequestLogService
{
    public const OPERATIONS = [
        'european_holidays'=>'Europäische Feiertage',
        'offer_address'=>'Adresserkennung', 'freight_matrix'=>'Frachtmatrizenimport', 'contact_signature'=>'Kontaktsignatur', 'offer_loading'=>'Lademittelimport', 'mail_offer'=>'Angebot aus Mail',
        'dashboard_greetings'=>'Dashboard-Sprüche', 'openai_costs'=>'OpenAI-Kostenabfrage',
    ];

    /** Content-free descriptions derived from the persisted operation, including historical rows. */
    public static function tokenPurpose(string $operation): string
    {
        return match ($operation) {
            'european_holidays' => 'Öffentliche nationale Feiertage mit Webquellen recherchieren.',
            'freight_matrix' => 'Tabellenzellen einer Frachtmatrix zuordnen und anhand der Quelle prüfen.',
            'contact_signature' => 'Kontaktdaten aus Signatur oder Freitext erkennen und strukturieren.',
            'offer_address' => 'Firma, Straße, Land, PLZ und Ort aus einem eingefügten Adresstext erkennen.',
            'offer_loading' => 'Lademittel, Maße, Gewichte und Transportadressen aus Text erkennen.',
            'mail_offer' => 'Kundenmail für einen Angebotsentwurf analysieren: Leistungen, Transportdaten und Rückfragen ermitteln.',
            'dashboard_greetings' => 'Begrüßungssprüche für das Dashboard erzeugen.',
            'openai_costs' => 'Organisationskosten für die Guthabenanzeige abrufen; kein Modellaufruf und kein Tokenverbrauch.',
            default => 'Verwendungszweck nicht bekannt.',
        };
    }

    public function __construct(private readonly ?Closure $writer = null, private readonly ?string $fallbackDirectory = null) {}

    /** Wrap the actual provider attempt and its validation, never configuration checks or cache hits. */
    public function run(string $operation, string $model, Closure $work, ?int $actorId = null): mixed
    {
        $started = hrtime(true);
        $actorId ??= (int)($_SESSION['user_id'] ?? 0);
        $workspace = $_SESSION['tenant_workspace'] ?? [];
        $tenant = ($workspace['actor'] ?? null) === $actorId ? (int)($workspace['tenant'] ?? 0) : 0;
        $row = [
            'created_at'=>gmdate('Y-m-d H:i:s'),
            'user_id'=>$actorId > 0 ? $actorId : null,
            'tenant_id'=>$tenant > 0 ? $tenant : null,
            'operation'=>isset(self::OPERATIONS[$operation]) ? $operation : 'unknown',
            // Never persist URLs, credentials, request/response bodies, headers or exception messages.
            'model'=>preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,119}$/D', $model) && !str_contains(strtolower($model), 'sk-') ? $model : null,
            'status'=>'error', 'error_code'=>null,
        ];
        $context = new AiRequestLogContext();
        try {
            $result = $work($context);
            $row['status'] = 'success';
            return $result;
        } catch (Throwable $e) {
            $row['error_code'] = (int)$e->getCode();
            throw $e;
        } finally {
            $row['duration_ms'] = max(0, (int)round((hrtime(true) - $started) / 1000000));
            $this->write($row + $context->metadata());
        }
    }

    private function write(array $row): void
    {
        try {
            if ($this->writer !== null) { ($this->writer)($row); return; }
            $pdo = Database::pdo();
            // A rolled-back business transaction must not silently erase the log.
            if ($pdo->inTransaction()) { throw new \RuntimeException('Transaction active'); }
            self::store($pdo, $row);
        } catch (Throwable) {
            // Preserve the same safe metadata if the database/migration is unavailable.
            try {
                $directory = $this->fallbackDirectory ?? dirname(__DIR__, 2).'/storage/logs/ai';
                if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) { throw new \RuntimeException(); }
                $path = $directory.'/requests-'.gmdate('Y-m-d').'.jsonl';
                $json = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                if (@file_put_contents($path, $json, FILE_APPEND | LOCK_EX) !== strlen($json)) { throw new \RuntimeException(); }
                @chmod($path, 0600);
                error_log('KI-Protokoll: Datenbank nicht verfügbar; Eintrag in storage/logs/ai gesichert.');
            } catch (Throwable) { error_log('KI-Protokoll: Datenbank und Ersatzdatei nicht beschreibbar.'); }
        }
    }

    public static function store(PDO $pdo, array $row): void
    {
        $save = static function () use ($pdo, $row): void {
            $columns = ['created_at','user_id','tenant_id','operation','model','status','error_code','duration_ms','http_status','input_tokens','output_tokens','total_tokens'];
            $statement = $pdo->prepare('INSERT INTO ai_request_logs ('.implode(',', $columns).') VALUES (:'.implode(',:', $columns).')');
            $statement->execute(array_intersect_key($row, array_flip($columns)));
        };
        if ($pdo instanceof AuditedPDO) { $pdo->withoutAudit($save); } else { $save(); }
    }

    public function pageData(PDO $pdo, array $query): array
    {
        $scalar = static fn(string $key): string => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $operation = $scalar('operation');
        if (!isset(self::OPERATIONS[$operation])) { $operation = ''; }
        $status = $scalar('status');
        if (!in_array($status, ['success','error'], true)) { $status = ''; }
        $beforeId = max(0, (int)$scalar('before_id'));
        $userId = max(0, (int)$scalar('user_id'));
        $tenantId = max(0, (int)$scalar('tenant_id'));
        $where = []; $params = [];
        foreach (['operation'=>$operation,'status'=>$status,'user_id'=>$userId,'tenant_id'=>$tenantId] as $column=>$value) {
            if ($value !== '' && $value !== 0) { $where[] = 'l.'.$column.'=:'.$column; $params[$column] = $value; }
        }
        // Summarize the full filtered result before applying the page cursor.
        $aggregate = $pdo->prepare('SELECT COUNT(DISTINCT l.user_id) AS user_count, COUNT(*) AS request_count, AVG(l.total_tokens) AS average_tokens FROM ai_request_logs l'
            .($where ? ' WHERE '.implode(' AND ', $where) : ''));
        $aggregate->execute($params);
        $totals = $aggregate->fetch(PDO::FETCH_ASSOC);
        $summary = [
            'user_count'=>(int)$totals['user_count'],
            'request_count'=>(int)$totals['request_count'],
            'average_tokens'=>$totals['average_tokens'] === null ? null : (float)$totals['average_tokens'],
        ];
        if ($beforeId > 0) { $where[] = 'l.id<:before_id'; $params['before_id'] = $beforeId; }
        $statement = $pdo->prepare('SELECT l.*, u.name AS user_name FROM ai_request_logs l LEFT JOIN users u ON u.id=l.user_id'
            .($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY l.id DESC LIMIT 51');
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        return compact('rows','summary','hasMore','beforeId','operation','status','userId','tenantId') + [
            'nextBeforeId'=>$rows ? (int)$rows[array_key_last($rows)]['id'] : 0,
            'operations'=>self::OPERATIONS,
        ];
    }
}
