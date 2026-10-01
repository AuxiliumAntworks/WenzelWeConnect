<?php
declare(strict_types=1);
$process=proc_open([PHP_BINARY,__DIR__.'/support/tender_round_reason_page.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
if(proc_close($process)!==0||$error!=='')throw new RuntimeException($error);
$dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$assert($x->query('//h:form')->length===2,'Status and reasons must save independently');
$assert($x->query('//h:section[@id="customer-round-reasons"]//h:form//h:input[@name="reason_version"]')->length===1,'Catalogue version missing');
$assert($x->query('//h:section[@id="customer-round-reasons"]//h:input[@name="reason_name[]"]')->length===3,'Default and new rows missing');
$assert($x->query('//h:section[@id="customer-round-reasons"]//h:table[contains(@class,"wc-table--responsive")]')->length===1,'Shared responsive table missing');
foreach($x->query('//h:section[@id="customer-round-reasons"]//h:input[not(@type="hidden")]') as $input)$assert($input->hasAttribute('aria-label'),'Input label missing');
$assert($x->query('//h:form[not(ancestor::h:section)]//h:input[@name="code[]"]')->length===15,'Existing status settings changed');
echo "Round reason views: separate versioned form, defaults/addition, accessible inputs and responsive table passed.\n";
