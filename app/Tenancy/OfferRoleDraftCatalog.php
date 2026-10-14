<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Offers action drafts only; not an authorization resolver. */
final class OfferRoleDraftCatalog
{
    public const ACTIONS = OfferActionCatalog::LABELS;
    public const ROLES = [
        'admin'=>'Administrator',
        'sales_internal'=>'Innendienst',
        'sales_external'=>'Kundenbetreuer',
        'viewer'=>'Lesender Zugriff',
        'disponent'=>'Disponent',
    ];
    public static function proposed(string $role): array
    {
        $allowed = [
            'admin'=>['view','create','edit','link.send','pdf.send','customer_link.open','pdf.open','pdf.download','comments.view','comment.create','internal.send','version.create','duplicate','trash.move','trash.view','trash.restore','status.change','approval.view','approval.request','approval.approve','approval.reject','sent_edit.unlock','operational_data.edit','notes.create','customer_note.view','documents.view','documents.download','documents.remove','source_mail.attach','download_log.view','archives.view','archives.download','logistics.reuse','sales_defaults.apply','cooperation.create','cooperation.open','cooperation.delete','analytics.view','analytics.export'],
            'sales_internal'=>['view','create','edit','link.send','pdf.send','customer_link.open','pdf.open','pdf.download','comments.view','comment.create','internal.send','version.create','duplicate','trash.move','trash.view','status.change','approval.view','approval.request','approval.approve','approval.reject','operational_data.edit','notes.create','customer_note.view','documents.view','documents.download','documents.remove','source_mail.attach','download_log.view','archives.view','archives.download','logistics.reuse','cooperation.create','cooperation.open','analytics.view'],
            'sales_external'=>['view','create','edit','link.send','pdf.send','customer_link.open','pdf.open','pdf.download','comments.view','comment.create','internal.send','version.create','duplicate','status.change','approval.view','approval.request','approval.approve','approval.reject','operational_data.edit','notes.create','customer_note.view','documents.view','documents.download','source_mail.attach','download_log.view','archives.view','archives.download','logistics.reuse','cooperation.open'],
            'viewer'=>['view','pdf.open','comments.view','documents.view','cooperation.open'],
            'disponent'=>['view','edit','pdf.open','comments.view','comment.create','internal.send'],
        ];
        $result=[];
        foreach(self::ACTIONS as $key=>$label) {
            $result[$key]=array_key_exists($role,$allowed)?(in_array($key,$allowed[$role],true)?'allow':'deny'):'open';
        }
        return $result;
    }
}
