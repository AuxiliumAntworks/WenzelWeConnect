<?php
declare(strict_types=1);

namespace App\Views;


final class UserSignatureRenderer
{
    public static function defaultHtml(): string {
        return '<table cellpadding="0" cellspacing="0" border="0" style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.35;color:#111429;">
  <tr>
    <td style="padding:0;vertical-align:top;">
      <img src="{logo_url:70}" alt="Wenzel Logistics" height="70" style="display:block;height:70px;width:auto;max-width:none;border:0;margin:0 0 12px 0;">
      <div style="font-size:15px;font-weight:bold;color:#111429;">{name}</div>
      <div style="color:#657080;">{position}</div>
      <div style="margin-top:8px;color:#111429;">{company}</div>
      <div style="margin-top:8px;">
        <span style="color:#657080;">T</span> {user.phone}<br>
        <span style="color:#657080;">M</span> {user.mobile}<br>
        <span style="color:#657080;">E</span> <a href="mailto:{email}" style="color:#111429;text-decoration:none;">{email}</a><br>
        <span style="color:#657080;">W</span> <a href="{url}" style="color:#111429;text-decoration:none;">{website}</a>
      </div>
      <div style="margin-top:8px;color:#657080;">{office}</div>
      <div style="margin-top:8px;color:#657080;">{extra}</div>
    </td>
  </tr>
</table>';
    }

    public static function styleAttribute(string $attrs, string $appendStyle): string {
        if (preg_match('/\sstyle\s*=\s*"([^"]*)"/i', $attrs, $match)) {
            $style = rtrim(trim((string)$match[1]), ';');
            if (stripos($style, 'margin:0 0 8px 0') !== false || stripos($style, 'margin: 0 0 8px 0') !== false) {
                return $attrs;
            }
            return preg_replace('/\sstyle\s*=\s*"[^"]*"/i', ' style="'.$style.'; '.$appendStyle.'"', $attrs, 1) ?? $attrs;
        }
        if (preg_match("/\sstyle\s*=\s*'([^']*)'/i", $attrs, $match)) {
            $style = rtrim(trim((string)$match[1]), ';');
            if (stripos($style, 'margin:0 0 8px 0') !== false || stripos($style, 'margin: 0 0 8px 0') !== false) {
                return $attrs;
            }
            return preg_replace("/\sstyle\s*=\s*'[^']*'/i", ' style="'.$style.'; '.$appendStyle.'"', $attrs, 1) ?? $attrs;
        }
        return $attrs.' style="'.$appendStyle.'"';
    }

    public static function prepareOutlookHtml(string $html): string {
        $html = trim($html);
        if ($html === '') { return ''; }
        $html = str_replace(["\r\n", "\r"], "\n", $html);
        $html = preg_replace('~<p\b([^>]*)>\s*(?:<br\s*/?>)?\s*</p>~i', '<div style="height:8px;line-height:8px;">&nbsp;</div>', $html) ?? $html;
        $html = preg_replace_callback('~<p\b([^>]*)>~i', static function(array $m): string {
            $attrs = \App\Views\UserSignatureRenderer::styleAttribute((string)$m[1], 'margin:0 0 8px 0; line-height:1.45;');
            return '<p'.$attrs.'>';
        }, $html) ?? $html;
        $html = preg_replace('~<hr\b[^>]*>~i', '<div style="height:1px;line-height:1px;border-top:1px solid #dfe5ec;margin:10px 0;">&nbsp;</div>', $html) ?? $html;
        $html = preg_replace('~(<br\s*/?>\s*){3,}~i', '<br><br>', $html) ?? $html;
        return trim($html);
    }

    public static function normalizeTemplateHtml(string $template): string {
        $template = trim($template);
        if ($template === '') { return \App\Views\UserSignatureRenderer::defaultHtml(); }
        $plainProbe = trim(strip_tags(str_replace(['&nbsp;', "\xc2\xa0"], ' ', $template)));
        preg_match_all('/\{([a-z0-9_.]+)(?::\d{1,3})?\}/i', $template, $placeholderMatches);
        $placeholders = array_unique($placeholderMatches[1] ?? []);
        $contentPlaceholders = array_diff($placeholders, ['logo_url', 'photo_url']);
        if ($plainProbe === '' && !$contentPlaceholders) {
            return \App\Views\UserSignatureRenderer::defaultHtml();
        }
        if (function_exists('editorjs_is_json') && editorjs_is_json($template)) {
            $plain = \App\Services\OfferSignatureService::normalizeText(\App\Services\MailEditorService::plain($template));
            return \App\Views\UserSignatureRenderer::prepareOutlookHtml('<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;color:#111429;">'.nl2br(e($plain)).'</div>');
        }
        if ($template === strip_tags($template)) {
            $plain = \App\Services\OfferSignatureService::normalizeText($template);
            return \App\Views\UserSignatureRenderer::prepareOutlookHtml('<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;color:#111429;">'.nl2br(e($plain)).'</div>');
        }
        return \App\Views\UserSignatureRenderer::prepareOutlookHtml($template);
    }

    public static function plain(array $values): string {
        $lines = [];
        foreach (['name','position','company','phone','mobile','email','website','office','extra'] as $key) {
            $value = trim((string)($values[$key] ?? ''));
            if ($value !== '') { $lines[] = $value; }
        }
        return \App\Services\OfferSignatureService::normalizeText(trim(implode("\n", $lines)));
    }
    public static function html(array $values, string $template): string {
        $template = \App\Services\PhoneClearLineService::prepare($template, \App\Services\UserPhoneVariableService::fromValues($values));
        $template = preg_replace('/href=("|\')\{website\}\1/i', 'href=$1{url}$1', $template) ?? $template;
        $logoUrl = e((string)($values['logo_url'] ?? ''));
        $template = preg_replace_callback(
            '~<img\b([^>]*?)src\s*=\s*(["\'])\{logo_url:(\d{1,3})\}\2([^>]*)>~i',
            static function(array $match) use ($logoUrl): string {
                $height = max(10, min(300, (int)$match[3]));
                $attrs = (string)$match[1].(string)$match[4];
                $attrs = preg_replace('~\s(?:width|height)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $attrs) ?? $attrs;
                $hasStyle = false;
                $attrs = preg_replace_callback('~\sstyle\s*=\s*(["\'])(.*?)\1~is', static function(array $styleMatch) use ($height, &$hasStyle): string {
                    $hasStyle = true;
                    $style = preg_replace('~(?:^|;)\s*(?:width|height|max-width)\s*:[^;]*~i', '', (string)$styleMatch[2]) ?? (string)$styleMatch[2];
                    $style = trim($style, " ;\t\n\r\0\x0B");
                    return ' style="'.($style !== '' ? $style.';' : '').'height:'.$height.'px;width:auto;max-width:none;"';
                }, $attrs, 1) ?? $attrs;
                if (!$hasStyle) {
                    $attrs .= ' style="height:'.$height.'px;width:auto;max-width:none;"';
                }
                return '<img'.$attrs.' src="'.$logoUrl.'" height="'.$height.'">';
            },
            $template
        ) ?? $template;
        $template = preg_replace('/\{logo_url:\d{1,3}\}/i', $logoUrl, $template) ?? $template;
        $replace = [];
        foreach (\App\Services\SignatureFieldService::definitions() as $key => $_def) {
            $replace['{'.$key.'}'] = e((string)($values[$key] ?? ''));
            $replace['{'.\App\Services\SignatureFieldService::variableKey($key).'}'] = $replace['{'.$key.'}'];
        }
        $replace += ['{company.website}'=>e((string)($values['website'] ?? '')), '{company.url}'=>e((string)($values['url'] ?? ''))];
        $template = \App\Services\EditorLinkService::resolve($template, array_map(static fn(string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $replace));
        return strtr($template, $replace);
    }

}
