<?php
declare(strict_types=1);
namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

/** Optional phone modifier. Cleans template lines before existing escaping/replacement. */
final class PhoneClearLineService
{
    private const BLOCKS = ['p','div','li','td','th','h1','h2','h3','h4','h5','h6','blockquote','pre','section','article','table','tr','tbody','thead','tfoot','ul','ol'];

    public static function replace(string $template, array $values): string
    {
        return strtr(self::prepare($template, $values), $values);
    }

    public static function prepare(string $template, array $values): string
    {
        if (!str_contains($template, '.cl}')) return $template;
        $aliases = []; $empty = [];
        foreach (['user.phone','user.mobile'] as $key) {
            foreach (['{','{{'] as $open) {
                $close = str_repeat('}', strlen($open));
                $token = $open.$key.$close;
                $other = strlen($open) === 1 ? '{{'.$key.'}}' : '{'.$key.'}';
                if (!array_key_exists($token, $values) && !array_key_exists($other, $values)) continue;
                $value = (string)($values[$token] ?? $values[$other] ?? '');
                $modifier = $open.$key.'.cl'.$close;
                if (preg_match('/^[\s\x{00a0}]*$/u', $value) === 1) $empty[] = $modifier;
                else $aliases[$modifier] = array_key_exists($token, $values) ? $token : $other;
            }
        }
        $template = strtr($template, $aliases);
        return self::removeEmptyTokens($template, $empty);
    }

    /** Remove only affected logical lines; optionally preserve all other inline content. */
    public static function removeEmptyTokens(string $template, array $empty, bool $onlyBlank = false): string
    {
        if (!self::contains($template, $empty)) return $template;
        $document = json_decode($template, true);
        if (is_array($document) && isset($document['blocks']) && is_array($document['blocks'])) {
            $blocks = [];
            foreach ($document['blocks'] as $block) {
                if (!is_array($block) || !is_array($block['data'] ?? null)) { $blocks[]=$block; continue; }
                $remove = false;
                foreach (['text','caption'] as $field) {
                    $value = $block['data'][$field] ?? null;
                    if (is_string($value) && self::contains($value, $empty)) {
                        $block['data'][$field] = self::clean($value, $empty, $onlyBlank);
                        if ($field === 'text' && in_array($block['type'] ?? '', ['paragraph','header','quote'], true) && self::removable($block['data'][$field], $onlyBlank)) $remove = true;
                    }
                }
                if (isset($block['data']['items']) && is_array($block['data']['items']) && self::contains(json_encode($block['data']['items'], JSON_THROW_ON_ERROR), $empty)) {
                    $block['data']['items'] = self::items($block['data']['items'], $empty, $onlyBlank);
                    if (!$block['data']['items']) $remove = true;
                }
                // A table cell keeps its position; never delete another cell or the row.
                if (($block['type'] ?? '') === 'table' && is_array($block['data']['content'] ?? null)) {
                    foreach ($block['data']['content'] as &$row) if (is_array($row)) {
                        foreach ($row as &$cell) if (is_string($cell)) $cell = self::clean($cell, $empty, $onlyBlank);
                        unset($cell);
                    }
                    unset($row);
                }
                if (!$remove) $blocks[] = $block;
            }
            $document['blocks'] = $blocks;
            return json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        return self::clean($template, $empty, $onlyBlank);
    }

    private static function items(array $items, array $empty, bool $onlyBlank = false): array
    {
        $result=[];
        foreach ($items as $item) {
            if (is_string($item)) {
                $clean=self::clean($item,$empty,$onlyBlank);
                if (!self::contains($item,$empty) || !self::removable($clean, $onlyBlank)) $result[]=$clean;
                continue;
            }
            if (!is_array($item)) { $result[]=$item; continue; }
            $remove=false;
            foreach (['content','text'] as $key) if (is_string($item[$key]??null) && self::contains($item[$key],$empty)) {
                $item[$key]=self::clean($item[$key],$empty,$onlyBlank);$remove=self::removable($item[$key], $onlyBlank);
            }
            if (is_array($item['items']??null)) $item['items']=self::items($item['items'],$empty,$onlyBlank);
            if ($remove) array_push($result,...($item['items']??[])); else $result[]=$item;
        }
        return $result;
    }

    private static function contains(string $text, array $tokens): bool
    {
        foreach ($tokens as $token) if (str_contains($text,$token)) return true;
        return false;
    }

    private static function removable(string $text, bool $onlyBlank): bool
    {
        return self::blank($text) && (!$onlyBlank || !preg_match('~<(?:img|svg|hr|input|object|table)\b~i', $text));
    }

    private static function blank(string $text): bool
    {
        return preg_match('/^[\s\x{00a0}]*$/u', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === 1;
    }

    private static function clean(string $text, array $empty, bool $onlyBlank = false): string
    {
        if (!self::contains($text,$empty)) return $text;
        if (preg_match('/<[a-z][\s>\/]/i', $text) !== 1 && preg_match('/<[a-z][a-z0-9]*\b/i', $text) !== 1) {
            $parts=preg_split('/(\r\n|\r|\n)/',$text,-1,PREG_SPLIT_DELIM_CAPTURE);
            $kept=[];
            for($i=0;$i<count($parts);$i+=2) if(!self::contains($parts[$i],$empty) || ($onlyBlank && !self::blank(str_replace($empty, '', $parts[$i])))) $kept[]=$i;
            $out='';
            foreach($kept as $at=>$i) $out.=$parts[$i].($at<count($kept)-1?($parts[$i+1]??"\n"):'');
            return $onlyBlank ? str_replace($empty, '', $out) : $out;
        }
        $dom=new DOMDocument('1.0','UTF-8');
        $full=preg_match('/<html\b/i',$text)===1;
        $html=$full?$text:'<html><body><div id="wc-phone-clear-root">'.$text.'</div></body></html>';
        $previous=libxml_use_internal_errors(true);
        try { $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
        finally { libxml_clear_errors();libxml_use_internal_errors($previous); }
        $root=$full?$dom->documentElement:$dom->getElementById('wc-phone-clear-root');
        if (!$root) return $text;
        self::container($root,$empty,true,$onlyBlank);
        if ($full) {
            foreach(iterator_to_array($dom->childNodes) as $node) if($node->nodeType===XML_PI_NODE) $dom->removeChild($node);
            return $dom->saveHTML();
        }
        $out='';foreach($root->childNodes as $child)$out.=$dom->saveHTML($child);
        return $out;
    }

    /** A logical HTML line ends at BR or a block boundary, never at source indentation. */
    private static function container(DOMNode $container, array $empty, bool $root=false, bool $onlyBlank=false): void
    {
        $groups=[['nodes'=>[],'break'=>null,'remove'=>false]];
        $index=0;$affected=self::contains($container->textContent,$empty);
        $walk=function(DOMNode $node)use(&$walk,&$groups,&$index,$empty,$container,&$affected,$onlyBlank):void {
            if($node instanceof DOMElement && in_array(strtolower($node->tagName),self::BLOCKS,true)) {
                self::container($node,$empty,false,$onlyBlank);
                $groups[++$index]=['nodes'=>[],'break'=>null,'remove'=>false];return;
            }
            if($node instanceof DOMElement && strtolower($node->tagName)==='br') {
                $groups[$index]['break']=$node;$groups[++$index]=['nodes'=>[],'break'=>null,'remove'=>false];return;
            }
            if($node->hasChildNodes()) { foreach(iterator_to_array($node->childNodes) as $child)$walk($child);return; }
            $groups[$index]['nodes'][]=$node;
            $flag=self::contains($node->nodeValue??'',$empty);
            for($parent=$node;$parent && $parent!==$container;$parent=$parent->parentNode) {
                if($parent instanceof DOMElement)foreach($parent->attributes as $attr)$flag=$flag||self::contains($attr->value,$empty);
            }
            $groups[$index]['remove']=$groups[$index]['remove']||$flag;$affected=$affected||$flag;
        };
        foreach(iterator_to_array($container->childNodes) as $child)$walk($child);
        if(!$affected)return;
        if ($onlyBlank) foreach ($groups as &$group) {
            $remaining='';$media=false;
            foreach ($group['nodes'] as $node) {
                $remaining.=str_replace($empty,'',$node->nodeValue??'');
                if ($node instanceof DOMElement && in_array(strtolower($node->tagName),['img','svg','hr','input','object'],true)) $media=true;
                if ($node->nodeType===XML_TEXT_NODE) $node->nodeValue=str_replace($empty,'',$node->nodeValue??'');
            }
            $group['remove']=$group['remove'] && !$media && self::blank($remaining);
        }
        unset($group);
        foreach($groups as $i=>$group) {
            if($group['remove'])foreach($group['nodes'] as $node) {
                $parent=$node->parentNode;if(!$parent)continue;$parent->removeChild($node);
                while($parent!==$container && !$parent->hasChildNodes()) {
                    $next=$parent->parentNode;if(!$next)break;$next->removeChild($parent);$parent=$next;
                }
            }
            $later=false;for($j=$i+1;$j<count($groups);$j++)if(!$groups[$j]['remove']){$later=true;break;}
            $br=$group['break'];
            if($br && ($group['remove']||!$later) && $br->parentNode)$br->parentNode->removeChild($br);
        }
        if(!$root && $container instanceof DOMElement && !in_array(strtolower($container->tagName),['td','th','tr','table','tbody','thead','tfoot'],true)
            && self::blank($container->textContent) && !$container->getElementsByTagName('img')->length && !$container->getElementsByTagName('table')->length) {
            $container->parentNode?->removeChild($container);
        }
    }
}
