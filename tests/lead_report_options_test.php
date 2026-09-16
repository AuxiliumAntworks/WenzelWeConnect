<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\LeadReportOptionsService as Options;
use App\Services\LeadPdfDesignService as Design;
use App\Services\LeadPdfService;
use App\Views\LeadPdfRenderer;

$pdo=domainFixture();
mailCheck(!Options::ready($pdo),'Old schema remains readable');
mailSame(null,Options::fromPost($pdo,[]),'Unrelated forms preserve option');
mailThrows(fn()=>Options::fromPost($pdo,['lead_report_options_present'=>1]),'noch nicht verfügbar');
$pdo->exec(file_get_contents(__DIR__.'/../_database/migrations/327_lead_report_options.sql'));
App\Core\DatabaseSchema::columns($pdo,'leads',true);
mailCheck(Options::ready($pdo),'Migration enables per-lead option');
mailSame(0,(int)$pdo->query('SELECT pdf_page_break_after_attendees FROM leads WHERE id=31')->fetchColumn(),'Existing leads default to continuous flow');
foreach ([['1',true],['0',false],[null,false]] as [$posted,$expected]) {
    $input=['lead_report_options_present'=>'1']; if($posted!==null)$input['pdf_page_break_after_attendees']=$posted;
    $value=Options::fromPost($pdo,$input);mailSame($expected,$value,'Checkbox parsed');
    $pdo->beginTransaction();Options::save($pdo,31,$value);$pdo->commit();
    $record=$pdo->query('SELECT * FROM leads WHERE id=31')->fetch();
    mailSame($expected,Options::formData($pdo,$record)['page_break'],'Checkbox round-trips');
}
foreach ([[], 'yes', 2] as $invalid) mailThrows(fn()=>Options::fromPost($pdo,['lead_report_options_present'=>1,'pdf_page_break_after_attendees'=>$invalid]),'ungültig');
mailThrows(fn()=>Options::save($pdo,31,true),'transaction');
$pdo->beginTransaction();Options::save($pdo,31,true);$pdo->rollBack();
mailSame(0,(int)$pdo->query('SELECT pdf_page_break_after_attendees FROM leads WHERE id=31')->fetchColumn(),'Report option rolls back with lead');
$pdo->beginTransaction();Options::save($pdo,31,true);Options::save($pdo,31,null);$pdo->commit();
mailSame(1,(int)$pdo->query('SELECT pdf_page_break_after_attendees FROM leads WHERE id=31')->fetchColumn(),'Old forms do not clear flag');
mailSame(0,(int)$pdo->query('SELECT pdf_page_break_after_attendees FROM leads WHERE id=32')->fetchColumn(),'Other lead untouched');
$view=new App\Views\ViewRenderer();
$html=$view->render('leads/report-options',['reportOptions'=>['ready'=>true,'page_break'=>true]]);
mailCheck(str_contains($html,' checked')&&str_contains($html,'lead_report_options_present'),'Saved selection shown in form');
mailSame('',trim($view->render('leads/report-options',['reportOptions'=>['ready'=>false]])),'No broken option before migration');
$controller=file_get_contents(__DIR__.'/../app/Http/Controller/LeadController.php');
mailSame(2,substr_count($controller,'LeadReportOptionsService::fromPost($pdo,$_POST)'),'Both save routes parse options');
mailSame(2,substr_count($controller,'LeadReportOptionsService::save($pdo,$leadId,$reportOptions)'),'Both save routes persist options');

$lead=App\Services\LeadDataService::find($pdo,31);
$labels=App\Services\LeadCatalogService::statuses($pdo,false);
$organizer=['attendee_type'=>'internal','reference_id'=>$lead['responsible_user_id'],'display_name'=>$lead['user_name'],'email'=>strtoupper($lead['user_email'])];
$guest=['attendee_type'=>'external','display_name'=>'Änne Beispiel','email'=>'anne@example.test','response_status'=>'accepted'];
mailSame(1,count(Options::participants($lead,[$organizer])),'Organizer counted once, email case ignored');
mailSame(1,count(Options::participants(array_replace($lead,['user_email'=>'']),[$organizer])),'Internal ID deduplicates missing organizer email');
mailSame(2,count(Options::participants($lead,[$organizer,$guest,array_replace($guest,['email'=>'ANNE@example.test'])])),'Guest duplicates collapsed');
mailSame(0,count(Options::participants([],[])),'No unnamed empty row');
mailSame(1,count(Options::participants([],[$guest])),'Single guest without organizer is one person');
$entry=['id'=>1,'user_name'=>'Jörg Beispiel','created_at'=>'2026-09-15 09:30:00','entry_text'=>'Gespräch über regelmäßige Transporte.','result_code'=>''];
$render=static fn(array $people,bool $pageBreak,array $layout=[])=>LeadPdfRenderer::render(array_replace($lead,['pdf_page_break_after_attendees'=>(int)$pageBreak]),[$entry],[],[],$people,$labels,'dejavusans',10,[],null,$layout);
foreach ([[],[$organizer]] as $people) foreach ([false,true] as $flag) {
    [, $html]=$render($people,$flag);
    mailCheck(!str_contains($html,'>Teilnehmer<')&&!str_contains($html,'<pagebreak'),'Single organizer has neither section nor blank page');
}
[, $html]=$render([$guest],true);
mailCheck(strpos($html,'</tbody></table><pagebreak />')!==false,'Optional break is immediately after participants');
mailSame(1,substr_count($html,'<pagebreak />'),'Exactly one explicit break');
mailCheck(str_contains($html,'Änne Beispiel'),'Unicode attendee retained');
[, $continuous]=$render([$guest],false);
mailCheck(!str_contains($continuous,'<pagebreak'),'History flows naturally when option disabled');
mailSame(1,substr_count($continuous,'Müller &amp; Söhne'),'Company appears once in master data, not in subtitle');
mailCheck(str_contains($continuous,'class="report-subject">Rückfrage Größe</div>'),'Lead name directly below headline');
mailCheck(strpos($continuous,'class="report-status"')<strpos($continuous,'>Stammdaten<'),'Lead status is in header');
[, $escaped]=LeadPdfRenderer::render(array_replace($lead,['subject'=>'<script>','status_code'=>'special']),[],[],[],[],['special'=>'<b>Prüfung</b>'],'dejavusans',10,[]);
mailCheck(str_contains($escaped,'&lt;script&gt;')&&str_contains($escaped,'&lt;b&gt;Prüfung&lt;/b&gt;'),'Header data escaped');

$defaults=Design::load($pdo);mailSame(15.0,$defaults['margin_top_mm'],'Higher default start independent of offers');
communicationSetting($pdo,'pdf_margin_top_mm','80');
mailSame(15.0,Design::load($pdo)['margin_top_mm'],'Offer top margin does not affect lead');
Design::save($pdo,['lead_pdf_margin_top_mm'=>'12,5','lead_pdf_title_size_pt'=>'25','lead_pdf_font_family'=>'Helvetica','lead_pdf_section_gap_mm'=>'7']);
$design=Design::load($pdo);mailSame(12.5,$design['margin_top_mm'],'Localized setting saved');mailSame(25.0,$design['title_size_pt'],'Headline size saved');mailSame('Helvetica',$design['font_family'],'Font saved');
Design::save($pdo,[]);mailSame($design,Design::load($pdo),'Old design forms preserve lead settings');
foreach (Design::NUMBERS as $key=>[$label,$min,$max,$default]) {
    mailSame((float)$min,Design::normalize([$key=>-100])[$key],'Minimum enforced '.$key);
    mailSame((float)$max,Design::normalize([$key=>1000])[$key],'Maximum enforced '.$key);
    mailSame((float)$default,Design::normalize([$key=>[]])[$key],'Malformed value uses default '.$key);
}
mailSame('',Design::normalize(['font_family'=>'evil; color:red'])['font_family'],'Font allowlist');
[$css]=$render([$guest],false,$design);
mailCheck(str_contains($css,'h1{font-size:25pt}')&&str_contains($css,'margin-top:7mm'),'Saved design reaches renderer');
$designHtml=$view->render('settings/lead-report-design',['leadReportDesign'=>$design]);
mailSame(count(Design::NUMBERS),substr_count($designHtml,'type="number"'),'All layout controls rendered');
mailCheck(str_contains($designHtml,'value="Helvetica" selected')&&str_contains($designHtml,'value="12.5"'),'Saved layout values shown');

// Real exports: page break placement and header coordinates are checked using PDF text boxes.
Design::save($pdo,array_combine(array_map(fn($key)=>'lead_pdf_'.$key,array_keys($defaults)),array_values($defaults)));
communicationSetting($pdo,'pdf_font_family','dejavusans');communicationSetting($pdo,'report_pdf_use_letterhead','0');
App\Services\LeadCalendarSchemaService::ensure($pdo);
$pdo->exec("UPDATE leads SET description='INHALT NACH TEILNEHMERN' WHERE id=31");
$out=$argv[1]??(sys_get_temp_dir().'/lead-layout-'.bin2hex(random_bytes(6)));
if(!is_dir($out))mkdir($out,0700,true);
$keep=isset($argv[1]);
try {
    foreach (['organizer'=>true,'continuous'=>false,'page-break'=>true,'long-title'=>false,'configured'=>false,'dense'=>false] as $name=>$flag) {
        if($name==='continuous')$pdo->exec("INSERT INTO lead_attendees(lead_id,attendee_type,display_name,email,created_at,updated_at) VALUES(31,'external','Änne Beispiel','anne@example.test',NOW(),NOW())");
        if($name==='long-title')$pdo->prepare('UPDATE leads SET subject=:subject WHERE id=31')->execute([':subject'=>'Abstimmung der österreichischen und internationalen Transportleistungen für Müller & Söhne im kommenden Geschäftsjahr']);
        if($name==='configured')Design::save($pdo,['lead_pdf_margin_top_mm'=>'25','lead_pdf_margin_left_mm'=>'20','lead_pdf_title_size_pt'=>'26','lead_pdf_font_family'=>'Helvetica']);
        if($name==='dense'){
            Design::save($pdo,array_combine(array_map(fn($key)=>'lead_pdf_'.$key,array_keys($defaults)),array_values($defaults)));
            Design::save($pdo,['lead_pdf_margin_bottom_mm'=>'5']);
            $pdo->prepare('UPDATE leads SET description=:body WHERE id=31')->execute([':body'=>"INHALT\n".implode("\n",array_map(fn($i)=>'Transportplanung Zeile '.$i,range(1,100)))]);
        }
        $pdo->beginTransaction();Options::save($pdo,31,$flag);$pdo->commit();
        [$filename,$pdf]=LeadPdfService::create($pdo,31);$path=$out.'/'.$name.'.pdf';file_put_contents($path,$pdf);
        $reader=new Mpdf\Mpdf();$count=$reader->setSourceFile($path);if($name==='dense')mailCheck($count>1,'Dense report spans multiple pages');else mailSame($name==='page-break'?2:1,$count,'Expected pages '.$name);
        $process=proc_open(['pdftotext','-bbox',$path,'-'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $xml=stream_get_contents($pipes[1]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);mailSame(0,proc_close($process),'PDF extraction '.$error);
        $dom=new DOMDocument();@$dom->loadXML($xml);$pages=$dom->getElementsByTagName('page');
        foreach ($pages as $reportPage) {
            $footers=[];
            foreach ($reportPage->getElementsByTagName('word') as $word) {
                if ($word->textContent==='Bericht') $footers[]=$word;
                mailCheck($word->textContent!=='Dokumente','Empty document heading absent in rendered PDF');
            }
            mailSame(1,count($footers),'Creation footer appears once on each report page');
            mailCheck((float)$footers[0]->getAttribute('yMin')>780,'Creation note is at page bottom');
            mailCheck((float)$footers[0]->getAttribute('yMax')<830,'Footer remains within page');
            foreach ($reportPage->getElementsByTagName('word') as $word) {
                if ((float)$word->getAttribute('yMin') < (float)$footers[0]->getAttribute('yMin')-1) mailCheck((float)$word->getAttribute('yMax') < (float)$footers[0]->getAttribute('yMin')-5,'Body stays clear of footer even with minimum bottom margin');
            }
        }
        $header=null;$status=null;
        foreach($pages->item(0)->getElementsByTagName('word') as $word){if($word->textContent==='Leadbericht')$header=$word;if($word->textContent==='Status'&&$status===null)$status=$word;}
        mailCheck($header!==null&&$status!==null,'Header rendered '.$name);
        if($name==='configured'){
            mailCheck((float)$header->getAttribute('yMin')>70&&(float)$header->getAttribute('xMin')>55,'Configured top and left margins reach PDF');
            mailCheck((float)$header->getAttribute('yMax')-(float)$header->getAttribute('yMin')>23,'Configured headline size reaches PDF');
        }else mailCheck((float)$header->getAttribute('yMin')<65,'Report starts higher '.$name);
        mailCheck((float)$status->getAttribute('xMin')>450,'Status right aligned '.$name);
        mailCheck(abs((float)$header->getAttribute('yMin')-(float)$status->getAttribute('yMin'))<15,'Status at top '.$name);
        $contentPage=$pages->item($name==='page-break'?1:0)->textContent;
        mailCheck(str_contains($contentPage,'INHALT'),'Lead content on expected page '.$name);
        if($name==='organizer')mailCheck(!str_contains($pages->item(0)->textContent,'Teilnehmer'),'Rendered organizer section omitted');
        if(!$keep)unlink($path);
    }
} finally { if(!$keep)rmdir($out); }
echo "Lead report options, participant visibility, design settings and real PDF layout tests passed\n";
