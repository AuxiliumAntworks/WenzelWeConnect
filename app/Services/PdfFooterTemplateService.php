<?php
declare(strict_types=1);
namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use InvalidArgumentException;

/** A bounded, self-contained footer: text, inline formatting and line breaks only. */
final class PdfFooterTemplateService
{
    public const DEFAULT = '{offer_number} / {customer_name} / {offer_date}';

    public static function variables(): array
    {
        $items=[];
        foreach (['offer_number'=>'Angebotsnummer','customer_name'=>'Kundenname','offer_date'=>'Angebotsdatum'] as $key=>$label)
            $items[]=['token'=>'{'.$key.'}','label'=>$label,'group'=>'PDF-Fußzeile'];
        return $items;
    }

    public static function editorValue(string $value): string
    {
        $data=json_decode($value,true);
        if (is_array($data) && array_key_exists('blocks',$data)) {
            try { return self::normalize($value, false); } catch (InvalidArgumentException) { /* Keep rejected input editable. */ }
        }
        // Older inputs contain literal BR tags. All other legacy markup remains text.
        $value=preg_replace('~<br\s*/?>~i',"\n",$value)??$value;
        return json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>self::breaks(self::escape($value))]]]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    public static function normalize(string $value, bool $enforceTextLimit = true): string
    {
        if (strlen($value)>60000) throw new InvalidArgumentException('Die PDF-Fußzeile ist zu lang.');
        $data=json_decode($value,true);
        if (!is_array($data) || !array_key_exists('blocks',$data)) {
            if(mb_strlen($value)>3000)throw new InvalidArgumentException('Die PDF-Fußzeile darf höchstens 3000 Zeichen enthalten.');
            return trim($value);
        }
        if(!is_array($data['blocks']) || !array_is_list($data['blocks']) || count($data['blocks'])>100)throw new InvalidArgumentException('Ungültige PDF-Fußzeile.');
        $blocks=[];
        foreach($data['blocks'] as $block){
            if(!is_array($block)||!is_array($block['data']??null))throw new InvalidArgumentException('Ungültiger Fußzeilenblock.');
            $type=$block['type']??'';$body=$block['data'];
            if(in_array($type,['paragraph','header'],true)){
                if(!is_string($body['text']??null))throw new InvalidArgumentException('Ungültiger Fußzeilentext.');
                $clean=['text'=>self::inline($body['text'])];
                if($type==='header')$clean['level']=max(1,min(6,(int)($body['level']??3)));
            }elseif($type==='list'){
                $clean=['style'=>($body['style']??'')==='ordered'?'ordered':'unordered','items'=>self::items($body['items']??null)];
            }else throw new InvalidArgumentException('Die PDF-Fußzeile unterstützt Text, Überschriften und Listen.');
            $blocks[]=['type'=>$type,'data'=>$clean];
        }
        $result=json_encode(['blocks'=>$blocks],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if($enforceTextLimit && mb_strlen(self::plain($result))>3000)throw new InvalidArgumentException('Die PDF-Fußzeile darf höchstens 3000 Zeichen enthalten.');
        return $result;
    }

    private static function items(mixed $items,int $depth=0): array
    {
        if(!is_array($items)||!array_is_list($items)||count($items)>100||$depth>10)throw new InvalidArgumentException('Ungültige Fußzeilenliste.');
        $result=[];
        foreach($items as $item){
            if(is_string($item)){$result[]=self::inline($item);continue;}
            if(!is_array($item)||!is_string($item['content']??$item['text']??null))throw new InvalidArgumentException('Ungültiger Fußzeilenlisteneintrag.');
            $result[]=['content'=>self::inline($item['content']??$item['text']),'items'=>self::items($item['items']??[],$depth+1)];
        }
        return $result;
    }

    public static function html(string $template,array $tokens=[]): string
    {
        $data=json_decode($template,true);
        if(!is_array($data)||!isset($data['blocks'])||!is_array($data['blocks'])){
            $template=preg_replace('~<br\s*/?>~i',"\n",$template)??$template;
            return self::breaks(self::escape(self::breakableText(strtr(trim($template),$tokens))));
        }
        $lines=[];
        foreach($data['blocks'] as $block){
            $body=$block['data']??[];
            if(($block['type']??'')==='list')$lines=[...$lines,...self::listLines($body['items']??[],($body['style']??'')==='ordered',$tokens)];
            elseif(is_string($body['text']??null)){
                $line=self::inline($body['text'],$tokens,true);
                $lines[]=($block['type']??'')==='header'?'<b>'.$line.'</b>':$line;
            }
        }
        return implode('<br>',$lines);
    }

    private static function listLines(array $items,bool $ordered,array $tokens,int $depth=0): array
    {
        if($depth>10)return [];
        $lines=[];
        foreach($items as $i=>$item){
            $text=is_string($item)?$item:($item['content']??$item['text']??'');
            $lines[]=str_repeat('&#160;&#160;',$depth).($ordered?($i+1).'. ':'• ').self::inline((string)$text,$tokens,true);
            if(is_array($item)&&is_array($item['items']??null))$lines=[...$lines,...self::listLines($item['items'],$ordered,$tokens,$depth+1)];
        }
        return $lines;
    }

    public static function plain(string $template,array $tokens=[]): string
    {
        $html=self::html($template,$tokens);
        return trim(str_replace("\u{200B}",'',html_entity_decode(strip_tags(str_replace(['<br>','<br/>','<br />'],"\n",$html)),ENT_QUOTES|ENT_HTML5,'UTF-8')));
    }

    private static function breakableText(string $text): string
    {
        // mPDF otherwise shrinks the entire footer table to fit one long unspaced word.
        return preg_replace_callback('/\S{25,}/u',static fn(array $m):string=>implode("\u{200B}",mb_str_split($m[0],20)),$text)??$text;
    }

    private static function breaks(string $text): string
    {
        return str_replace(["\r\n","\r","\n"],"<br>",$text);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    /** Serialize an allowlist; replace variables only in text, never in HTML attributes. */
    private static function inline(string $html,array $tokens=[],bool $wrap=false): string
    {
        $dom=new DOMDocument('1.0','UTF-8');$old=libxml_use_internal_errors(true);
        try{$ok=$dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET);}
        finally{libxml_clear_errors();libxml_use_internal_errors($old);}
        if(!$ok)return self::escape(strtr($html,$tokens));
        $walk=static function(DOMNode $node) use (&$walk,$tokens,$wrap):string {
            if($node instanceof DOMText)return self::breaks(self::escape($wrap?self::breakableText(strtr($node->nodeValue??'',$tokens)):strtr($node->nodeValue??'',$tokens)));
            if(!$node instanceof DOMElement)return '';
            $tag=strtolower($node->tagName);
            if(in_array($tag,['script','style','iframe','object'],true))return '';
            if($tag==='br')return '<br>';
            $content='';foreach($node->childNodes as $child)$content.=$walk($child);
            if(in_array($tag,['b','strong','i','em','u','small'],true))return '<'.$tag.'>'.$content.'</'.$tag.'>';
            if($tag==='a'&&($href=EditorLinkService::safeTarget($node->getAttribute('href'),true))!=='')return '<a href="'.self::escape($href).'">'.$content.'</a>';
            return $content;
        };
        $result='';foreach($dom->getElementsByTagName('body')->item(0)?->childNodes??[] as $node)$result.=$walk($node);
        return $result;
    }
}
