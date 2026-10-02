<?php
declare(strict_types=1);
namespace App\Services;

/** Uses the shared mail editor and safe renderer with report-scoped variables only. */
final class TenderOverviewMessage
{
    private const VARIABLES = [
        'tender.id'=>'Ausschreibungsnummer', 'tender.title'=>'Titel der Ausschreibung',
        'customer.name'=>'Kunde', 'tender.status'=>'Status', 'tender.deadline'=>'Abgabefrist',
        'documents.count'=>'Anzahl der Dokumente', 'documents.list'=>'Dokumentliste',
    ];
    public static function variables(): array
    {
        $items=[];
        foreach(self::VARIABLES as $key=>$label)$items[]=['token'=>'{'.$key.'}','label'=>$label,'group'=>'Ausschreibung','description'=>$label.' aus der aktuellen Übersicht'];
        return $items;
    }
    public static function render(string $subject,string $body,array $report): array
    {
        $t=$report['tender'];
        $values=['tender.id'=>(string)$t['id'],'tender.title'=>$t['title'],'customer.name'=>$t['customer_name'],
            'tender.status'=>$t['status_label'],'tender.deadline'=>TenderOverviewTimeline::date($t['submission_deadline']??null)?->format('d.m.Y H:i').' Uhr',
            'documents.count'=>(string)count($report['documents']),
            'documents.list'=>implode("\n",array_map(static fn(array $d):string=>'- '.$d['original_name'],$report['documents']))];
        if(!TenderOverviewTimeline::date($t['submission_deadline']??null))$values['tender.deadline']='Nicht angegeben';
        $map=[];foreach($values as $key=>$value){$map['{'.$key.'}']=$value;$map['{{'.$key.'}}']=$value;}
        $subject=strtr($subject,$map);
        if($subject===''||mb_strlen($subject)>255||preg_match('/[\x00-\x1f\x7f]/u',$subject))throw new \InvalidArgumentException('Betreff nach Variablenauflösung ungültig.');
        $body=MailEditorService::applyMap($body,$map);
        if(mb_strlen(\editorjs_plain_text($body))>10000)throw new \InvalidArgumentException('Die Nachricht darf nach Variablenauflösung höchstens 10.000 Zeichen enthalten.');
        $design=\App\Tenancy\TenantDesignCatalog::validate($report['design'],true);
        $buttons=[];
        if(\editorjs_is_json($body)){
            $data=json_decode($body,true,512,JSON_THROW_ON_ERROR);
            self::preserveLinks($data,$buttons,'WCOVLINK'.bin2hex(random_bytes(12)),$design);
            $body=json_encode($data,JSON_THROW_ON_ERROR);
        }
        $html=strtr(\editorjs_html($body,['unordered_list_icon_src'=>'']),$buttons);
        $html.='<p>'.SpotPriceRequestRenderer::emailButton($report['url'],'Ausschreibung in WeConnect öffnen',$design['color_primary'],$design['color_background_dark']).'</p>';
        return ['subject'=>$subject,'body'=>'<div style="font-family:'.\e($design['font_family']).',Arial,sans-serif;font-size:10.5pt;line-height:1.58;color:'.\e($design['color_background_dark']).'">'.$html.'</div>','html'=>true];
    }
    /** Protect validated links while the shared inline sanitizer renders text/formatting. */
    private static function preserveLinks(array &$data,array &$buttons,string $prefix,array $design): void
    {
        foreach($data as &$value){
            if(is_array($value)){self::preserveLinks($value,$buttons,$prefix,$design);continue;}
            if(!is_string($value)||stripos($value,'<a')===false)continue;
            $dom=new \DOMDocument();$previous=libxml_use_internal_errors(true);
            try{$loaded=$dom->loadHTML('<?xml encoding="UTF-8"><div id="overview-inline">'.$value.'</div>',LIBXML_HTML_NOIMPLIED|LIBXML_HTML_NODEFDTD|LIBXML_NONET);}
            finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
            $root=$dom->getElementById('overview-inline');if(!$loaded||!$root)continue;
            foreach(iterator_to_array($root->getElementsByTagName('a')) as $link){
                $href=trim($link->getAttribute('href'));$scheme=strtolower((string)parse_url($href,PHP_URL_SCHEME));
                $mailto=$scheme==='mailto'&&filter_var(substr($href,7),FILTER_VALIDATE_EMAIL);
                if(!$mailto&&(!in_array($scheme,['http','https'],true)||!filter_var($href,FILTER_VALIDATE_URL)))continue;
                $label=trim($link->textContent)?:($mailto?substr($href,7):'Link öffnen');
                $marker=$prefix.count($buttons).'END';
                $buttons[$marker]=$mailto?'<a href="'.\e($href).'">'.\e($label).'</a>':SpotPriceRequestRenderer::emailButton($href,$label,$design['color_primary'],$design['color_background_dark']);
                $link->parentNode->replaceChild($dom->createTextNode($marker),$link);
            }
            $value='';foreach($root->childNodes as $child)$value.=$dom->saveHTML($child);
        }
        unset($value);
    }

}
