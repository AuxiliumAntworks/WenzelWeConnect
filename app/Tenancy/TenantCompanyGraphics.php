<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferPdfCompanyGraphics;
use DomainException;
use InvalidArgumentException;
use PDO;

/** Grafiken am Ende des Bausteins „Unternehmen“, zentral je Mandant (Migration 503). */
final class TenantCompanyGraphics
{
    public const MIGRATION = '503_tenant_company_contact_graphics.sql';

    public function __construct(private PDO $pdo) {}

    public function ready(): bool { return DatabaseSchema::cachedTableExists($this->pdo, 'tenant_company_contact_graphics'); }

    /** Metadaten ohne Dateiinhalt (Formular und Audit). */
    public function list(int $tenant): array
    {
        if (!$this->ready()) return [];
        $query = $this->pdo->prepare('SELECT id,file_name,mime_type,file_size,sha256,width_percent,sort_order FROM tenant_company_contact_graphics WHERE tenant_id=? ORDER BY sort_order,id');
        $query->execute([$tenant]);
        return array_map(static fn(array $row): array => ['id'=>(int)$row['id'],'file_name'=>(string)$row['file_name'],'mime_type'=>(string)$row['mime_type'],
            'file_size'=>(int)$row['file_size'],'sha256'=>(string)$row['sha256'],'width_percent'=>(int)$row['width_percent'],'sort_order'=>(int)$row['sort_order']], $query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Ausgabeeinträge für das Angebots-PDF; Inhalt wird gegen den gespeicherten Fingerabdruck geprüft. */
    public function forPdf(int $tenant): array
    {
        if ($tenant < 1 || !$this->ready()) return [];
        $query = $this->pdo->prepare('SELECT mime_type,width_percent,sha256,content FROM tenant_company_contact_graphics WHERE tenant_id=? ORDER BY sort_order,id LIMIT '.(OfferPdfCompanyGraphics::MAX_COUNT + 1));
        $query->execute([$tenant]);
        $result = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $bytes = (string)$row['content'];
            if (!hash_equals((string)$row['sha256'], hash('sha256', $bytes))) throw new DomainException('Gespeicherte Grafik im Firmenkontakt ist beschädigt.');
            $result[] = OfferPdfCompanyGraphics::item((string)$row['mime_type'], (int)$row['width_percent'], $bytes);
        }
        return OfferPdfCompanyGraphics::normalize($result);
    }

    /** Nur echte HTTP-Uploads; leere Dateiauswahl wird ignoriert. Prüfung vor jeder Datenbanksperre. */
    public static function uploads(mixed $files): array
    {
        if ($files === null) return [];
        if (!is_array($files) || !is_array($files['name'] ?? null) || !is_array($files['tmp_name'] ?? null) || !is_array($files['error'] ?? null)) throw new InvalidArgumentException('Ungültige Grafikauswahl.');
        $result = [];
        foreach ($files['error'] as $index => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) continue;
            $name = $files['name'][$index] ?? null; $temporary = $files['tmp_name'][$index] ?? null;
            if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new InvalidArgumentException('Grafiken dürfen höchstens 5 MB groß sein.');
            if ($error !== UPLOAD_ERR_OK || !is_string($name) || !is_string($temporary) || !is_uploaded_file($temporary)) throw new InvalidArgumentException('Die Grafik konnte nicht hochgeladen werden.');
            $size = filesize($temporary);
            if ($size === false || $size > OfferPdfCompanyGraphics::MAX_BYTES) throw new InvalidArgumentException('Grafiken dürfen höchstens 5 MB groß sein.');
            $bytes = file_get_contents($temporary, false, null, 0, OfferPdfCompanyGraphics::MAX_BYTES + 1);
            if (!is_string($bytes)) throw new InvalidArgumentException('Die Grafik konnte nicht gelesen werden.');
            $result[] = self::upload($name, $bytes);
        }
        if (count($result) > OfferPdfCompanyGraphics::MAX_COUNT) throw new InvalidArgumentException('Je Mandant sind höchstens '.OfferPdfCompanyGraphics::MAX_COUNT.' Grafiken möglich.');
        return $result;
    }

    /** Geprüfte Datei aus beliebiger Quelle (Upload oder Test). */
    public static function upload(string $name, string $bytes): array
    {
        $name = self::filename($name);
        return ['file_name'=>$name] + OfferPdfCompanyGraphics::prepareUpload($bytes, $name);
    }

    /** Formularwerte bestehender Grafiken: graphics[id][width], graphics[id][remove]. */
    public static function changes(mixed $input): array
    {
        if ($input === null) return [];
        if (!is_array($input) || count($input) > OfferPdfCompanyGraphics::MAX_COUNT) throw new InvalidArgumentException('Ungültige Grafikangaben.');
        $result = [];
        foreach ($input as $id => $values) {
            if (!ctype_digit((string)$id) || (int)$id < 1 || !is_array($values) || array_diff(array_keys($values), ['width', 'remove'])) throw new InvalidArgumentException('Ungültige Grafikangaben.');
            $width = $values['width'] ?? null;
            if (!is_string($width) || !ctype_digit(trim($width)) || (int)$width < OfferPdfCompanyGraphics::MIN_WIDTH || (int)$width > OfferPdfCompanyGraphics::MAX_WIDTH) {
                throw new InvalidArgumentException('Die Breite einer Grafik muss zwischen '.OfferPdfCompanyGraphics::MIN_WIDTH.' und '.OfferPdfCompanyGraphics::MAX_WIDTH.' % liegen.');
            }
            if (array_key_exists('remove', $values) && $values['remove'] !== '1') throw new InvalidArgumentException('Ungültige Grafikangaben.');
            $result[(int)$id] = ['width'=>(int)$width, 'remove'=>($values['remove'] ?? '') === '1'];
        }
        return $result;
    }

    /** Läuft innerhalb der Speichertransaktion der Firmendaten (Revision und Audit dort). */
    public function apply(int $actor, int $tenant, array $changes, array $uploads): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Grafiken werden nur mit den Firmendaten gespeichert.');
        $query = $this->pdo->prepare('SELECT id,sort_order FROM tenant_company_contact_graphics WHERE tenant_id=? FOR UPDATE');
        $query->execute([$tenant]);
        $existing = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) $existing[(int)$row['id']] = (int)$row['sort_order'];
        foreach (array_keys($changes) as $id) if (!isset($existing[$id])) throw new DomainException('Grafik gehört nicht zu diesem Mandanten.');
        $removed = array_keys(array_filter($changes, static fn(array $change): bool => $change['remove']));
        if (count($existing) - count($removed) + count($uploads) > OfferPdfCompanyGraphics::MAX_COUNT) throw new InvalidArgumentException('Je Mandant sind höchstens '.OfferPdfCompanyGraphics::MAX_COUNT.' Grafiken möglich.');
        // Fachaudit (Metadaten ohne Dateiinhalt) schreibt TenantCompanyContacts::save in derselben Transaktion.
        // Das generische SQL-Audit würde Dateibytes als Parameter bzw. Zeilenabbild protokollieren.
        $write = static function (PDO $connection) use ($actor, $tenant, $changes, $uploads, $existing): void {
            $delete = $connection->prepare('DELETE FROM tenant_company_contact_graphics WHERE id=? AND tenant_id=?');
            $update = $connection->prepare('UPDATE tenant_company_contact_graphics SET width_percent=? WHERE id=? AND tenant_id=?');
            foreach ($changes as $id => $change) {
                if ($change['remove']) $delete->execute([$id, $tenant]);
                else $update->execute([$change['width'], $id, $tenant]);
            }
            $order = $existing ? max($existing) : 0;
            $insert = $connection->prepare('INSERT INTO tenant_company_contact_graphics(tenant_id,file_name,mime_type,file_size,sha256,content,width_percent,sort_order,created_by) VALUES(?,?,?,?,?,?,?,?,?)');
            foreach ($uploads as $upload) {
                $insert->execute([$tenant, $upload['file_name'], $upload['mime_type'], strlen($upload['bytes']), hash('sha256', $upload['bytes']), $upload['bytes'], OfferPdfCompanyGraphics::MAX_WIDTH, ++$order, $actor]);
            }
        };
        if (method_exists($this->pdo, 'withoutAudit')) $this->pdo->withoutAudit($write); else $write($this->pdo);
    }

    private static function filename(string $name): string
    {
        return mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $name))) ?: 'Grafik', 0, 255);
    }
}
