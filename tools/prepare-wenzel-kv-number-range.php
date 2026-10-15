<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$options = array_slice($argv, 1);
if ($options === ['--help']) {
    echo "Vorschau: php tools/prepare-wenzel-kv-number-range.php\n";
    echo "Einmalig vorbereiten: php tools/prepare-wenzel-kv-number-range.php --apply --actor=<aktive-Sysadmin-ID> --expected=<Prüfwert>\n";
    echo "Der aktive globale KV-Zähler und bestehende Vereinbarungen bleiben unverändert. Keine Angebotsaktivierung.\n";
    exit;
}
$apply = count($options) === 3 && $options[0] === '--apply'
    && preg_match('/^--actor=([1-9][0-9]*)$/D', $options[1], $actorMatch)
    && preg_match('/^--expected=([a-f0-9]{64})$/D', $options[2], $versionMatch);
if ($options !== [] && !$apply) { fwrite(STDERR, "Ungültige Optionen; siehe --help.\n"); exit(2); }
$root = dirname(__DIR__);
spl_autoload_register(static function(string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) {
        $path = $root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if (is_file($path)) require_once $path;
    }
});
try {
    App\Core\Env::load($root.'/.env');
    date_default_timezone_set((string)App\Core\Env::get('APP_TIMEZONE', 'Europe/Vienna'));
    $pdo = App\Core\Database::pdo();
    $pdo->exec('SET SESSION lock_wait_timeout=5');
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
    $service = new App\Tenancy\TenantCooperationNumberRangePreparation($pdo);
    $result = $apply ? $service->apply((int)$actorMatch[1], $versionMatch[1]) : $service->inspect();
    echo json_encode(['mode'=>$apply?'apply':'read_only_preview']+$result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
    if (!$apply && !$result['can_apply']) exit(2);
} catch (Throwable $error) {
    fwrite(STDERR, 'Wenzel-KV-Nummernkreisvorbereitung abgebrochen: '.$error->getMessage()."\n");
    exit(1);
}
