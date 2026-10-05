<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;

/** Text-only Editor.js content. Variable values are captured when the result is saved. */
final class TenderResultTextContent
{
    public static function variables(): array
    {
        return [
            ['token'=>'{tender.id}','label'=>'Ausschreibungs-ID','group'=>'Ausschreibung'],
            ['token'=>'{tender.title}','label'=>'Titel','group'=>'Ausschreibung'],
            ['token'=>'{tender.deadline}','label'=>'Abgabefrist','group'=>'Ausschreibung'],
            ['token'=>'{customer.name}','label'=>'Unternehmen','group'=>'Kunde'],
        ];
    }
    public static function normalize(string $raw): string
    {
        if(strlen($raw)>100000||!mb_check_encoding($raw,'UTF-8'))throw new InvalidArgumentException('Ergebnistext: maximal 100.000 Bytes in gültigem UTF-8.');
        $raw=trim($raw);if($raw==='')return '';
        try{$data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){$data=null;}
        if(preg_match('/^\{\s*"/',$raw)&&($data===null||!is_array($data['blocks']??null)))throw new InvalidArgumentException('Der Ergebnistext konnte nicht als Editorinhalt gelesen werden.');
        if(!is_array($data)||!is_array($data['blocks']??null))$data=['blocks'=>[['type'=>'paragraph','data'=>['text'=>nl2br(htmlspecialchars($raw,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),false)]]]];
        if(count($data['blocks'])>500)throw new InvalidArgumentException('Der Ergebnistext enthält zu viele Absätze.');
        $blocks=[];
        foreach($data['blocks'] as $block){
            if(!is_array($block)||!is_array($block['data']??null))throw new InvalidArgumentException('Ungültiger Textblock.');
            $type=$block['type']??'';$d=$block['data'];
            if(in_array($type,['paragraph','header'],true)){
                if(!is_string($d['text']??null))throw new InvalidArgumentException('Ungültiger Absatz.');
                $clean=['text'=>\editorjs_clean_inline_html($d['text'])];
                if($type==='header')$clean['level']=max(2,min(6,(int)($d['level']??2)));
            }elseif($type==='list'){
                $clean=['style'=>($d['style']??'')==='ordered'?'ordered':'unordered','items'=>self::items($d['items']??[],0)];
            }elseif($type==='checklist'){
                $clean=['items'=>[]];
                if(!is_array($d['items']??null)||count($d['items'])>500)throw new InvalidArgumentException('Ungültige Checkliste.');
                foreach($d['items']??[] as $item){
                    if(!is_array($item)||!is_string($item['text']??null))throw new InvalidArgumentException('Ungültiger Listeneintrag.');
                    $clean['items'][]=['text'=>\editorjs_clean_inline_html($item['text']),'checked'=>($item['checked']??false)===true];
                }
            }elseif($type==='delimiter')$clean=[];
            else throw new InvalidArgumentException('Dieser Blocktyp wird im Ergebnistext nicht unterstützt. Bitte Text, Überschriften oder Listen verwenden.');
            $blocks[]=['type'=>$type,'data'=>$clean];
        }
        $body=json_encode(['blocks'=>$blocks],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $visible=preg_replace('/[\s\x{00a0}\x{200b}\x{feff}]+/u','',\editorjs_plain_text($body));
        if($visible===''||!array_filter($blocks,static fn(array $b):bool=>$b['type']!=='delimiter'&&\editorjs_block_has_visible_content($b)))return '';
        return $body;
    }
    private static function items(mixed $items,int $depth): array
    {
        if(!is_array($items)||$depth>10||count($items)>500)throw new InvalidArgumentException('Ungültige Liste im Ergebnistext.');
        $out=[];
        foreach($items as $item){
            if(is_string($item))$out[]=\editorjs_clean_inline_html($item);
            elseif(is_array($item)&&is_string($item['content']??null))$out[]=['content'=>\editorjs_clean_inline_html($item['content']),'items'=>self::items($item['items']??[],$depth+1)];
            else throw new InvalidArgumentException('Ungültiger Listeneintrag.');
        }
        return $out;
    }
    public static function resolve(string $body,array $tender,array $customer): string
    {
        $map=['{tender.id}'=>(string)$tender['id'],'{tender.title}'=>(string)$tender['title'],'{tender.deadline}'=>empty($tender['submission_deadline'])?'':date('d.m.Y H:i',strtotime($tender['submission_deadline'])),'{customer.name}'=>(string)$customer['name']];
        preg_match_all('/\{[a-zA-Z][a-zA-Z0-9_.]*\}/',\editorjs_plain_text($body),$matches);
        foreach($matches[0] as $token)if(!array_key_exists($token,$map))throw new InvalidArgumentException('Unbekannte Variable im Ergebnistext: '.$token);
        return MailEditorService::applyMap($body,$map);
    }
    public static function hash(string $body,string $resolved): string
    {
        return hash('sha256',json_encode([$body,$resolved],JSON_THROW_ON_ERROR));
    }
    /** Add the captured text to internal full packages; explicit mail file selections stay unchanged. */
    public static function package(string $bytes,string $resolved): string
    {
        if(!class_exists(\ZipArchive::class))throw new \DomainException('ZIP-Download ist auf diesem Server nicht verfügbar.');
        $temporary=tempnam(sys_get_temp_dir(),'tender-result-');
        if($temporary===false)throw new \RuntimeException('Ergebnispaket konnte nicht erstellt werden.');
        chmod($temporary,0600);$zip=new \ZipArchive();$open=false;
        try{
            if($bytes!==''&&file_put_contents($temporary,$bytes)!==strlen($bytes))throw new \RuntimeException('Ergebnispaket konnte nicht geschrieben werden.');
            if($zip->open($temporary,$bytes===''?\ZipArchive::OVERWRITE:0)!==true)throw new \RuntimeException('Ergebnispaket konnte nicht geöffnet werden.');$open=true;
            if(!$zip->addFromString('Ergebnistext.txt',\editorjs_plain_text($resolved)))throw new \RuntimeException('Ergebnistext konnte nicht hinzugefügt werden.');
            $zip->setMtimeName('Ergebnistext.txt',315532800);
            if(!$zip->close())throw new \RuntimeException('Ergebnispaket konnte nicht abgeschlossen werden.');$open=false;
            $result=file_get_contents($temporary);if($result===false)throw new \RuntimeException('Ergebnispaket nicht lesbar.');return $result;
        }finally{if($open)$zip->close();unlink($temporary);}
    }
}
