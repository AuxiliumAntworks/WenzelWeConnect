<?php
declare(strict_types=1);
namespace App\Services;

/** Rebuild HTML using a small allowlist. Image IDs must already be authorized. */
final class NewsContentService
{
    public static function clean(string $html, array $allowedImages): string
    {
        if (strlen($html)>1000000 || !mb_check_encoding($html,'UTF-8')) throw new \InvalidArgumentException('Der News-Text ist zu groß oder ungültig.');
        $doc=\Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
        $allowed=array_fill_keys(array_map('intval',$allowedImages),true);
        $walk=function(\Dom\Node $node) use (&$walk,$allowed): string {
            if($node instanceof \Dom\Text)return self::escape($node->textContent);
            if(!$node instanceof \Dom\Element)return '';
            $tag=strtolower($node->localName);
            if($node->namespaceURI!=='http://www.w3.org/1999/xhtml'||in_array($tag,['script','style','iframe','object','embed','template','form','input','textarea','button','select','noscript'],true))return '';
            if($tag==='img'){
                $raw=(string)$node->getAttribute('data-news-image-id');$id=ctype_digit($raw)?(int)$raw:0;
                if(!$id||!isset($allowed[$id]))return '';
                return '<img src="/system/news/image?id='.$id.'" data-news-image-id="'.$id.'" alt="'.self::escape(mb_substr((string)$node->getAttribute('alt'),0,300)).'" loading="lazy">';
            }
            $inside='';foreach($node->childNodes as $child)$inside.=$walk($child);
            if(!in_array($tag,['p','br','strong','b','em','i','u','s','ul','ol','li','blockquote','a','h2','h3','h4','hr'],true))return $inside;
            if($tag==='br'||$tag==='hr')return '<'.$tag.'>';
            $attributes='';
            if($tag==='a'){
                $href=trim((string)$node->getAttribute('href'));
                $safe=!preg_match('/[\x00-\x20\x7f\\\\<>"\']/u',$href) && ((preg_match('~^https?://~i',$href)&&filter_var($href,FILTER_VALIDATE_URL))||preg_match('~^mailto:[^@\s]+@[^@\s]+$~i',$href)||preg_match('~^tel:\+?[0-9().-]+$~i',$href)||preg_match('~^/(?!/)~',$href));
                if(!$safe)return $inside;
                $attributes=' href="'.self::escape($href).'" rel="noopener noreferrer"';
            }
            return '<'.$tag.$attributes.'>'.$inside.'</'.$tag.'>';
        };
        $result='';foreach($doc->body->childNodes as $node)$result.=$walk($node);return trim($result);
    }
    public static function imageIds(string $html): array
    {
        $doc=\Dom\HTMLDocument::createFromString('<!doctype html><body>'.$html,LIBXML_NOERROR,'UTF-8');$ids=[];
        foreach($doc->getElementsByTagName('img') as $image){$raw=(string)$image->getAttribute('data-news-image-id');if(ctype_digit($raw)&&(int)$raw>0)$ids[]=(int)$raw;}
        return array_values(array_unique($ids));
    }
    public static function hasContent(string $html): bool {return str_contains($html,'<img ')||preg_replace('/[\s\x{00a0}\x{200b}]+/u','',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8'))!=='';}
    public static function variables(): array
    {
        return [['token'=>'{news.title}','label'=>'Titel','group'=>'News'],['token'=>'{news.author}','label'=>'Autor','group'=>'News'],['token'=>'{news.date}','label'=>'Datum','group'=>'News'],['token'=>'{news.time}','label'=>'Uhrzeit','group'=>'News']];
    }
    public static function render(array $news,array $images): string
    {
        $doc=\Dom\HTMLDocument::createFromString('<!doctype html><body>'.self::clean($news['body_html'],$images),LIBXML_NOERROR,'UTF-8');
        $date=new \DateTimeImmutable($news['news_at'],new \DateTimeZone('Europe/Vienna'));
        $map=['{news.title}'=>$news['title'],'{news.author}'=>$news['author_name'],'{news.date}'=>$date->format('d.m.Y'),'{news.time}'=>$date->format('H:i')];
        $replace=function(\Dom\Node $node)use(&$replace,$map):void{if($node instanceof \Dom\Text)$node->textContent=strtr($node->textContent,$map);else foreach($node->childNodes as $child)$replace($child);};
        $replace($doc->body);$out='';foreach($doc->body->childNodes as $node)$out.=$doc->saveHtml($node);return $out;
    }
    private static function escape(string $value): string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
}
