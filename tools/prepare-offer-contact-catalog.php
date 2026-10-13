<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$options = array_slice($argv, 1);
if ($options === ['--help']) {
    echo "Vorschau: php tools/prepare-offer-contact-catalog.php\n";
    echo "Einmalig anwenden: php tools/prepare-offer-contact-catalog.php --apply --expected=<Prüfwert der Vorschau>\n";
    echo "Danach OfferShowMaintenanceService.php bereitstellen. Keine Angebotsaktivierung.\n";
    exit;
}
$apply = count($options) === 2 && $options[0] === '--apply' && preg_match('/^--expected=([a-f0-9]{64})$/D', $options[1], $match);
if ($options !== [] && !$apply) { fwrite(STDERR, "Ungültige Optionen; siehe --help.\n"); exit(2); }
$root = dirname(__DIR__);
// Avoid web bootstrap, session and notification hooks. Load the deployed app only.
spl_autoload_register(static function(string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) {
        $path = $root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if (is_file($path)) { require_once $path; }
    }
});
try {
    App\Core\Env::load($root.'/.env');
    date_default_timezone_set((string)App\Core\Env::get('APP_TIMEZONE', 'Europe/Vienna'));
    $pdo = App\Core\Database::pdo();
    $pdo->exec('SET SESSION lock_wait_timeout=5');
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
    $preparation = new App\Services\OfferContactCatalogPreparation($pdo);
    $result = $apply ? $preparation->apply($match[1]) : $preparation->inspect();
    echo json_encode(['mode'=>$apply?'apply':'read_only_preview']+$result, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Katalogvorbereitung abgebrochen: '.$error->getMessage()."\n");
    exit(1);
}
