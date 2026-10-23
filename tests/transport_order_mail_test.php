<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/Helpers/helpers.php';
$html=App\Services\PublicRequestMailService::customerSummaryHtml(['transport_order_summary'=>"Transportauftrag mit 3 Teilaufträgen\nTeilauftrag 1\n<img src=x onerror=bad>\nTeilauftrag 2\nTeilauftrag 3"]);
if (!str_contains($html,'3 Teilaufträgen') || !str_contains($html,'Teilauftrag 3') || str_contains($html,'<img') || !str_contains($html,'&lt;img')) throw new RuntimeException('Grouped mail summary or escaping failed');
$parts=[['fields'=>['reference'=>'18001035','pickup_company'=>"SOPREMA SRL\nDEP 064 - SOPREMA SRL",'pickup_street'=>'VIA JOHN FITZGERALD KENNEDY 50','pickup_zip'=>'25028','pickup_city'=>'VEROLANUOVA','pickup_country'=>'IT','delivery_company'=>'<Empfänger>','delivery_street'=>'Testweg 2','delivery_zip'=>'6068','delivery_city'=>'Mils','delivery_country'=>'AT','delivery_date'=>'2026-10-28','goods'=>'2 Paletten'],'notes'=>'']];
$structured=App\Services\PublicRequestMailService::customerSummaryHtml(['company_name'=>'Karl Bachl','transport_order_parts'=>$parts,'transport_order_notes'=>'']);
foreach (['Teilauftrag 1 · 18001035','Abholung','Zustellung','SOPREMA SRL','DEP 064 - SOPREMA SRL','VIA JOHN FITZGERALD KENNEDY 50','25028 VEROLANUOVA','Liefertermin','2026-10-28','2 Paletten'] as $value) if (!str_contains($structured,$value)) throw new RuntimeException('Structured mail summary lost '.$value);
if (str_contains($structured,'<Empfänger>') || !str_contains($structured,'&lt;Empfänger&gt;')) throw new RuntimeException('Structured mail summary did not escape address');
$message=new App\Services\MailMessage('intern@example.test','Transportauftrag',$structured,'system@example.test','System','',html:true,attachments:[['name'=>'Teilauftrag_1_-_CMR-Auftrag.pdf','mime'=>'application/pdf','content'=>'%PDF-synthetic']],format:'attachments');
[, $mime]=$message->mime(false);
if (!str_contains($mime,'filename="Teilauftrag_1_-_CMR-Auftrag.pdf"') || !str_contains($mime,base64_encode('%PDF-synthetic'))) throw new RuntimeException('Internal PDF attachment was not encoded in mail MIME');
echo "Grouped mail summary presents address sections, all fields and escaped text; no messages sent.\n";
