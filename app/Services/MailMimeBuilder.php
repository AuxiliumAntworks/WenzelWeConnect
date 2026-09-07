<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class MailMimeBuilder
{
    public static function text(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $cc = '', string $bcc = '', bool $includeHeaders = true, bool $html = false): array {
        $headers = [];
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'From: ' . mb_encode_mimeheader($fromName ?: $fromEmail, 'UTF-8') . ' <' . $fromEmail . '>';
        $headers[] = 'To: ' . $to;
        if ($replyTo !== '') { $headers[] = 'Reply-To: ' . $replyTo; }
        if ($cc !== '') { $headers[] = 'Cc: ' . $cc; }
        if ($bcc !== '' && $includeHeaders) { $headers[] = 'Bcc: ' . $bcc; }
        $headers[] = 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8');
        $headers[] = 'Date: ' . date('r');
        $headers[] = 'Content-Type: '.($html ? 'text/html' : 'text/plain').'; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $message = ($includeHeaders ? implode("\r\n", $headers) . "\r\n\r\n" : implode("\r\n", array_values(array_filter($headers, static fn($h) => !str_starts_with($h, 'Bcc: ')))) . "\r\n\r\n") . $body . "\r\n";
        return [$headers, $message];
    }

    public static function pdf(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $filename, string $pdfBinary, string $cc = '', string $bcc = '', bool $includeHeaders = true, bool $html = false): array {
        $boundary = '=_wenzel_' . bin2hex(random_bytes(12));
        $headers = [];
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'From: ' . mb_encode_mimeheader($fromName ?: $fromEmail, 'UTF-8') . ' <' . $fromEmail . '>';
        $headers[] = 'To: ' . $to;
        if ($replyTo !== '') { $headers[] = 'Reply-To: ' . $replyTo; }
        if ($cc !== '') { $headers[] = 'Cc: ' . $cc; }
        if ($bcc !== '' && $includeHeaders) { $headers[] = 'Bcc: ' . $bcc; }
        $headers[] = 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8');
        $headers[] = 'Date: ' . date('r');
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
    
        $message = '';
        if ($includeHeaders) {
            $message .= implode("\r\n", $headers) . "\r\n";
        } else {
            $bodyHeaders = $headers;
            $bodyHeaders = array_values(array_filter($bodyHeaders, static fn($h) => !str_starts_with($h, 'Bcc: ')));
            $message .= implode("\r\n", $bodyHeaders) . "\r\n";
        }
        $message .= "\r\n";
        $message .= '--'.$boundary."\r\n";
        $message .= 'Content-Type: '.($html ? 'text/html' : 'text/plain').'; charset=UTF-8'."\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$body."\r\n";
        $message .= '--'.$boundary."\r\n";
        $message .= 'Content-Type: application/pdf; name="'.addslashes($filename).'"' . "\r\n";
        $message .= 'Content-Transfer-Encoding: base64' . "\r\n";
        $message .= 'Content-Disposition: attachment; filename="'.addslashes($filename).'"' . "\r\n\r\n";
        $message .= chunk_split(base64_encode($pdfBinary)) . "\r\n";
        $message .= '--'.$boundary.'--' . "\r\n";
        return [$headers, $message];
    }

    public static function attachments(string $to,string $subject,string $body,string $fromEmail,string $fromName,string $replyTo,array $attachments,string $cc='',string $bcc='',bool $includeHeaders=true,bool $html=true): array
    {
        $sanitizeHeader = [\App\Services\MailHeaderSanitizer::class, 'sanitize'];
        $to=$sanitizeHeader($to);$subject=$sanitizeHeader($subject);$fromEmail=$sanitizeHeader($fromEmail);$fromName=$sanitizeHeader($fromName);$replyTo=$sanitizeHeader($replyTo);$cc=$sanitizeHeader($cc);$bcc=$sanitizeHeader($bcc);
        $boundary='=_wenzel_multi_'.bin2hex(random_bytes(12)); $relatedBoundary='=_wenzel_related_'.bin2hex(random_bytes(12)); $headers=['MIME-Version: 1.0','From: '.mb_encode_mimeheader($fromName?:$fromEmail,'UTF-8').' <'.$fromEmail.'>','To: '.$to];
        if($replyTo!=='')$headers[]='Reply-To: '.$replyTo;if($cc!=='')$headers[]='Cc: '.$cc;if($bcc!==''&&$includeHeaders)$headers[]='Bcc: '.$bcc;$headers[]='Subject: '.mb_encode_mimeheader($subject,'UTF-8');$headers[]='Date: '.date('r');$headers[]='Content-Type: multipart/mixed; boundary="'.$boundary.'"';
        $message=implode("\r\n",array_values(array_filter($headers,static fn($h)=>$includeHeaders||!str_starts_with($h,'Bcc: '))))."\r\n\r\n";
        $inlineAttachments=array_values(array_filter($attachments,static fn($a): bool=>!empty($a['inline'])&&!empty($a['content_id'])));
        $fileAttachments=array_values(array_filter($attachments,static fn($a): bool=>empty($a['inline'])||empty($a['content_id'])));
        if($inlineAttachments){
            $message.='--'.$boundary."\r\nContent-Type: multipart/related; boundary=\"".$relatedBoundary."\"\r\n\r\n";
            $message.='--'.$relatedBoundary."\r\nContent-Type: ".($html?'text/html':'text/plain')."; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$body."\r\n";
            foreach($inlineAttachments as $a){$name=str_replace(['"',"\r","\n"],'_',basename((string)$a['name']));$mime=(string)($a['mime']?:'application/octet-stream');$cid=str_replace(['<','>',"\r","\n"],'',(string)$a['content_id']);$message.='--'.$relatedBoundary."\r\nContent-Type: ".$mime.'; name="'.$name."\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <".$cid.">\r\nContent-Disposition: inline; filename=\"".$name."\"\r\n\r\n".chunk_split(base64_encode((string)$a['content']))."\r\n";}
            $message.='--'.$relatedBoundary."--\r\n";
        }else{
            $message.='--'.$boundary."\r\nContent-Type: ".($html?'text/html':'text/plain')."; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$body."\r\n";
        }
        foreach($fileAttachments as $a){$name=str_replace(['"',"\r","\n"],'_',basename((string)$a['name']));$mime=(string)($a['mime']?:'application/octet-stream');$message.='--'.$boundary."\r\nContent-Type: ".$mime.'; name="'.$name."\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"".$name."\"\r\n\r\n".chunk_split(base64_encode((string)$a['content']))."\r\n";}
        $message.='--'.$boundary."--\r\n";return[$headers,$message];
    }

    public static function extractInlineImages(string $html): array
    {
        if ($html === '' || stripos($html, 'data:image/') === false) { return [$html, []]; }
        $inline = [];
        $totalBytes = 0;
        $result = preg_replace_callback('~(<img\b[^>]*?\bsrc\s*=\s*["\'])data:image/(png|jpe?g|gif|webp);base64,([^"\']+)(["\'])~iu', static function (array $match) use (&$inline, &$totalBytes): string {
            $encoded = preg_replace('/\s+/', '', html_entity_decode((string)$match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
            $binary = base64_decode($encoded, true);
            if ($binary === false || $binary === '') { throw new RuntimeException('Ein Bild im Mailinhalt enthält ungültige Bilddaten.'); }
            $bytes = strlen($binary);
            if ($bytes > 3 * 1024 * 1024) { throw new RuntimeException('Bilder im Mailinhalt dürfen jeweils maximal 3 MB groß sein.'); }
            $hash = hash('sha256', $binary);
            $mimePart = strtolower((string)$match[2]);
            $mime = in_array($mimePart, ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/'.$mimePart;
            $extension = $mime === 'image/jpeg' ? 'jpg' : $mimePart;
            if (!isset($inline[$hash])) {
                if (count($inline) >= 10 || $totalBytes + $bytes > 15 * 1024 * 1024) { throw new RuntimeException('Die Bilder im Mailinhalt überschreiten die zulässige Gesamtgröße.'); }
                $totalBytes += $bytes;
                $contentId = 'wemail-inline-'.substr($hash, 0, 24).'@wenzel-logistics.com';
                $inline[$hash] = ['name'=>'Inline-Bild-'.(count($inline) + 1).'.'.$extension, 'mime'=>$mime, 'content'=>$binary, 'inline'=>true, 'content_id'=>$contentId];
            }
            return (string)$match[1].'cid:'.$inline[$hash]['content_id'].(string)$match[4];
        }, $html);
        return [$result ?? $html, array_values($inline)];
    }
}
