<?php
declare(strict_types=1);

namespace App\Services;


final class LeadMailMessageService
{
    public static function sourceReference(int $userId,array $message,int $mailboxId=0,string $mailboxAddress=''): string
    {
        $stable=trim((string)($message['internetMessageId']??''));
        if($stable==='')$stable=trim((string)($message['id']??''));
        if($mailboxId>0){
            return 'mbx'.$mailboxId.':'.hash('sha256',$stable);
        }
        $mailboxAddress=mb_strtolower(trim($mailboxAddress),'UTF-8');
        if($mailboxAddress!==''){
            return 'mailbox:'.hash('sha256',$mailboxAddress).':'.hash('sha256',$stable);
        }
        return 'u'.$userId.':'.hash('sha256',$stable);
    }

    public static function plainText(string $html): string
    {
        // strip_tags() removes the tags themselves, but otherwise leaves the
        // contents of style/script blocks in the visible mail text.
        $html=preg_replace('/<(style|script|head|template|noscript)\b[^>]*>.*?<\/\1\s*>/is','',$html) ?? $html;
        $html=preg_replace('/<!--.*?-->/s','',$html) ?? $html;
        $html=preg_replace('/<\s*br\s*\/?\s*>/i',"\n",$html) ?? $html;
        $html=preg_replace('/<\/(p|div|li|tr|h[1-6])\s*>/i',"\n",$html) ?? $html;
        $html=preg_replace('/<\/(td|th)\s*>/i',"\t",$html) ?? $html;
        $text=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $text=str_replace(["\r\n","\r","\u{00A0}"],["\n","\n",' '],$text);
        $text=preg_replace('/[ \t]+/',' ',$text) ?? $text;
        $text=preg_replace('/ *\n */',"\n",$text) ?? $text;
        $text=preg_replace('/\n{3,}/',"\n\n",$text) ?? $text;
        return trim($text);
    }

    public static function entryText(array $message): string
    {
        $subject=trim((string)($message['subject']??''));
        $from=\App\Services\GraphMailMessageService::addressText(is_array($message['from']??null)?$message['from']:null);
        $to=\App\Services\GraphMailMessageService::recipientsText(is_array($message['toRecipients']??null)?$message['toRecipients']:[]);
        $cc=\App\Services\GraphMailMessageService::recipientsText(is_array($message['ccRecipients']??null)?$message['ccRecipients']:[]);
        $mailDate=\App\Services\GraphMailMessageService::dateToDatabase((string)($message['receivedDateTime']??''));
        $body=is_array($message['body']??null)?$message['body']:[];
        $content=(string)($body['content']??'');
        $contentType=strtolower((string)($body['contentType']??''));
        $plain=$contentType==='html'?\App\Services\LeadMailMessageService::plainText($content):trim($content);
        $lines=[];
        $lines[]='E-Mail aus Outlook importiert';
        if($subject!=='')$lines[]='Betreff: '.$subject;
        if($from!=='')$lines[]='Von: '.$from;
        if($to!=='')$lines[]='An: '.$to;
        if($cc!=='')$lines[]='CC: '.$cc;
        if($mailDate)$lines[]='Datum: '.date('d.m.Y H:i',strtotime($mailDate));
        if($plain!==''){$lines[]='';$lines[]=$plain;}
        return trim(implode("\n",$lines));
    }

    public static function importMode(?string $value, bool $legacyWithAttachments = true): string
    {
        $value = trim((string)$value);
        return in_array($value, ['eml', 'mail_with_attachments', 'mail_only', 'attachments_only'], true)
            ? $value
            : ($legacyWithAttachments ? 'mail_with_attachments' : 'mail_only');
    }
}
