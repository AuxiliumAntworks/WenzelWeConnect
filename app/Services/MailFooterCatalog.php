<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\AuditedPDO;
use App\Core\DatabaseSchema;
use App\Tenancy\PermissionConflict;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Shared content; selecting it remains part of each template's permissions. */
final class MailFooterCatalog
{
    public function __construct(private readonly PDO $pdo) {}
    public function ready(): bool { return DatabaseSchema::tableExists($this->pdo, 'global_mail_footers'); }
    public function authorize(int $actor, bool $lock = false): void
    {
        if (!SysadminAccess::allows($this->pdo, $actor, $lock)) throw new DomainException('Globale Fußzeilen dürfen nur aktive Sysadmins verwalten.');
    }
    public function all(): array
    {
        return $this->ready() ? $this->pdo->query('SELECT id,name,body,revision FROM global_mail_footers ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC) : [];
    }
    public function find(int $id, bool $lock = false): array
    {
        $s = $this->pdo->prepare('SELECT id,name,body,revision FROM global_mail_footers WHERE id=?'.($lock ? ' FOR UPDATE' : ''));
        $s->execute([$id]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: throw new InvalidArgumentException('Fußzeile nicht gefunden.');
    }
    public static function normalize(string $body): string
    {
        if (strlen($body) > 1000000) throw new InvalidArgumentException('Die Fußzeile ist zu lang.');
        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['blocks']) || !is_array($data['blocks'])) {
            $data = ['blocks'=>[['type'=>'paragraph','data'=>['text'=>htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]]]];
        }
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    public function validateSelections(array $values): void
    {
        foreach ($values as $key=>$value) {
            if (!MailFooterService::isSelection($key)) continue;
            if (in_array($value, ['legacy','none'], true)) continue;
            if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,17}$/D', $value)) throw new InvalidArgumentException('Ungültige Fußzeilenauswahl.');
            if (!$this->ready()) throw new InvalidArgumentException('Die Migration für globale Fußzeilen fehlt.');
            $this->find((int)$value);
        }
    }
    public function save(int $actor, int $id, int $expected, string $name, string $body): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 160) throw new InvalidArgumentException('Name der Fußzeile fehlt oder ist länger als 160 Zeichen.');
        $body = self::normalize($body);
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor, true);
            $before = $id > 0 ? $this->find($id, true) : null;
            if (($before['revision'] ?? 0) != $expected) throw new PermissionConflict('Die Fußzeile wurde inzwischen geändert. Ihre Eingaben bleiben erhalten; bitte den aktuellen Stand in einem weiteren Tab vergleichen.');
            if ($id > 0) {
                $this->pdo->prepare('UPDATE global_mail_footers SET name=?,body=?,revision=revision+1,updated_by=?,updated_at=NOW(6) WHERE id=?')->execute([$name,$body,$actor,$id]);
            } else {
                $this->pdo->prepare('INSERT INTO global_mail_footers(name,body,updated_by) VALUES(?,?,?)')->execute([$name,$body,$actor]);
                // The central audit INSERT can change PDO's connection-wide insert ID.
                $id = (int)($this->pdo instanceof AuditedPDO && $this->pdo->auditEnabled()
                    ? $this->pdo->lastInsertIdForTable('global_mail_footers')
                    : $this->pdo->lastInsertId());
            }
            $this->pdo->prepare('INSERT INTO global_mail_footer_audit(footer_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([$id,$actor,$before ? json_encode($before, JSON_THROW_ON_ERROR) : null,json_encode($this->find($id), JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }
}
