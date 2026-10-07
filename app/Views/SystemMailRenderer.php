<?php
declare(strict_types=1);

namespace App\Views;


final class SystemMailRenderer
{
    public static function plainToHtml(string $body, string $baseStyle): string {
        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
        if ($body === '') { return ''; }
        $paragraphs = preg_split('/\n{2,}/', $body) ?: [];
        $html = [];
        foreach ($paragraphs as $paragraph) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", trim($paragraph))), static fn($line) => $line !== ''));
            if (!$lines) { continue; }
            $lineHtml = [];
            foreach ($lines as $line) {
                if (preg_match('~^https?://[^\s]+$~i', $line)) {
                    $lineHtml[] = '<a href="'.e($line).'" style="color:#111429;font-weight:800;text-decoration:underline;">'.e($line).'</a>';
                } else {
                    $lineHtml[] = e($line);
                }
            }
            $html[] = '<p style="'.$baseStyle.';margin:0 0 14px;color:#273044;">'.implode('<br>', $lineHtml).'</p>';
        }
        return implode('', $html);
    }

    /** Formats the generated URL in already sanitized message HTML. */
    public static function withLinkButton(string $html, string $url, string $label, string $primary, string $foreground = '#111429'): string
    {
        if($url===''||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['https','http'],true))return $html;
        $document=\Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>',LIBXML_NOERROR,'UTF-8');
        $xpath=new \Dom\XPath($document);
        $xpath->registerNamespace('h','http://www.w3.org/1999/xhtml');
        $texts=iterator_to_array($xpath->query('//h:body//text()[not(ancestor::h:a)]'));
        foreach($texts as $text){
            if(!str_contains($text->textContent,$url))continue;
            $parts=explode($url,$text->textContent);$fragment=$document->createDocumentFragment();
            foreach($parts as $index=>$part){
                if($index>0){$a=$document->createElement('a');$a->setAttribute('href',$url);$a->textContent=$label;$fragment->appendChild($a);}
                $fragment->appendChild($document->createTextNode($part));
            }
            $text->parentNode->replaceChild($fragment,$text);
        }
        $primary=preg_match('/^#[0-9a-fA-F]{6}$/D',$primary)?$primary:'#82BC21';
        $foreground=preg_match('/^#[0-9a-fA-F]{6}$/D',$foreground)?$foreground:'#111429';
        $style='display:inline-block;background:'.$primary.';color:'.$foreground.';text-decoration:none;border-radius:999px;padding:10px 16px;font-weight:800;line-height:24px;';
        foreach($xpath->query('//h:body//h:a[@href]') as $anchor){
            if(!in_array(strtolower(parse_url($anchor->getAttribute('href'),PHP_URL_SCHEME)??''),['http','https'],true))continue;
            $anchor->setAttribute('style',$style);
            if($anchor->getAttribute('href')===$url&&($anchor->textContent===$url||trim($anchor->textContent)===''))$anchor->textContent=$label;
        }
        $result='';foreach($document->body->childNodes as $node)$result.=$document->saveHtml($node);
        return $result;
    }

    public static function offerPortalActions(string $pdfUrl, string $offerUrl, string $primary, string $baseStyle): string {
        $buttonStyle = 'display:inline-block;background:'.e($primary).';color:#111429;text-decoration:none;border-radius:999px;padding:10px 16px;font-weight:800;line-height:24px;';
        $html = '';
        if ($pdfUrl !== '') {
            $html .= '<p style="margin:20px 0 0;"><a href="'.e($pdfUrl).'" style="'.$buttonStyle.'">Angebots-PDF öffnen</a></p>';
            $html .= '<p style="'.$baseStyle.';margin:0 0 14px;color:#273044;">Ohne WeConnect-Anmeldung</p>';
        }
        $html .= '<p style="margin:20px 0 0;"><a href="'.e($offerUrl).'" style="'.$buttonStyle.'">Angebot in WeConnect öffnen</a></p>';
        return $html;
    }

    public static function html(string $subject, string $bodyHtml, array $appearance): string {
        extract($appearance, EXTR_SKIP);
        $logoHtml = $logoUrl !== ''
            ? '<img src="'.e($logoUrl).'" alt="'.e($brandName??'Wenzel Logistics').'" style="height:'.(int)$logoHeight.'px;width:auto;max-width:280px;display:block;border:0;">'
            : '<div style="color:#ffffff;font-weight:800;font-size:18px;letter-spacing:.02em;">'.e($brandName??'Wenzel Logistics').'</div>';
        $eyebrowHtml = $eyebrow !== '' ? '<div style="display:inline-block;background:'.e($primary).';color:#111429;border-radius:999px;padding:6px 12px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;">'.e($eyebrow).'</div>' : '';
        $subjectMarginTop = $eyebrow !== '' ? '18px' : '0';
        $headingText = isset($heading['lines'])
            ? implode('<br>', array_map(static fn(string $line): string => e($line), array_filter($heading['lines'], static fn(string $line): bool => trim($line) !== '')))
            : e($heading['customer'] ?? $subject);
        $headingHtml = '<h1 style="font-size:24px;line-height:1.25;margin:'.$subjectMarginTop.' 0 16px;color:#111429;">'.$headingText.'</h1>';
        if (isset($heading['title']) && trim($heading['title']) !== '') {
            $headingHtml .= '<p style="font-size:18px;line-height:1.45;margin:0 0 24px;color:#273044;">'.e($heading['title']).'</p>';
        }
        return '<div style="margin:0;padding:0;font-family:Montserrat,Arial,sans-serif;color:#111429;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:24px 0;"><tr><td align="center"><table role="presentation" width="760" cellspacing="0" cellpadding="0" style="max-width:760px;width:100%;background:#ffffff;border:1px solid #dfe5ec;border-radius:18px;overflow:hidden;"><tr><td style="padding:24px 28px;background:#111429;">'.$logoHtml.'</td></tr><tr><td style="padding:26px 28px 24px;">'.$eyebrowHtml.$headingHtml.'<div style="'.$baseStyle.';color:#273044;">'.$bodyHtml.'</div></td></tr>'.($footer !== '' ? '<tr><td style="padding:18px 28px;background:#f7f9fb;color:#657084;font-size:13px;line-height:1.5;border-top:1px solid #dfe5ec;">'.$footerHtml.'</td></tr>' : '').'</table></td></tr></table></div>';
    }
}
