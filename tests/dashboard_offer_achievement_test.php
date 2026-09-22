<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static bool $allowed=true; public static function can(string $permission): bool { return self::$allowed && $permission==='offers.view'; } }
}
namespace App\Tenancy {
    final class OfferReadMode { public static bool $enabled=false; public static function enabled(): bool { return self::$enabled; } }
}
namespace {
require __DIR__.'/../app/bootstrap.php';
use App\Services\DashboardOfferAchievementService as Highlights;
function check(bool $ok,string $message):void { if(!$ok) throw new RuntimeException($message); }
$now=new DateTimeImmutable('2026-09-22 09:00:00');
check(Highlights::evaluate('sent',['2026-09-21'=>12],$now)===null,'No invented record for new users');
$record=Highlights::evaluate('sent',['2026-08-01'=>11,'2026-09-21'=>12],$now);
check($record['record'] && $record['count']===12,'New all-history daily record');
$days=['2026-08-01'=>30,'2026-09-21'=>3];
for($i=1;$i<=28;$i++) $days[$now->modify('-'.($i+1).' days')->format('Y-m-d')]=2;
$above=Highlights::evaluate('accepted',$days,$now);
check(!$above['record'] && str_contains($above['comparison'],'2,0'),'28 calendar days excludes yesterday');
$days['2026-09-21']=2;check(Highlights::evaluate('sent',$days,$now)===null,'Equal average suppressed');
$days['2026-09-21']=0;check(Highlights::evaluate('sent',$days,$now)===null,'Zero never celebrated');
$pdo=new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,created_by INTEGER,status TEXT,sent_at TEXT,accepted_at TEXT,customer_response_at TEXT)');
$insert=$pdo->prepare('INSERT INTO offers VALUES(?,?,?,?,?,?)');
$insert->execute([1,7,'accepted','2026-08-01 12:00:00','2026-08-01 12:00:00',null]);
$insert->execute([2,7,'accepted','2026-09-21 00:00:00','2026-09-21 01:00:00',null]);
$insert->execute([3,7,'accepted','2026-09-21 23:59:59',null,'2026-09-21 23:59:59']);
$insert->execute([4,8,'accepted','2026-09-21 12:00:00','2026-09-21 12:00:00',null]);
$insert->execute([5,7,'accepted','2026-09-22 00:00:00','2026-09-22 00:00:00',null]);
$insert->execute([6,7,'draft',null,null,null]);
$result=Highlights::load($pdo,['id'=>7],$now);
check(count($result)===1 && $result[0]['metric']==='accepted' && $result[0]['count']===2,'Only acceptance highlights remain; own completed-day offers and acceptance fallback');
check(Highlights::load($pdo,['id'=>0],$now)===[],'No anonymous metrics');
App\Auth\Auth::$allowed=false;check(Highlights::load($pdo,['id'=>7],$now)===[],'No metrics without offer permission');
App\Auth\Auth::$allowed=true;App\Tenancy\OfferReadMode::$enabled=true;
check(Highlights::load($pdo,['id'=>7],$now)===[],'No global data in tenant pilot');
$offerAchievements=$result;
ob_start();require __DIR__.'/../app/Views/dashboard/offer-achievements.php';$html=ob_get_clean();
check(str_contains($html,'Deine Angebotserfolge') && str_contains($html,'gestern wurden 2 deiner Angebote'),'Rendered achievements');
check(!str_contains($html,'Versendete Angebote') && str_contains($html,'Angenommene Angebote'),'Sent offer card stays hidden while acceptance card remains');
echo "Dashboard offer achievement tests passed.\n";
}
