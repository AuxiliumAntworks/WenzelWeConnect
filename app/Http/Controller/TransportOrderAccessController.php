<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Security\Csrf;
use App\Services\TransportOrderAccessManagement;

final class TransportOrderAccessController
{
    public function change(): void
    {
        Auth::requireLogin();Auth::requirePermission('customers.edit');Csrf::verifyRequest();
        $id=max(0,(int)($_POST['customer_id']??0));
        $action=is_string($_POST['action']??null)?$_POST['action']:'';
        try {
            if ($action==='configure') {
                TransportOrderAccessManagement::configureForm(Database::pdo(),$id,is_string($_POST['version']??null)?$_POST['version']:'',$_POST['document_order_internal_to']??'',$_POST['document_order_booking_link_id']??'');
            } else {
                TransportOrderAccessManagement::change(Database::pdo(),$id,$action,is_string($_POST['version']??null)?$_POST['version']:'');
            }
            $_SESSION['document_access_result']=['customer'=>$id,'ok'=>true,'message'=>$action==='configure'?'Formulareinstellungen wurden gespeichert.':'Dokument-Bestellzugang wurde gespeichert.'];
        } catch (\DomainException|\InvalidArgumentException $e) {
            $_SESSION['document_access_result']=['customer'=>$id,'ok'=>false,'message'=>$e->getMessage()];
            if ($action==='configure' && is_string($_POST['document_order_internal_to']??null)) $_SESSION['document_access_result']['recipient_input']=$_POST['document_order_internal_to'];
            if ($action==='configure' && $e->getCode()===409 && is_string($_POST['version']??null)) $_SESSION['document_access_result']['version_input']=$_POST['version'];
        } catch (\Throwable $e) {
            error_log('Document order access change failed: '.get_class($e));
            $_SESSION['document_access_result']=['customer'=>$id,'ok'=>false,'message'=>'Der Dokument-Bestellzugang konnte nicht gespeichert werden. Es wurde kein Zugang geändert.'];
        }
        header('Location: /system/customers/edit?id='.$id.'&document_access_result=1#customer-document-order-access',true,303);
    }
}
