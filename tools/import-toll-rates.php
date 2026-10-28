<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

// Deliberately no web bootstrap, .env, database, customer data or notification hooks.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\Services\\Toll\\')) {
        $file = dirname(__DIR__).'/app/Services/Toll/'.substr($class, strlen('App\\Services\\Toll\\')).'.php';
        if (is_file($file)) { require $file; }
    }
});

try {
    $write = false; $directory = null; $selected = null; $mode = 'run';
    foreach (array_slice($argv,1) as $arg) {
        if ($arg==='--write') { $write=true; }
        elseif ($arg==='--list') { $mode='list'; }
        elseif ($arg==='--coverage') { $mode='coverage'; }
        elseif ($arg==='--help') { $mode='help'; }
        elseif (str_starts_with($arg,'--source=')) { $selected=explode(',',substr($arg,9)); }
        elseif (str_starts_with($arg,'--output=')) { $directory=substr($arg,9); }
        else { throw new RuntimeException('Unbekannte Option: '.$arg); }
    }
    $sources = \App\Services\Toll\SourceCatalog::sources();
    if ($mode==='help') {
        echo "Offizielle Mauttarife importieren (Teilabdeckung; kein Routenrechner).\n";
        echo "php tools/import-toll-rates.php --list | --coverage\n";
        echo "php tools/import-toll-rates.php [--source=de,at,be]  # nur abrufen/prüfen\n";
        echo "php tools/import-toll-rates.php --write --output=/absoluter/nicht-öffentlicher/pfad [--source=de,at]\n";
        echo "PHP DOM, mbstring, cURL; PDF-Quellen zusätzlich Poppler pdftotext im PATH.\n";
        exit(0);
    }
    if ($mode==='list' || $mode==='coverage') {
        $result = $mode==='list' ? $sources : \App\Services\Toll\SourceCatalog::coverage();
    } else {
        if ($selected!==null) {
            foreach ($selected as $id) { if (!isset($sources[$id])) { throw new RuntimeException('Unbekannte Quelle: '.$id); } }
            $sources = array_intersect_key($sources,array_flip($selected));
        }
        if ($write && $directory===null) { throw new RuntimeException('--write benötigt einen ausdrücklichen --output-Pfad.'); }
        if (!$write && $directory!==null) { throw new RuntimeException('--output ist nur zusammen mit --write zulässig.'); }
        $store = $write ? new \App\Services\Toll\SnapshotStore($directory) : null;
        $result = (new \App\Services\Toll\Importer())->run($sources,$store);
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    exit(($result['ok'] ?? true) ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR,'Mautimport abgebrochen: '.$error->getMessage()."\n");
    exit(1);
}
