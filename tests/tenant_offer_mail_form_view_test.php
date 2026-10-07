<?php
declare(strict_types=1);
require __DIR__.'/support/tenant_offer_mail_form_preview.php';
$base=mailFormPreviewData();$count=0;
foreach(['pdf','link','internal']as$mode)foreach(['full','empty','failed']as$state){
 $data=$base;$data['mailMode']=$mode;$data['internalRecipients']=[];
 if($state==='empty'){$data['logs']=[];$data['senderOptions']=[];$data['senderSelected']=null;$data['toDefault']='';$data['bodyDefault']='';}
 if($state==='failed')$data['logs'][0]['status']='failed';
 $current=renderMailForm($data);$old=renderMailForm($data,true);
 $clean=preg_replace('/<input type="hidden" name="(?:context|signature)" value="[^"]*">/','',$current);
 if($clean!==$old)throw new RuntimeException('Visible form markup changed: '.$mode.'/'.$state);$count++;
 unset($data['mailForm']);if(renderMailForm($data)!==renderMailForm($data,true))throw new RuntimeException('Legacy form output changed');
}
$data=$base;$data['logs'][0]['status']='uncertain';$data['logs'][0]['reconcile_url']='/system/offers/send-mail?id=1&tenant=1&review_delivery=1';$html=renderMailForm($data);
if(!str_contains($html,'ungeklärt')||!str_contains($html,'Versand klären')||substr_count($html,'<th>')!==5)throw new RuntimeException('Approved uncertain-history extension missing');
$data['logs'][0]['from_email']='<script>bad</script>';if(str_contains(renderMailForm($data),'<script>bad</script>'))throw new RuntimeException('Unescaped history field');
echo "$count byte-identical form comparisons (signed hidden fields excluded), legacy output, five-column uncertain status/link and history escaping passed.\n";
