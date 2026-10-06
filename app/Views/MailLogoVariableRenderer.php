<?php
declare(strict_types=1);
namespace App\Views;

/** Expand sized logo tokens in rendered text, never inside HTML attributes. */
final class MailLogoVariableRenderer
{
    public static function html(string $html, string $url): string
    {
        if (!str_contains($html,'company.logo_url:')) return $html;
        $safe=filter_var($url,FILTER_VALIDATE_URL)!==false
            && in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)
            && parse_url($url,PHP_URL_USER)===null && parse_url($url,PHP_URL_PASS)===null;
        $dom=new \DOMDocument('1.0','UTF-8');
        $previous=libxml_use_internal_errors(true);
        try {$dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_HTML_NODEFDTD);}
        finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
        $xpath=new \DOMXPath($dom);
        $nodes=iterator_to_array($xpath->query('//body//text()[not(ancestor::script) and not(ancestor::style)]'));
        foreach ($nodes as $node) {
            $parts=preg_split('/(\{\{company\.logo_url:[0-9]+\}\}|\{company\.logo_url:[0-9]+\})/',$node->nodeValue,-1,PREG_SPLIT_DELIM_CAPTURE);
            if (count($parts)===1) continue;
            foreach ($parts as $part) {
                if (preg_match('/^\{\{?company\.logo_url:([0-9]+)\}\}?$/D',$part,$m)) {
                    $width=(int)$m[1];
                    if (!$safe || $width<1 || $width>2000) continue;
                    $img=$dom->createElement('img');$img->setAttribute('class','w-mail-company-logo');
                    $img->setAttribute('src',$url);$img->setAttribute('alt','Firmenlogo');
                    $img->setAttribute('width',(string)$width);
                    $img->setAttribute('style','display:inline-block;width:'.$width.'px;max-width:100%;height:auto;border:0;');
                    $node->parentNode->insertBefore($img,$node);
                } else {$node->parentNode->insertBefore($dom->createTextNode($part),$node);}
            }
            $node->parentNode->removeChild($node);
        }
        $body=$dom->getElementsByTagName('body')->item(0);$out='';
        foreach ($body->childNodes as $child) $out.=$dom->saveHTML($child);
        return $out;
    }
}
