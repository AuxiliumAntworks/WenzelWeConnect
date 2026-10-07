<?php
declare(strict_types=1);
require __DIR__.'/support/lead_newsletter_aux_preview.php';
foreach(['attachments','settings','list-create','list-edit','list-show'] as $view){
    $html=newsletterAuxPreview($view);$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML($html);$xpath=new DOMXPath($doc);
    foreach($xpath->query('//form') as $form)foreach(['_lead_tenant','_lead_context','_lead_signature','newsletter_context','newsletter_signature'] as $field){
        if($xpath->query('.//input[@name="'.$field.'"]',$form)->length!==1)throw new RuntimeException($view.': missing/duplicate '.$field);
    }
    foreach($xpath->query('//a[@href]') as $link){
        $url=$link->getAttribute('href');if(!str_starts_with($url,'/system/'))continue;
        parse_str(parse_url($url,PHP_URL_QUERY)??'',$query);if(($query['tenant']??null)!=='2')throw new RuntimeException($view.': lost link tenant');
    }
    $normalize=static function(string $html):string {
        $html=preg_replace('/<input type="hidden" name="_lead_[^"]+" value="[^"]*">/','',$html);
        return str_replace(['?tenant=2','&amp;tenant=2','&tenant=2'],'',$html);
    };
    if($normalize($html)!==newsletterAuxPreview($view,true))throw new RuntimeException($view.': visible markup changed');
}
echo "Newsletter auxiliary forms: signed tenant in every POST, bound return links and unchanged visible markup passed.\n";
