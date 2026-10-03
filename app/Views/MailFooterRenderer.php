<?php
declare(strict_types=1);
namespace App\Views;

final class MailFooterRenderer
{
    public static function editorHtml(string $json): string
    {
        // Preserve only safe editor links while reusing the shared block renderer.
        $data=json_decode($json,true,512,JSON_THROW_ON_ERROR); $links=[];
        $prefix='WCFOOTERLINK'.bin2hex(random_bytes(12));
        $walk=static function (&$value) use (&$walk,&$links,$prefix): void {
            if(is_array($value)){foreach($value as &$item)$walk($item);unset($item);return;}
            if(!is_string($value))return;
            $value=preg_replace_callback('~<a\b[^>]*>.*?</a\s*>~is',static function(array $match)use(&$links,$prefix):string{
                $doc=\Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$match[0].'</body></html>',LIBXML_NOERROR,'UTF-8');
                $a=$doc->getElementsByTagName('a')->item(0);if(!$a)return '';
                $url=$a->getAttribute('href');$label=htmlspecialchars($a->textContent,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
                $valid=(preg_match('~^https?://~i',$url)&&filter_var($url,FILTER_VALIDATE_URL)) || (str_starts_with($url,'mailto:')&&filter_var(substr($url,7),FILTER_VALIDATE_EMAIL));
                if(!$valid || preg_match('/[\x00-\x20]/',$url))return $label;
                $token=$prefix.count($links).'END';$links[$token]='<a href="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">'.$label.'</a>';return $token;
            },$value);
        };
        $walk($data);
        return strtr(\editorjs_html(json_encode($data,JSON_THROW_ON_ERROR),['unordered_list_icon_src'=>'']),$links);
    }

    /** Editor output is sanitized upstream. Keep readable URLs in the text alternative. */
    public static function content(string $html): array
    {
        $doc = \Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
        $xpath = new \Dom\XPath($doc); $xpath->registerNamespace('h', 'http://www.w3.org/1999/xhtml');
        foreach (iterator_to_array($xpath->query('//h:body//text()[not(ancestor::h:a)]')) as $text) {
            $parts = preg_split('~(https?://[^\s<>]+)~i', $text->textContent, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (count($parts) < 2) continue;
            $fragment = $doc->createDocumentFragment();
            foreach ($parts as $i=>$part) {
                if ($i % 2) { $a=$doc->createElement('a'); $a->setAttribute('href',$part); $a->textContent='Website öffnen'; $fragment->appendChild($a); }
                else $fragment->appendChild($doc->createTextNode($part));
            }
            $text->parentNode->replaceChild($fragment,$text);
        }
        $firstUrl='';
        foreach ($xpath->query('//h:body//h:a[@href]') as $a) {
            $url=$a->getAttribute('href');
            if (preg_match('~^https?://~i',$url) && filter_var($url,FILTER_VALIDATE_URL)) { $firstUrl=$url; break; }
        }
        $html=''; foreach($doc->body->childNodes as $node)$html.=$doc->saveHtml($node);
        $html=SystemMailRenderer::withLinkButton($html,$firstUrl,'Link öffnen',\App\Services\SystemMailTemplateService::primary());
        foreach ($xpath->query('//h:body//h:a[@href]') as $a) {
            $url=$a->getAttribute('href');
            if ($url !== '' && !str_starts_with($url,'mailto:') && $a->textContent !== $url) $a->textContent.=' ('.$url.')';
        }
        $plainHtml=''; foreach($doc->body->childNodes as $node)$plainHtml.=$doc->saveHtml($node);
        return ['html'=>$html,'plain'=>\App\Services\MailEditorService::plainFromHtml($plainHtml)];
    }
    public static function appendToBody(string $body, array $footer, bool $html): string
    {
        if ($footer['html'] === '') return $body;
        return $body . ($html ? '<div class="w-mail-footer">'.$footer['html'].'</div>' : "\n\n".$footer['plain']);
    }

    public static function row(string $html): string
    {
        return $html === '' ? '' : '<tr><td style="padding:18px 28px;background:#f7f9fb;color:#657084;font-size:13px;line-height:1.5;border-top:1px solid #dfe5ec;">'.$html.'</td></tr>';
    }
}
