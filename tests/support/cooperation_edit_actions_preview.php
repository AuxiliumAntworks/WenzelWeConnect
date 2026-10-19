<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {
 public static function can(string $right):bool{return !isset($_GET['readonly']);}
 public static function isViewAsActive():bool{return isset($_GET['view_as']);}
 public static function isImpersonating():bool{return false;}
}}
namespace {
use App\Auth\Auth;
ob_start();require __DIR__.'/cooperation_edit_preview.php';ob_end_clean();
page_back_action('/system/offers/','Zurück zur Übersicht');page_start('Angebot AN26-00020','Synthetisches Angebot');
$o=['id'=>12];$cooperationAgreementNumber='WEL-KV26-00004';$cooperationAgreementId=4;
$offerCanCreateCooperation=true;$offerCanDeleteCooperation=Auth::can('offers.edit');
$offerDocumentCount=2;$offerPublicPdfAccessCount=0;$offerPdfArchiveCount=2;
$canOfferAction=static fn(string $action):bool=>$action!=='cooperation.create'||!isset($_GET['readonly']);
$source=file_get_contents(dirname(__DIR__,2).'/app/Views/offers/show.php');
if(isset($_GET['baseline']))$source=file_get_contents(__DIR__.'/cooperation_edit_actions_baseline.txt');
$start=strpos($source,"    echo '<div class=\"w-offer-action-cluster\"><div class=\"w-offer-action-cluster__title\"><span uk-icon=\"folder\"");
$end=strpos($source,"    echo '<div class=\"w-offer-communication-column\">';",$start);
if($start===false||$end===false)throw new RuntimeException('Document action anchors changed');
echo '<section class="w-offer-action-surface tone-success uk-margin-bottom">';eval('use App\\Auth\\Auth;'.substr($source,$start,$end-$start));echo '</section>';page_end();
}
