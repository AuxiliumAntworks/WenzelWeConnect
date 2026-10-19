<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\AuditedPDO;
use PDO;
use RuntimeException;

/** Automatic change-log inserts must never become document, operation or event identifiers. */
final class CustomerDocumentInsertId
{
    public static function last(PDO $pdo,string $table): int
    {
        $id=$pdo instanceof AuditedPDO?$pdo->lastInsertIdForTable($table):$pdo->lastInsertId();
        if(!is_string($id)||!preg_match('/^[1-9][0-9]*$/D',$id)||filter_var($id,FILTER_VALIDATE_INT)===false) {
            throw new RuntimeException('Die Dokument-ID konnte nicht sicher ermittelt werden.');
        }
        return (int)$id;
    }
}
