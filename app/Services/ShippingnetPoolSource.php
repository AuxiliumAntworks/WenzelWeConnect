<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Liest die Shipping.net-Adressdatei aus dem bestehenden Eingang für den Adresspool „Systemadressen“ (Paket 2,
 * Nutzerentscheidung 23.11.2026: automatisch, jede neue CSV-Datei, nur Pooltabellen, Archiv unter success/).
 *
 * Nur Dateizugriff; die Zuordnung übernimmt CustomerSourcePool::syncShippingnet(). Format und Zeichensatz wie im
 * bisherigen Abgleich (ShippingnetAddressCsv). Eine Datei gilt als vollständiger Stand aller Shipping.net-Adressen.
 */
final class ShippingnetPoolSource
{
    public function __construct(private readonly ?string $directory = null, private readonly ?int $minAgeSeconds = null) {}

    public function root(): string
    {
        // Gleicher Eingang wie ShippingnetAddressImportService::root().
        return $this->directory ?? (trim((string)($_ENV['SHIPPINGNET_COMPANIES_DIR'] ?? getenv('SHIPPINGNET_COMPANIES_DIR') ?: '')) ?: dirname(__DIR__, 2).'/import/import_sn/adresses');
    }

    /** Älteste ausreichend alte CSV-Datei im Eingang (Übertragung abgeschlossen) oder null. */
    public function next(): ?string
    {
        $root = $this->root();
        if (!is_dir($root)) return null;
        if (!is_readable($root)) throw new RuntimeException('Der Shipping.net-Eingang ist nicht lesbar. Bitte Verzeichnisrechte prüfen.');
        $age = $this->minAgeSeconds ?? max(1, (int)($_ENV['SHIPPINGNET_COMPANIES_MIN_AGE_SECONDS'] ?? getenv('SHIPPINGNET_COMPANIES_MIN_AGE_SECONDS') ?: 60));
        $files = [];
        foreach (new \DirectoryIterator($root) as $entry) {
            if (!$entry->isFile() || $entry->isLink() || strtolower($entry->getExtension()) !== 'csv') continue;
            if (time() - $entry->getMTime() < $age) continue;
            $files[] = ['name' => $entry->getFilename(), 'mtime' => $entry->getMTime()];
        }
        if ($files === []) return null;
        usort($files, static fn(array $a, array $b): int => $a['mtime'] <=> $b['mtime'] ?: strnatcmp($a['name'], $b['name']));
        return $files[0]['name'];
    }

    /**
     * @return array{records:list<array<string,mixed>>,sha256:string}
     */
    public function read(string $filename): array
    {
        $file = $this->path($filename);
        $hash = (string)hash_file('sha256', $file);
        $records = [];
        foreach (ShippingnetAddressCsv::rows($file) as $record) $records[] = $record;
        if (!hash_equals($hash, (string)hash_file('sha256', $file))) throw new RuntimeException('Die Datei wurde während des Lesens geändert.');
        return ['records' => $records, 'sha256' => $hash];
    }

    /** Verschiebt die Datei nach success/ bzw. error/ (Präfix „pool-<Lauf>-“); Rückgabe: Zielpfad. */
    public function archive(string $filename, string $bucket, int $runId): string
    {
        if (!in_array($bucket, ['success', 'error'], true)) throw new RuntimeException('Unbekanntes Archiv.');
        $file = $this->path($filename);
        $dir = $this->root().'/'.$bucket;
        if (is_link($dir) || (!is_dir($dir) && !mkdir($dir, 0700, true))) throw new RuntimeException('Archivverzeichnis kann nicht angelegt werden.');
        $target = $dir.'/pool-'.$runId.'-'.$filename;
        if (file_exists($target)) $target = $dir.'/pool-'.$runId.'-'.bin2hex(random_bytes(4)).'-'.$filename;
        if (!rename($file, $target)) throw new RuntimeException('Archivierung fehlgeschlagen.');
        return $target;
    }

    private function path(string $filename): string
    {
        if ($filename === '' || basename($filename) !== $filename || str_contains($filename, "\0") || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'csv') {
            throw new RuntimeException('Ungültige CSV-Datei.');
        }
        $path = $this->root().'/'.$filename;
        if (is_link($path) || !is_file($path) || !is_readable($path)) throw new RuntimeException('CSV-Datei ist nicht verfügbar.');
        return $path;
    }
}
