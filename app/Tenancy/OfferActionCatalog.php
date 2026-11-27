<?php
declare(strict_types=1);
namespace App\Tenancy;
use InvalidArgumentException;

/** Canonical action identities and minimum data level; object/workflow gates are additional. */
final class OfferActionCatalog
{
    public const LABELS = [
        'view'=>'Angebotsliste / Angebot ansehen',
        'create'=>'Angebot neu anlegen',
        'edit'=>'Angebot bearbeiten',
        'link.send'=>'Link an Kunden senden',
        'pdf.send'=>'PDF an Kunden senden',
        'customer_link.open'=>'Kundenlink öffnen / offenlegen',
        'pdf.open'=>'PDF öffnen',
        'pdf.download'=>'PDF herunterladen',
        'comments.view'=>'Kommentare lesen',
        'comment.create'=>'Kommentar schreiben',
        'internal.send'=>'Intern senden',
        'version.create'=>'Neue Version anlegen',
        'duplicate'=>'Duplizieren',
        'trash.move'=>'In den Papierkorb legen',
        'trash.view'=>'Papierkorb ansehen',
        'trash.restore'=>'Aus Papierkorb wiederherstellen',
        'status.change'=>'Status ändern',
        'approval.view'=>'Freigabeübersicht öffnen',
        'approval.request'=>'Freigabe anfordern',
        'approval.approve'=>'Freigeben',
        'approval.reject'=>'Freigabe ablehnen',
        'sent_edit.unlock'=>'Versendetes Angebot entsperren',
        'operational_data.edit'=>'Operative Daten / Auftragsnummer ändern',
        'notes.create'=>'Interne Notiz schreiben',
        'customer_note.view'=>'Interne Kundennotiz öffnen',
        'documents.view'=>'Dokumente anzeigen',
        'documents.download'=>'Verknüpfte Dokumente herunterladen',
        'documents.remove'=>'Verknüpftes Dokument entfernen',
        'source_mail.attach'=>'Ursprungsmail zuordnen',
        'download_log.view'=>'Download-Protokoll ansehen',
        'archives.view'=>'PDF-Originalstände anzeigen',
        'archives.download'=>'PDF-Originalstand herunterladen',
        'logistics.reuse'=>'Logistik aus anderem Angebot übernehmen',
        'sales_defaults.apply'=>'Standard-Kundenbetreuer gesammelt zuordnen',
        'cooperation.create'=>'Kooperationsvereinbarung erstellen',
        'cooperation.open'=>'Kooperationsvereinbarung öffnen',
        'cooperation.delete'=>'Kooperationsvereinbarung löschen',
        'analytics.view'=>'Auswertungen ansehen',
        'analytics.export'=>'Auswertungen exportieren',
    ];
    private const READ_ACTIONS = ['view','customer_link.open','pdf.open','pdf.download','comments.view','trash.view','approval.view','customer_note.view','documents.view','documents.download','download_log.view','archives.view','archives.download','cooperation.open','analytics.view','analytics.export'];
    public static function requiredLevel(string $action): AccessLevel
    {
        $prefix='action.offers.';
        if(!str_starts_with($action,$prefix))throw new InvalidArgumentException('Unbekanntes Angebotsrecht.');
        $key=substr($action,strlen($prefix));
        // Document grants use a separate catalogue; do not expand the confirmed 39-action role standard.
        if(!array_key_exists($key,self::LABELS)) {
            if(str_starts_with($key,'documents.'))return TenantOfferCustomerDocumentActionCatalog::requiredLevel($action);
            if(str_starts_with($key,'price_requests.'))return TenantOfferPriceRequestActionCatalog::requiredLevel($action);
            if(str_starts_with($key,'sales_potential.'))return TenantOfferSalesPotentialActionCatalog::requiredLevel($action);
            throw new InvalidArgumentException('Unbekanntes Angebotsrecht.');
        }
        return in_array($key,self::READ_ACTIONS,true)?AccessLevel::Read:AccessLevel::Write;
    }
}
