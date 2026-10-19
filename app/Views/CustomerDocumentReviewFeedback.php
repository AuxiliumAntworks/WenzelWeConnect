<?php
declare(strict_types=1);
namespace App\Views;

/** Presentation of a verified durable receipt; never accepts query-string success/error claims. */
final class CustomerDocumentReviewFeedback
{
    public static function message(array $receipt): array
    {
        $state=$receipt['state'];$counts=$receipt['counts'];$total=$receipt['expected'];
        $prefix='Die Prüfanforderung wurde gespeichert. ';
        if (!$receipt['current']) $prefix='Diese Rückmeldung betrifft eine frühere Prüfanforderung. ';
        if ($state==='unavailable') return ['status'=>'warning','title'=>'Prüferbenachrichtigung prüfen',
            'message'=>$prefix.'Der Versandnachweis ist nicht vollständig verfügbar. Ein erfolgreicher Versand kann nicht bestätigt werden. Bitte durch die Administration prüfen lassen.'];
        $parts=[$counts['sent'].' von '.$total.' Benachrichtigungen versendet'];
        foreach (['pending'=>'ausstehend','failed'=>'nicht versendet','skipped'=>'übersprungen'] as $key=>$label) if ($counts[$key]) $parts[]=$counts[$key].' '.$label;
        $uncertain=$counts['sending']+$counts['uncertain'];if ($uncertain) $parts[]=$uncertain.' in Bearbeitung oder ungeklärt';
        $message=$prefix.implode('; ',$parts).'.';
        if ($state==='uncertain') $message.=' Begonnene Versandversuche werden nicht automatisch wiederholt. Bitte den Versand durch die Administration prüfen lassen.';
        elseif ($state==='failed') $message.=' Bitte die nicht versendeten Benachrichtigungen durch die Administration prüfen lassen.';
        elseif ($state==='pending') $message.=' Die Prüferbenachrichtigung ist noch nicht abgeschlossen.';
        if (($receipt['skipped_reasons']['invalid_email']??0)>0) $message.=' Mindestens eine E-Mail-Adresse ist ungültig oder fehlt.';
        if (($receipt['skipped_reasons']['access_revoked']??0)>0) $message.=' Mindestens ein Prüfer hat keinen aktuellen Angebotszugriff mehr.';
        if (($receipt['skipped_reasons']['review_finished']??0)>0) $message.=' Bereits abgeschlossene oder ersetzte Prüfungen werden nicht mehr benachrichtigt.';
        if ($receipt['document_status']!=='internal_review' && $counts['pending']>0) $message.=' Der Prüfprozess ist inzwischen nicht mehr offen.';
        return ['status'=>$state==='sent'?'success':'warning','title'=>$state==='sent'?'Prüfer benachrichtigt':'Prüferbenachrichtigung prüfen','message'=>$message];
    }
}
