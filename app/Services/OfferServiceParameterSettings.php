<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;
use Throwable;

final class OfferServiceParameterSettings
{
    public function __construct(private readonly PDO $pdo) {}

    public function authorize(int $actor, ?int $viewRole = null, bool $lock = false): void
    {
        $suffix = $lock ? ' FOR UPDATE' : '';
        if ($lock && !$this->pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        $q = $this->pdo->prepare('SELECT status FROM users WHERE id=?'.$suffix);
        $q->execute([$actor]);
        if ($q->fetchColumn() !== 'active') throw new DomainException('Aktives Benutzerkonto erforderlich.');
        if ($viewRole !== null) {
            $q = $this->pdo->prepare("SELECT rp.role_id FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.code='offers.services'".$suffix);
            $q->execute([$viewRole]);
        } else {
            if (SysadminAccess::allows($this->pdo, $actor, $lock)) return;
            $q = $this->pdo->prepare("SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? AND (p.code='offers.services' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".$suffix);
            $q->execute([$actor]);
        }
        if (!$q->fetchColumn()) throw new DomainException('Keine Berechtigung zur Pflege von Leistungen.');
    }

    public function save(int $actor, ?int $viewRole, mixed $input, string $revision, ?array $newParameter = null): void
    {
        $values = $newParameter === null ? OfferServiceParameterTexts::validate($input) : [];
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor, $viewRole, true);
            $this->pdo->prepare("INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (?,'','json','Leistungsparameter','',1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_key=setting_key")->execute([OfferServiceParameterTexts::KEY]);
            $q = $this->pdo->prepare('SELECT setting_value,is_active FROM offer_settings WHERE setting_key=? FOR UPDATE');
            $q->execute([OfferServiceParameterTexts::KEY]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            $before = (int)$row['is_active'] === 1 && $row['setting_value'] !== '' ? OfferServiceParameterTexts::validate(json_decode($row['setting_value'], true)) : OfferServiceParameterTexts::defaults();
            // An older open form can omit newly added modes only while their texts are unchanged.
            $revisionMatches = hash_equals(OfferServiceParameterTexts::revision($before), $revision);
            if (!$revisionMatches && is_array($input)) {
                $legacyBefore = $before;
                $defaults = OfferServiceParameterTexts::defaults();
                foreach (OfferServiceParameterTexts::OPTIONAL_LEGACY_MODES as $mode) {
                    if (isset($defaults[$mode]) && !array_key_exists($mode, $input) && $before[$mode] === $defaults[$mode]) {
                        unset($legacyBefore[$mode]);
                    }
                }
                $revisionMatches = hash_equals(OfferServiceParameterTexts::revision($legacyBefore), $revision);
            }
            if (!$revisionMatches) throw new DomainException('Die Parametertexte wurden inzwischen geändert. Bitte neu laden und die Änderungen abgleichen.');
            if ($newParameter !== null) {
                if (!\App\Core\DatabaseSchema::hasColumn($this->pdo, 'offer_service_options', 'custom_price_mode')) {
                    throw new DomainException('Eigene Leistungsparameter sind noch nicht aktiviert (Migration 460 fehlt).');
                }
                if (count(array_diff_key($before, OfferServiceParameterTexts::defaults())) >= OfferServiceCustomParameter::LIMIT) throw new DomainException('Es sind höchstens 100 eigene Leistungsparameter möglich.');
                $kind = $newParameter['kind'] ?? null;
                if (!in_array($kind, ['eur','percent'], true)) throw new DomainException('Bitte Eurobetrag oder Prozentbetrag wählen.');
                $key = 'custom_'.$kind.'_'.bin2hex(random_bytes(12));
                $entry = OfferServiceCustomParameter::definition($key, $newParameter);
                foreach ($before as $existing) {
                    if (mb_strtolower($existing['label']) === mb_strtolower($entry['label'])) throw new DomainException('Diese Auswahlbezeichnung ist bereits vorhanden.');
                }
                $edited = $input === null ? $before : OfferServiceParameterTexts::validate($input);
                if (array_diff_key($before, $edited) || array_diff_key($edited, $before)) throw new DomainException('Bitte alle vorhandenen Parameter übermitteln.');
                $values = OfferServiceParameterTexts::validate($edited + [$key=>$entry]);
            } elseif (array_diff_key($before, $values) || array_diff_key($values, $before)) {
                throw new DomainException('Vorhandene Parameter müssen erhalten bleiben. Neue Parameter bitte über „Leistungsparameter anlegen“ hinzufügen.');
            }
            if ($before !== $values) {
                $this->pdo->prepare('UPDATE offer_settings SET setting_value=?,is_active=1,updated_at=NOW() WHERE setting_key=?')->execute([json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), OfferServiceParameterTexts::KEY]);
                $this->pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES (?,?,?,?,?,NOW())')->execute([$actor,'settings.service_parameters.changed','offer_settings',OfferServiceParameterTexts::KEY,json_encode(['before'=>$before,'after'=>$values], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
