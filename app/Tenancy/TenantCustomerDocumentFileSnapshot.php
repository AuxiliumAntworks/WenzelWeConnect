<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use RuntimeException;

/** Private, short-lived file copies for an already authorised document snapshot. */
final class TenantCustomerDocumentFileSnapshot
{
    public function __construct(private readonly string $projectRoot) {}

    /** The callback alone may use the paths; handles and copies are removed on every exit. */
    public function withFiles(int $tenant, array $documents, callable $consume): mixed
    {
        $handles = [];
        $paths = [];
        try {
            foreach ($documents as $document) {
                $id = (int)($document['id'] ?? 0);
                if ($tenant < 1 || $id < 1 || isset($paths[$id])
                    || (int)($document['tenant_id'] ?? 0) !== $tenant
                    || ($document['document_type'] ?? '') !== 'upload') {
                    throw new DomainException('Briefanlage ist nicht verfügbar.');
                }
                $source = $this->open($document);
                try {
                    $copy = tmpfile();
                    if ($copy === false) throw new RuntimeException('Briefanlage konnte nicht vorbereitet werden.');
                    $handles[] = $copy;
                    $path = stream_get_meta_data($copy)['uri'];
                    if (!chmod($path, 0600)) throw new RuntimeException('Briefanlage konnte nicht geschützt werden.');
                    $before = fstat($source);
                    $size = (int)$document['file_size'];
                    $copied = stream_copy_to_stream($source, $copy, $size);
                    $after = fstat($source);
                    if ($copied !== $size || fread($source, 1) !== ''
                        || array_intersect_key($before, array_flip(['dev','ino','size','mtime','ctime']))
                            !== array_intersect_key($after, array_flip(['dev','ino','size','mtime','ctime']))
                        || !fflush($copy)) {
                        throw new DomainException('Briefanlage wurde während des Abrufs geändert.');
                    }
                    $paths[$id] = $path;
                } finally {
                    fclose($source);
                }
            }
            return $consume($paths);
        } finally {
            foreach ($handles as $handle) fclose($handle);
        }
    }

    /** @return resource */
    private function open(array $document)
    {
        $customer = (int)($document['customer_id'] ?? 0);
        $stored = (string)($document['stored_name'] ?? '');
        $relative = (string)($document['storage_path'] ?? '');
        $size = filter_var($document['file_size'] ?? null, FILTER_VALIDATE_INT);
        if ($customer < 1 || $stored === '' || $stored === '.' || $stored === '..'
            || preg_match('/[\x00-\x1f\x7f\/\\\\]/', $stored)
            || $relative !== $customer.'/'.$stored || $size === false || $size < 0) {
            throw new DomainException('Briefanlagenpfad ist ungültig.');
        }
        $project = realpath($this->projectRoot);
        $root = $project === false ? false : realpath($project.'/storage/customer_documents');
        if ($project === false || $root !== $project.'/storage/customer_documents'
            || is_link($project.'/storage') || is_link($project.'/storage/customer_documents')) {
            throw new RuntimeException('Briefanlage nicht gefunden.', 404);
        }
        $directory = $root.'/'.$customer;
        $path = $directory.'/'.$stored;
        clearstatcache(true, $path);
        if (is_link($directory) || is_link($path) || !is_file($path) || !is_readable($path)
            || realpath($path) !== $path) {
            throw new RuntimeException('Briefanlage nicht gefunden.', 404);
        }
        $expected = lstat($path);
        $stream = fopen($path, 'rb');
        if ($stream === false) throw new RuntimeException('Briefanlage konnte nicht geöffnet werden.', 404);
        $actual = fstat($stream);
        if ($expected === false || $actual === false
            || ($actual['mode'] & 0170000) !== 0100000
            || $expected['dev'] !== $actual['dev'] || $expected['ino'] !== $actual['ino']
            || $actual['size'] !== $size) {
            fclose($stream);
            throw new DomainException('Briefanlage stimmt nicht mit dem gespeicherten Stand überein.');
        }
        return $stream;
    }
}
