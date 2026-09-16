<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static function requirePermission(string $permission): void {if($permission!=='offers.view')throw new \RuntimeException('Unexpected permission');} }
}
namespace App\Services {
    final class OfferPdfAttachmentService {
        public static function create(\PDO $pdo,?int $actorId,int $offerId): array {
            \mailSame(21,$offerId,'HTTP forwards offer ID');
            return [[], 'Größe.pdf','%PDF-controlled'];
        }
    }
}
namespace {
    require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
    function require_login(): void {}
    require_once __DIR__.'/support/offer_module_access_stub.php';
function require_offers_ready(): void {}
    $mode=$argv[1]??'';
    if($mode!=='') {
        $pdo=domainFixture();$_GET=['id'=>21,'token'=>App\Services\OfferPortalTokenService::token($pdo,21)];
        $_SERVER=['REQUEST_METHOD'=>'GET','REMOTE_ADDR'=>'192.0.2.1'];
        register_shutdown_function(static function() use($pdo,$mode): void {
            $status=$pdo->query('SELECT status FROM offers WHERE id=21')->fetchColumn();
            mailSame($mode==='admin'?'sent':'downloaded',$status,'HTTP download updates correct PDO connection');
        });
        if($mode==='admin'){(new App\Http\Controller\OfferController())->pdfDownload();}
        else{(new App\Http\Controller\PublicOfferAssetController())->download();}
        exit;
    }
    foreach(['admin','public'] as $mode) {
        $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
        mailSame(0,$code,'Download child succeeds: '.$err);
        mailSame('%PDF-controlled',$out,'HTTP streams unmodified bytes: '.$mode.' '.$err);
    }
    echo "portal download HTTP test passed\n";
}
