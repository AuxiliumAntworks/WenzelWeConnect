<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';

function timelineCheck(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
foreach (['status','reminders'] as $section) {
    foreach (['','&reader=1','&no_documents=1','&empty=1','&no_deadline=1','&long=1'] as $mode) {
        foreach ([false,true] as $submitted) {
            $query='guided=1&step=7&tab=overview&section='.$section.$mode.($submitted?'&submitted=1':'');
            $process=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php',$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
            $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);
            foreach ($pipes as $pipe) fclose($pipe);
            timelineCheck(proc_close($process)===0 && $error==='', 'Render failed: '.$query.' '.$error);
            $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$xpath=new Dom\XPath($dom);
            $events=$xpath->query('//*[@data-tender-status-timeline]//*[@role="listitem"]');
            $submission=$xpath->query('//*[@data-tender-status-timeline]//*[contains(@class,"kind-submission")]');
            $visible=$submitted && $mode!=='&no_documents=1';
            timelineCheck($submission->length===($visible?1:0),'Submission visibility incorrect: '.$query);
            if ($visible) {
                timelineCheck(str_contains($submission->item(0)->textContent,'01.10.2026 08:59'),'Actual date/time missing');
                timelineCheck(str_contains($submission->item(0)->textContent,'Ausschreibung abgegeben'),'Submission label missing');
                $titles=array_map(static fn($event)=>$event->textContent,iterator_to_array($events));
                timelineCheck(str_contains($titles[0],'Ausschreibung erstellt'),'Creation order changed');
                $submissionIndex=array_search($submission->item(0)->textContent,$titles,true);
                foreach ($titles as $index=>$title) if (str_contains($title,'Stichtag für die Angebotsabgabe')) {
                    timelineCheck($submissionIndex<$index,'Submission is not chronologically before deadline');
                }
            }
            timelineCheck($xpath->query('//*[@data-tender-status-timeline]//form')->length===0,'Timeline contains a write form');
        }
    }
}

// A legacy status or an absent/malformed date must never manufacture an event.
function e(mixed $value): string {return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
foreach ([null,'','0000-00-00 00:00:00','2026-02-31 08:59:00','invalid'] as $date) {
    ob_start();
    App\Views\TenderRenderer::renderGeneralReminders(['id'=>1,'status_code'=>'submitted','created_at'=>'2026-01-01 10:00:00'],[],true,null,7,'timeline',$date);
    $html=ob_get_clean();
    timelineCheck(!str_contains($html,'kind-submission'),'Invalid or missing date produced a submission');
}
echo "Submission timeline: actual date/time, chronological order, both overview panels, reader/document rights, empty/long/no-deadline and missing/invalid proof cases passed.\n";
