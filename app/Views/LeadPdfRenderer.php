<?php
declare(strict_types=1);

namespace App\Views;

final class LeadPdfRenderer
{
    /** @return array{0:string,1:string} CSS and report HTML. */
    public static function render(array $lead, array $entries, array $entryComments, array $documents, array $attendees, array $statusLabels, string $fontFamily, float $fontSizeBase, array $editorOptions, ?array $potential = null, array $layout = []): array
    {
        $css='body{font-family:'.htmlspecialchars($fontFamily).',Arial,sans-serif;color:#111429;font-size:'.$fontSizeBase.'pt}h1{font-size:22pt;margin:0 0 2mm}h2{font-size:14pt;border-bottom:2px solid #82BC21;padding-bottom:2mm;margin-top:6mm;page-break-after:avoid}.meta{color:#667085}.grid{width:100%;border-collapse:collapse;table-layout:fixed}.grid td{padding:1.25mm 1.6mm;border-bottom:1px solid #e5e7eb;vertical-align:top;line-height:1.25}.grid .grid-label{width:16%;font-size:8.5pt;font-weight:600;color:#667085;background:#f8fafc}.grid .grid-value{width:34%;font-weight:500}.grid .grid-wide{width:auto}.teams-meeting-link{color:#365314;text-decoration:underline}.attendee-table{width:100%;border-collapse:collapse}.attendee-table th{font-size:8.5pt;text-align:left;color:#667085;padding:1.8mm 2mm;border-bottom:1px solid #d0d5dd}.attendee-table td{padding:2mm;border-bottom:1px solid #e5e7eb;vertical-align:top}.attendee-name{font-weight:600}.attendee-email{font-size:8.5pt;color:#667085}.entry{margin:0 0 5mm;padding:2mm 0 3.5mm;border-bottom:1px solid #e5e7eb;background:transparent}.entry-meta{font-size:8.5pt;color:#667085;margin-bottom:1.5mm}.entry-result-wrap{margin:4.5mm 0 0;padding:0;page-break-before:avoid}.entry-result-table{width:100%;border-collapse:collapse;background:#f6faef;border-top:1px solid #82BC21;border-bottom:1px solid #dfe9d0}.entry-result-table td{padding:2mm 2.4mm;vertical-align:middle}.entry-result-label{width:24mm;font-size:7.8pt;font-weight:700;letter-spacing:.45px;text-transform:uppercase;color:#5f6f46;white-space:nowrap}.entry-result-value{font-size:10.2pt;font-weight:700;color:#244000;line-height:1.25}.entry-followup{font-size:8.5pt;color:#667085;margin:0 0 1.5mm}.entry-content{line-height:1.35}.entry-content p{margin:0 0 1.8mm}.entry-content p:last-child{margin-bottom:0}.entry-content h2,.entry-content h3,.entry-content h4{border:0;padding:0;margin:2.5mm 0 1.2mm;font-size:11pt}.entry-content ol{margin:1.5mm 0 2mm 5mm;padding-left:4mm}.entry-content li{margin:0 0 1mm}.entry-content .w-icon-list{margin:1mm 0 2mm!important}.entry-comments{margin:3mm 0 0;padding:2mm 2.4mm;background:#f8fafc;border-left:2px solid #d0d5dd}.entry-comments-title{font-size:8pt;font-weight:700;text-transform:uppercase;letter-spacing:.35px;color:#667085;margin:0 0 1.5mm}.entry-comment{font-size:8.8pt;line-height:1.32;margin:0 0 1.8mm}.entry-comment:last-child{margin-bottom:0}.entry-comment-meta{font-size:7.8pt;color:#667085;margin-bottom:.6mm}.doc{padding:2mm 0;border-bottom:1px solid #e5e7eb}';
        $css.='.report-head{width:100%;border-collapse:collapse;table-layout:fixed}.report-head td{padding:0;vertical-align:top}.report-title{width:72%;padding-right:5mm!important}.report-subject{font-size:12pt;color:#667085}.report-status{width:28%;text-align:right}.report-status-label{font-size:8pt;color:#667085}.report-status-value{font-size:11pt;font-weight:bold;color:#365314}.first-section{margin-top:4mm}';
        $layout=\App\Services\LeadPdfDesignService::normalize($layout);
        $css.='h1{font-size:'.$layout['title_size_pt'].'pt}h2{font-size:'.$layout['section_size_pt'].'pt;margin-top:'.$layout['section_gap_mm'].'mm}.report-subject{font-size:'.$layout['subject_size_pt'].'pt}.report-status-value{font-size:'.$layout['status_size_pt'].'pt}.first-section{margin-top:'.$layout['first_section_gap_mm'].'mm}.grid td,.attendee-table td{padding-top:'.$layout['row_padding_mm'].'mm;padding-bottom:'.$layout['row_padding_mm'].'mm}';
        $html='<table class="report-head"><tr><td class="report-title"><h1>Leadbericht</h1><div class="report-subject">'.e($lead['subject']).'</div></td><td class="report-status"><div class="report-status-label">Status</div><div class="report-status-value">'.e(\App\Services\LeadCatalogService::label($statusLabels,(string)$lead['status_code'])).'</div></td></tr></table><h2 class="first-section">Stammdaten</h2><table class="grid">';
        $teamsJoinUrl=trim((string)($lead['teams_join_url']??''));
        $teamsValue=$teamsJoinUrl!=='' ? 'Teams Besprechung' : (!empty($lead['is_teams_meeting']) ? 'Wird automatisch erstellt' : '—');
        $masterRows=[
            [['Unternehmen',$lead['customer_name']],['Ansprechpartner',$lead['contact_name']?:'—']],
            [['Leadart',\App\Services\LeadCatalogService::typeLabel((string)$lead['lead_type_code'])],['Wiedervorlage',!empty($lead['follow_up_at'])?date('d.m.Y H:i',strtotime($lead['follow_up_at'])):'—']],
            [['Verantwortlich',$lead['user_name']?:'—'],['Angebot',$lead['offer_number']?:'—']],
            [['Beginn',$lead['start_at']?date('d.m.Y H:i',strtotime($lead['start_at'])):'—'],['Ende',$lead['end_at']?date('d.m.Y H:i',strtotime($lead['end_at'])):'—']],
            [['Ort',(($lead['lead_type_code']??'')==='appointment' ? (($lead['location']??'') ?: '—') : '—')],['Teams',$teamsValue]],
        ];
        foreach($masterRows as $pair){
            $firstValue=e((string)$pair[0][1]);
            $secondValue=(string)$pair[1][0]==='Teams' && $teamsJoinUrl!==''
                ? '<a class="teams-meeting-link" href="'.e($teamsJoinUrl).'">Teams Besprechung</a>'
                : e((string)$pair[1][1]);
            $html.='<tr><td class="grid-label">'.e($pair[0][0]).'</td><td class="grid-value">'.$firstValue.'</td><td class="grid-label">'.e($pair[1][0]).'</td><td class="grid-value">'.$secondValue.'</td></tr>';
        }
        $html.='</table>';
        if ($potential !== null) {
            $html.='<h2 style="page-break-after:avoid">Potential</h2><table class="grid">'
                .'<tr><td class="grid-label" style="width:32%">Erwarteter Umsatz im Zeitraum</td><td class="grid-value grid-wide">'.e($potential['revenue']).'</td></tr>'
                .'<tr><td class="grid-label" style="width:32%">Art der Angebote</td><td class="grid-value grid-wide">'.e($potential['types']).'</td></tr></table>';
        }
        $participants=\App\Services\LeadReportOptionsService::participants($lead,$attendees);
        if(count($participants)>1){
            $typeLabels=['internal'=>'Interner Benutzer','customer_contact'=>'Kundenkontakt','external'=>'Extern','organizer'=>'Einladender'];
            $responseLabels=['accepted'=>'Zugesagt','declined'=>'Abgesagt','tentativelyAccepted'=>'Vorläufig','tentative'=>'Vorläufig','none'=>'Offen','notResponded'=>'Offen','organizer'=>'Organisator'];
            $html.='<h2>Teilnehmer</h2><table class="attendee-table"><thead><tr><th>Name / E-Mail</th><th>Typ</th><th>Status</th></tr></thead><tbody>';
            foreach($participants as $attendee){
                $name=trim((string)($attendee['display_name']??''));
                $email=trim((string)($attendee['email']??''));
                $type=(string)($attendee['attendee_type']??'external');
                $status=(string)($attendee['response_status']??'');
                $display=$name!==''?'<div class="attendee-name">'.e($name).'</div>':'';
                if($email!==''){$display.='<div class="attendee-email">'.e($email).'</div>';}
                if($display===''){$display='—';}
                $html.='<tr><td>'.$display.'</td><td>'.e($typeLabels[$type]??ucfirst(str_replace('_',' ',$type))).'</td><td>'.e($status!==''?($responseLabels[$status]??ucfirst($status)):'Offen').'</td></tr>';
            }
            $html.='</tbody></table>';
            if(!empty($lead['pdf_page_break_after_attendees'])){$html.='<pagebreak />';}
        }
        $description=trim(\App\Services\LeadContentService::text($lead['description']??''));
        if($description!==''){$html.='<h2>Lead-Inhalte</h2><p><strong>Inhalt</strong><br>'.nl2br(e($description)).'</p>';}
        if($entries){$html.='<h2 style="page-break-after:avoid">Bearbeitungsverlauf</h2>';foreach($entries as $entry){$entryHtml=editorjs_html((string)($entry['entry_text']??''), $editorOptions);if($entryHtml===''){$entryHtml='<span class="meta">Kein Inhalt</span>';}$commentsHtml='';foreach(($entryComments[(int)$entry['id']]??[]) as $commentRow){$commentsHtml.='<div class="entry-comment"><div class="entry-comment-meta">'.e($commentRow['user_name']?:'System').' · '.e(date('d.m.Y H:i',strtotime((string)$commentRow['created_at']))).'</div><div>'.nl2br(e((string)$commentRow['comment_text'])).'</div></div>';}$html.='<div class="entry"><div class="entry-meta">'.e($entry['user_name']?:'System').' · '.e(date('d.m.Y H:i',strtotime($entry['created_at']))).'</div>'.(!empty($entry['follow_up_at'])?'<div class="entry-followup">Wiedervorlage: '.e(date('d.m.Y H:i',strtotime((string)$entry['follow_up_at']))).'</div>':'').'<div class="entry-content">'.$entryHtml.'</div>'.(!empty($entry['result_code'])?'<div class="entry-result-wrap"><table class="entry-result-table"><tr><td class="entry-result-label">Ergebnis</td><td class="entry-result-value">'.e(\App\Services\LeadCatalogService::resultLabel((string)$entry['result_code'])).'</td></tr></table></div>':'').($commentsHtml!==''?'<div class="entry-comments"><div class="entry-comments-title">Kommentare</div>'.$commentsHtml.'</div>':'').'</div>';}}else{$html.='<h2>Bearbeitungsverlauf</h2><p class="meta">Keine Verlaufseinträge vorhanden.</p>';}
        if ($documents) {
            $html.='<h2>Dokumente</h2>';
            foreach ($documents as $doc) {
                $html.='<div class="doc"><strong>'.e($doc['original_name']).'</strong><br><span class="meta">'.e(number_format(((int)$doc['file_size'])/1024,1,',','.')).' KB · '.e(date('d.m.Y H:i',strtotime($doc['created_at']))).'</span></div>';
            }
        }
        return [$css, $html];
    }

    public static function footer(string $createdAt,string $author='Wenzel WeConnect / WeLead'): string
    {
        return '<div style="font-size:8pt;color:#667085;text-align:left">Bericht erstellt am '.e($createdAt).' · '.e($author).'</div>';
    }
}
