<?php
declare(strict_types=1);
function detailCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function detailHtml(string $query=''):string{$cmd=[PHP_BINARY,__DIR__.'/support/tender_detail_page.php',$query];$p=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes);$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);detailCheck(proc_close($p)===0&&$error==='','Render failed: '.$error);return $html;}
foreach(['','reader=1&no_documents=1','empty=1','long=1','tab=notes','locked=1','document_reader=1','legacy_recipients=null','legacy_recipients=empty','legacy_recipients=populated'] as $query){
    $html=detailHtml($query);$dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
    detailCheck($x->query('//h:h1')->length===1,'Single page header lost');
    detailCheck($x->query('(//h:div[contains(concat(" ",normalize-space(@class)," ")," w-actionbar ")])[1]//h:h2 | (//h:div[contains(concat(" ",normalize-space(@class)," ")," w-actionbar ")])[1]//h:p')->length===0,'Duplicate title or customer/status summary in detail actions');
    detailCheck($x->query('//h:a[contains(@class,"wc-page-header__back") and @href="/system/tenders?tenant=1"]')->length===1,'Tenant-bound header return missing');
    detailCheck($x->query('//h:*[@data-tender-tab]')->length===6&&$x->query('//h:*[@data-tender-tab-panel]')->length===6,'Original six tabs lost');
    foreach(['Ampel','Abgabefrist','Offene Preisanfragen','Fortschritt','Basisdaten','Ansprechpartner Kunde','Verantwortlich / Innendienst','Kundenbetreuer','Benutzername Portal','Passwort Portal','Notizverlauf','Reminder','Dokumente','Preisanfragen &amp; Chat','Aktivitätsprotokoll'] as $label)detailCheck(str_contains($html,$label),'Missing detail information: '.$label);
    detailCheck(!str_contains($html,'fetch("/system/tenders/credentials"')&&!str_contains($html,'/tender/request?token='),'Legacy write/credential/public-token path exposed');
    detailCheck($x->query('//h:form[@id="tenderRequestCreateForm"] | //h:input[@name="assigned_contact_ids[]" or @name="info_contact_ids[]"]')->length===0,'Legacy recipient form rendered in tenant detail');
    detailCheck(!str_contains($html,'legacy-recipient@example.invalid'),'Legacy global recipient leaked into tenant detail');
    foreach($x->query('//h:form[starts-with(@action,"/system/tenders/")]') as $form){
        detailCheck(in_array(parse_url($form->getAttribute('action'),PHP_URL_PATH),['/system/tenders/note-create','/system/tenders/note-delete','/system/tenders/document-upload'],true),'Unexpected tender write action');
        detailCheck($x->query('.//h:input[@name="context"]',$form)->length===1&&$x->query('.//h:input[@name="signature"]',$form)->length===1,'Unsigned note form');
    }
    $uploadAllowed=!str_contains($query,'reader')&&!str_contains($query,'locked');
    detailCheck($x->query('//h:form[@data-tender-document-upload]')->length===($uploadAllowed?1:0),'Inline upload permission wrong');
    if($uploadAllowed){
        detailCheck($x->query('//h:input[@name="tender_files[]" and @multiple]')->length===1,'Multiple file picker missing');
        detailCheck($x->query('//h:select[@name="document_group"]')->length===1&&$x->query('//h:input[@name="note"]')->length===1,'Original upload fields missing');
    }
    detailCheck(!str_contains($html,'Notizbearbeitung und eingebettete Notizbilder'),'Retired note restriction still visible');
    detailCheck($x->query('//h:form[@data-tender-note-editor]')->length===(str_contains($query,'reader=1')&&!str_contains($query,'document_reader')?0:1),'Note composer permission wrong');
    foreach($x->query('//h:a[@href]') as $a){$url=$a->getAttribute('href');if(str_starts_with($url,'/system/tenders/')){parse_str(parse_url($url,PHP_URL_QUERY)??'',$params);detailCheck(($params['tenant']??'')==='1','Tenant lost in '.$url);if(str_contains($url,'download'))detailCheck(($params['id']??'')==='125','Document parent lost in '.$url);}}
    if(str_contains($query,'no_documents'))detailCheck(!str_contains($html,'Ausschreibungsunterlagen.pdf')&&!str_contains($html,'Preise_und_Laufzeiten.xlsx')&&!str_contains($html,'> Bearbeiten</a>'),'Reader/document restrictions lost');
}
echo "Tender detail view: original structure, tenant links, all panels, empty/read-only states, absent/null/empty/populated legacy recipients and blocked legacy actions passed.\n";
