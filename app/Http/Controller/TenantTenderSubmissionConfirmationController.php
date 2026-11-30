<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderSubmissionConfirmation,PermissionConflict};

/** Versandbestätigung (Nutzerauftrag 30.11.2026): wird bei jedem Download neu erzeugt (kein Archiv). */
final class TenantTenderSubmissionConfirmationController extends AbstractController
{
    public function download(): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: private, no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=self::id($_GET['id']??null,'Ungültige Ausschreibung.');$source=self::id($_GET['source']??null,'Ungültige Versandbestätigung.');
            $type=$_GET['type']??null;if(!in_array($type,['delivery','submission'],true))throw new \InvalidArgumentException('Ungültige Versandbestätigung.');
            $file=(new TenantTenderSubmissionConfirmation(Database::pdo(),dirname(__DIR__,3)))->render($actor,$tenant,$id,$type,$source);
            header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: inline; filename="'.$file['name'].'"'); // Nutzerentscheidung 30.11.2026: im neuen Fenster öffnen, kein Downloadheader('Content-Length: '.strlen($file['bytes']));
            return $file['bytes'];
        }catch(\Throwable $error){return self::failure($error);}
    }

    /** Download-URL der Versandbestätigung (frisch erzeugt). */
    public static function url(int $tenant,int $tender,string $type,int $source): string
    {
        return '/system/tenders/submission-confirmation?'.http_build_query(['tenant'=>$tenant,'id'=>$tender,'type'=>$type,'source'=>$source]);
    }

    private static function id(mixed $value,string $message): int
    {
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$id)throw new \InvalidArgumentException($message);
        return $id;
    }

    private static function failure(\Throwable $error): string
    {
        $status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));
        if(!$status)throw $error;
        http_response_code($status);header('Content-Type: text/html; charset=utf-8');
        return \e($error->getMessage());
    }
}
