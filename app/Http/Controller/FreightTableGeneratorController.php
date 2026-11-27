<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\DatabaseSchema;
use App\Services\FreightMatrixCatalogService;
use App\Services\FreightTableGeneratorService as Generator;
use App\Services\FreightTableTemplateStore as Templates;
use App\Services\FreightTableXlsxWriter;
use App\Services\LoadUnitOptionOrder;
use App\Tenancy\TenantLegacyOwner;
use App\Tenancy\TenantPriceRequestAccess;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Frachttabelle erzeugen (Menü Preisanfragen; Nutzerauftrag 25.11.2026, Design freigegeben 25.11.2026).
 * Nutzen: offers.view + Mandantenaktion price_requests.view; Vorlagen speichern/löschen zusätzlich offers.edit.
 */
final class FreightTableGeneratorController extends AbstractController
{
    public const PATH = '/system/offers/price-requests/freight-table';
    public const NOTE_VARIABLES = [
        ['token' => '{user.name}', 'label' => 'Name', 'group' => 'Benutzer', 'description' => 'Name des Benutzers, der die Datei erzeugt.'],
        ['token' => '{user.email}', 'label' => 'E-Mail', 'group' => 'Benutzer', 'description' => 'E-Mail-Adresse des Benutzers, der die Datei erzeugt.'],
    ];

    public function index(): string
    {
        [$pdo, $tenant] = $this->context();
        $settings = Generator::defaults();
        $note = '';
        $templateName = '';
        $templateId = (int)($_GET['template'] ?? 0);
        if ($templateId > 0) {
            $template = Templates::find($pdo, $tenant, $templateId);
            if ($template === null) { $this->redirect(self::PATH.'?error=template'); }
            $settings = $template['settings'] + $settings;
            $note = $template['note'];
            $templateName = $template['name'];
        }
        return $this->page($pdo, $tenant, $settings, $note, $templateName, $templateId, []);
    }

    public function generate(): string
    {
        \csrf_check();
        [$pdo, $tenant] = $this->context();
        $units = self::loadUnits($pdo);
        $result = Generator::normalize($_POST, $units);
        $note = self::note($_POST);
        if ($result['errors']) { return $this->page($pdo, $tenant, $_POST + Generator::defaults(), $note, (string)($_POST['template_name'] ?? ''), (int)($_POST['template_id'] ?? 0), $result['errors']); }
        $settings = $result['settings'];
        $unit = $units[$settings['load_unit_code']];
        $structure = Generator::structure($settings, $unit, self::noteText($note));
        $binary = FreightTableXlsxWriter::binary($structure);
        Audit::log('freight_table.generated', (int)\current_user_id(), 'freight_table', null, ['price_basis' => $settings['price_basis'], 'load_unit' => $settings['load_unit_code'], 'zones' => $settings['zones'], 'rows' => count($structure['rows']), 'tenant_id' => $tenant]);
        $file = 'Frachttabelle-'.$settings['price_basis'].'-'.preg_replace('/[^A-Za-z0-9_-]+/', '', $settings['load_unit_code']).'-'.date('Y-m-d').'.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$file.'"');
        header('Content-Length: '.strlen($binary));
        header('Cache-Control: private, no-store');
        return $binary;
    }

    /** Live-Vorschau der Struktur (gleiche Prüfung und Zeilenbildung wie die Excel-Datei). */
    public function preview(): string
    {
        \csrf_check();
        [$pdo] = $this->context();
        $units = self::loadUnits($pdo);
        $result = Generator::normalize($_POST, $units);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($result['errors']) { return (string)json_encode(['ok' => false, 'errors' => $result['errors']], JSON_UNESCAPED_UNICODE); }
        $structure = Generator::structure($result['settings'], $units[$result['settings']['load_unit_code']]);
        return (string)json_encode(['ok' => true, 'structure' => $structure], JSON_UNESCAPED_UNICODE);
    }

    public function saveTemplate(): string
    {
        \csrf_check();
        [$pdo, $tenant] = $this->context();
        if (!Auth::can('offers.edit')) { http_response_code(403); return \e('Keine Berechtigung zum Speichern von Vorlagen.'); }
        $units = self::loadUnits($pdo);
        $result = Generator::normalize($_POST, $units);
        $note = self::note($_POST);
        $name = Templates::cleanName((string)($_POST['template_name'] ?? ''));
        $errors = $result['errors'];
        if ($name === '' || mb_strlen($name) > Templates::MAX_NAME) { $errors = ['template_name' => 'Bitte einen Namen für die Vorlage angeben (höchstens '.Templates::MAX_NAME.' Zeichen).'] + $errors; }
        if (strlen($note) > Templates::MAX_NOTE_BYTES) { $errors['note'] = 'Die Notiz ist zu lang.'; }
        if ($errors) { return $this->page($pdo, $tenant, $_POST + Generator::defaults(), $note, $name, (int)($_POST['template_id'] ?? 0), $errors); }
        try {
            $id = Templates::save($pdo, $tenant, (int)\current_user_id(), $name, $result['settings'], $note);
        } catch (RuntimeException $exception) {
            $this->redirect(self::PATH.'?error='.($exception->getMessage() === 'migration' ? 'migration' : 'save'));
        }
        $this->redirect(self::PATH.'?template='.$id.'&saved=1');
    }

    public function deleteTemplate(): string
    {
        \csrf_check();
        [$pdo, $tenant] = $this->context();
        if (!Auth::can('offers.edit')) { http_response_code(403); return \e('Keine Berechtigung zum Löschen von Vorlagen.'); }
        $deleted = Templates::delete($pdo, $tenant, (int)($_POST['template_id'] ?? 0));
        $this->redirect(self::PATH.'?'.($deleted ? 'deleted=1' : 'error=template'));
    }

    /** @return array{0:PDO,1:int} */
    private function context(): array
    {
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $access = TenantPriceRequestAccess::guard('view');
        return [$pdo, $access ? $access->tenant() : TenantLegacyOwner::id($pdo)];
    }

    /** @param array<string,string> $errors */
    private function page(PDO $pdo, int $tenant, array $settings, string $note, string $templateName, int $templateId, array $errors): string
    {
        if ($errors) { http_response_code(422); }
        $units = self::loadUnits($pdo);
        return $this->render('offers/freight-table-generator', [
            'settings' => $settings,
            'note' => $note,
            'templateName' => $templateName,
            'templateId' => $templateId,
            'templates' => Templates::all($pdo, $tenant),
            'templatesReady' => Templates::ready($pdo),
            'canEditTemplates' => Auth::can('offers.edit'),
            'loadUnits' => array_map(static fn(array $unit): array => $unit + ['label' => FreightMatrixCatalogService::palletTypeSelectLabel($unit)], array_values($units)),
            'errors' => $errors,
            'noteVariables' => self::NOTE_VARIABLES,
        ]);
    }

    /** Aktive Lademittel nach Code, alphabetisch (LoadUnitOptionOrder). @return array<string,array{code:string,name:string,short_label:string}> */
    public static function loadUnits(PDO $pdo): array
    {
        if (!DatabaseSchema::tableExists($pdo, 'freight_pallet_types')) { return []; }
        $short = in_array('short_label', DatabaseSchema::columns($pdo, 'freight_pallet_types'), true) ? 'short_label' : "'' AS short_label";
        $rows = $pdo->query('SELECT code,name,'.$short.' FROM freight_pallet_types WHERE is_active=1 LIMIT 2000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $rows = LoadUnitOptionOrder::sortRows(array_map(static fn(array $row): array => [
            'code' => strtoupper(trim((string)$row['code'])), 'name' => trim((string)$row['name']), 'short_label' => trim((string)($row['short_label'] ?? '')),
        ], $rows), static fn(array $row): string => FreightMatrixCatalogService::palletTypeSelectLabel($row));
        $units = [];
        foreach ($rows as $row) { if ($row['code'] !== '') { $units[$row['code']] = $row; } }
        return $units;
    }

    private static function note(array $post): string
    {
        $note = trim((string)($post['note'] ?? ''));
        if ($note === '') { return ''; }
        return editorjs_is_json($note) ? $note : '';
    }

    /** Notiz als Text für Excel; Variablen {user.name}, {user.email} des erzeugenden Benutzers. */
    public static function noteText(string $note, ?array $user = null): string
    {
        $user ??= Auth::user() ?: [];
        $text = \editorjs_plain_text($note);
        return trim(strtr($text, ['{user.name}' => (string)($user['name'] ?? ''), '{user.email}' => (string)($user['email'] ?? '')]));
    }
}
