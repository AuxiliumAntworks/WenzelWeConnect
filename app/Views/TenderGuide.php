<?php
declare(strict_types=1);
namespace App\Views;

/** Presentation only: navigation never completes a step or relaxes a write guard. */
final class TenderGuide
{
    public static function overviewSelected(array $query): bool
    {
        if(in_array($query['tab']??'', ['overview','notes','reminder','activity'],true))return true;
        if(isset($query['reminder_saved'])||isset($query['reminder_deleted']))return true;
        return !isset($query['step']) && !in_array($query['tab']??'', ['chats','documents'],true);
    }
    public static function selectedStep(array $query): int
    {
        $step=filter_var($query['step']??null,FILTER_VALIDATE_INT);
        if($step!==false&&$step>=1&&$step<=7)return $step;
        if(($query['tab']??'')==='chats')return 3;
        return 1;
    }
    public static function build(array $detail, ?array $workflow, bool $originalsRequired = true): array
    {
        $groups=['original'=>0,'working'=>0,'final'=>0];
        foreach($detail['documents']??[] as $document){
            $group=$document['document_group']??'';
            if(isset($groups[$group])&&empty($document['successor_id']))$groups[$group]++;
        }
        $hasResultText=!empty($workflow['has_result_text']);
        $hasResults=$groups['final']>0||$hasResultText;
        $stopped=($detail['t']['status_code']??$detail['row']['status_code']??'')==='not_offered';
        $readable=!empty($detail['canDocuments']);
        $requestsAvailable=$readable&&(!$originalsRequired||\App\Tenancy\TenantTenderRequests::hasOriginalDocuments($detail['documents']??[]));
        $round=$workflow['round_status']??null;
        $contentBlockers=$readable?($workflow['document_content']['blockers']??[]):[];
        $resolved=!$stopped&&!$contentBlockers&&in_array($round,['approved','prepared'],true);
        $submitted=!empty($workflow['submitted']);
        $open=(int)($detail['counts']['open_requests']??0);
        $requests=(int)($detail['counts']['requests']??0);
        $approval=match($round){'stopped'=>'Neue Entscheidung erforderlich','approved'=>'Freigegeben','prepared'=>'Ohne Freigabe bestätigt','pending'=>'Entscheidung ausstehend','rejected'=>'Abgelehnt','withdrawn'=>'Zur Bearbeitung geöffnet',default=>!empty($workflow['legacy'])?'Altstatus – ungeklärt':'Offen'};
        $steps=[
            1=>['title'=>'Erfassung','heading'=>'Ausschreibung erfassen','status'=>'Erfasst','hint'=>'Als Nächstes: Originalunterlagen des Kunden in Schritt 2 erfassen.'],
            2=>['title'=>'Originale','heading'=>'Originaldokumente','status'=>$groups['original']?$groups['original'].' Dokument(e)':'Noch keine Dokumente','hint'=>$groups['original']?'Originalunterlagen vorhanden. Preisanfragen in Schritt 3 sind optional.':'Für die Schritte 3 bis 7 zuerst mindestens ein Originaldokument hochladen.'],
            3=>['title'=>'Preisanfragen','heading'=>'Preisanfragen an Disponenten','status'=>$open?$open.' offen':($requests?'Abgeschlossen':'Optional'),'hint'=>$open?$open.' Preisanfrage(n) noch offen. Vor der Freigabe müssen gestartete Anfragen geklärt sein.':'Keine offenen Preisanfragen laut Übersicht. Bearbeitete Unterlagen in Schritt 4 sind optional.'],
            4=>['title'=>'Bearbeitung','heading'=>'Bearbeitete Dokumente','status'=>$groups['working']?$groups['working'].' Dokument(e) · optional':'Optional','hint'=>'Zwischenstände sind optional. Für die Freigabeentscheidung werden Ergebnisdokumente oder ein Ergebnistext in Schritt 5 benötigt.'],
            5=>['title'=>'Ergebnisse','heading'=>'Ergebnisdokumente','status'=>$groups['final']?$groups['final'].' Dokument(e)':'Ergebnisdokumente fehlen','hint'=>!$groups['final']?'Für Schritt 6 ein Ergebnisdokument hochladen oder einen Ergebnistext speichern.':($open?'Ergebnisdokumente vorhanden. Vor der Freigabe noch offene Preisanfragen in Schritt 3 klären.':'Ergebnisdokumente vorhanden. In Schritt 6 werden die Voraussetzungen geprüft und die Freigabe entschieden.')],
            6=>['title'=>'Freigabe','heading'=>'Freigabe der Ausschreibung','status'=>$approval,'hint'=>$resolved?'Die Freigabe ist geklärt. Abgabe und Versand stehen in Schritt 7.':($round==='pending'?'Die interne Freigabeentscheidung steht noch aus. Versand und Abgabe bleiben gesperrt.':(!$groups['final']?'Ergebnisdokumente in Schritt 5 fehlen. Danach Freigabe anfordern oder ausdrücklich „Keine Freigabe nötig“ bestätigen.':($open?'Offene Preisanfragen in Schritt 3 klären. Danach Freigabe anfordern oder ausdrücklich „Keine Freigabe nötig“ bestätigen.':'Für Schritt 7 fehlt eine Freigabe oder die ausdrückliche Bestätigung „Keine Freigabe nötig“.')))],
            7=>['title'=>'Abgabe','heading'=>'Dokumente absenden oder im Portal hochladen','status'=>$submitted?'Abgabe dokumentiert':($resolved?'Abgabe ausstehend':'Freigabe fehlt'),'hint'=>$submitted?'Abgabe dokumentiert.':($resolved?'Noch kein Abgabenachweis. Ein bestätigter E-Mail-Versand dokumentiert die Abgabe automatisch; bei Portalabgabe den tatsächlichen Nachweis erfassen.':'Zuerst die Freigabe in Schritt 6 klären. Eine Vorauswahl allein ist keine Bestätigung.')],
        ];
        if($hasResultText&&!$groups['final']){
            $steps[5]['status']='Ergebnistext erfasst';
            $steps[5]['hint']='Ergebnistext vorhanden. In Schritt 6 die Voraussetzungen prüfen und die Freigabe entscheiden.';
            if(!$resolved&&$round!=='pending')$steps[6]['hint']=$open?'Offene Preisanfragen in Schritt 3 klären.':'Freigabe anfordern oder ausdrücklich „Keine Freigabe nötig“ bestätigen.';
        }
        if(!$originalsRequired&&!$groups['original'])$steps[2]['hint']='Originalunterlagen sind für diesen Benutzer optional. Preisanfragen in Schritt 3 sind optional.';
        if(!$hasResults)foreach([6,7] as $number){
            $steps[$number]['disabled']=true;
            $steps[$number]['status']='Ergebnisdokumente fehlen';
            $steps[$number]['hint']='Bitte zuerst unter „5. Ergebnisse“ ein Ergebnisdokument hochladen oder einen Ergebnistext speichern.';
        }
        elseif(!$resolved)$steps[7]['disabled']=true;
        if($contentBlockers){
            $steps[5]['status']='Dateiinhalte prüfen';$steps[5]['hint']=implode(' ',$contentBlockers);
            foreach([6,7] as $number){$steps[$number]['disabled']=true;$steps[$number]['status']='Dateiinhalte prüfen';$steps[$number]['hint']=implode(' ',$contentBlockers);}
        }
        if(!$requestsAvailable)foreach(range(3,7) as $number){$steps[$number]['status']='Originaldokumente fehlen';$steps[$number]['hint']=\App\Tenancy\TenantTenderRequests::ORIGINALS_REQUIRED;$steps[$number]['disabled']=true;}
        if($stopped)foreach($steps as &$step){$step['status']='Teilnahme beendet';$step['hint']='Status: Nicht angeboten. Zur Wiederaufnahme in Schritt 1 den Status „Entwurf“ wählen und begründen. Bisherige Unterlagen und Nachweise bleiben erhalten; geschlossene Vorgänge werden nicht reaktiviert.';}unset($step);
        if(!$readable)foreach($steps as $number=>&$step)if($number>1){$step['status']='Kein Dokumentrecht';$step['hint']='Für diesen Bereich fehlt das Dokumentleserecht für diese Ausschreibung.';}unset($step);
        // Positive navigation colour reflects existing evidence only; it grants no access.
        foreach([5=>$hasResults,6=>$resolved,7=>$submitted] as $number=>$complete){
            $steps[$number]['complete']=$complete&&$readable&&!$stopped&&!$contentBlockers&&empty($steps[$number]['disabled']);
        }
        return ['contentBlockers'=>$contentBlockers,'contentDuplicates'=>$readable?($workflow['document_content']['duplicates']??[]):[],'requestsAvailable'=>$requestsAvailable,'stopped'=>$stopped,'steps'=>$steps,'resolved'=>$resolved,'submitted'=>$submitted];
    }
    public static function returnUrl(string $url,array $query): string
    {
        $step=filter_var($query['guide']??null,FILTER_VALIDATE_INT);
        if(!$step||$step<1||$step>7)return $url;
        $path=parse_url($url,PHP_URL_PATH);
        if(!in_array($path,['/system/tenders/documents','/system/tenders/approval-workflow','/system/tenders/requests','/system/tenders/delivery','/system/tenders/public-links'],true))return $url;
        parse_str(parse_url($url,PHP_URL_QUERY)??'',$params);
        return '/system/tenders/show?'.http_build_query($params+['step'=>$step]);
    }
}
