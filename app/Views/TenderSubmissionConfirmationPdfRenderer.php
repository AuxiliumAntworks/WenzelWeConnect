<?php
declare(strict_types=1);
namespace App\Views;

use App\Tenancy\TenantDesignCatalog;

/** Inhalte der Versandbestätigung (Nutzerauftrag 30.11.2026); alle Werte escaped, keine HTML-Übernahme aus Daten. */
final class TenderSubmissionConfirmationPdfRenderer
{
    public static function render(array $data): array
    {
        $design=TenantDesignCatalog::validate($data['design'],true);
        $e=static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $text=static function(mixed $value,string $empty='Nicht angegeben') use ($e):string {
            $value=trim((string)$value);
            $value=preg_replace_callback('/[^\s]{35,}/u',static fn(array $m):string=>implode("\u{200B}",mb_str_split($m[0],25,'UTF-8')),$value);
            return nl2br($e($value===''?$empty:$value));
        };
        $date=static function(?string $value):string{$ts=$value?strtotime($value):false;return $ts?date('d.m.Y H:i',$ts).' Uhr':'Nicht angegeben';};
        $size=static function(?int $bytes):string{
            if($bytes===null)return '–';
            if($bytes<1024)return $bytes.' B';
            if($bytes<1048576)return number_format($bytes/1024,1,',','.').' KB';
            return number_format($bytes/1048576,1,',','.').' MB';
        };
        $hash=static fn(string $sha):string=>$sha===''?'–':implode("\u{200B}",str_split($sha,16));
        $manual=$data['kind']==='submission';
        $channels=['portal'=>'Ausschreibungsportal','email'=>'E-Mail','other'=>'Sonstiger Weg'];
        $t=$data['tender'];
        // Nutzerentscheidung 30.11.2026: E-Mail in derselben Zeile nach dem Namen.
        $withMail=static function(mixed $name,mixed $mail):string{$name=trim((string)$name);$mail=trim((string)$mail);return implode(' · ',array_filter([$name,$mail],static fn(string $v):bool=>$v!==''));};
        $recipient=['Kunde'=>$t['customer_name'],'Ansprechpartner'=>$withMail($data['contact_name'],$data['contact_email'])];
        $actor=$withMail($data['actor_name'],$data['actor_email']);
        if($manual){
            $dispatch=['Abgabeweg'=>$channels[$data['channel']]??$data['channel'],'Abgabezeitpunkt'=>$date($data['sent_at'])];
            if($data['destination']!=='')$dispatch['Ziel']=$data['destination'];
            if($data['reference']!=='')$dispatch['Externer Nachweis']=$data['reference'];
            $dispatch+=['Erfasst am'=>$date($data['recorded_at']),'Bearbeiter'=>$actor];
        }else{
            $dispatch=['Versandzeitpunkt'=>$date($data['sent_at']),'Versandnummer'=>$data['reference'],'Betreff'=>$data['subject'],
                'Absenderpostfach'=>$data['sender']??'Nicht erfasst','Bearbeiter'=>$actor];
            if($data['link'])$dispatch['Downloadlink gültig bis']=$date($data['link']['expires_at']).($data['link']['revoked_at']?"\nWiderrufen am ".$date($data['link']['revoked_at']):'');
        }
        ob_start(); require __DIR__.'/tenders/pdf/submission-confirmation-styles.php'; $css=ob_get_clean();
        ob_start(); require __DIR__.'/tenders/pdf/submission-confirmation.php'; $html=ob_get_clean();
        $footer=(new ViewRenderer())->render('offers/pdf/footer',['left'=>$data['tenant_name'].' · Versandbestätigung Ausschreibung #'.(int)$t['id'],
            'dark'=>$design['pdf_footer_dark_color'],'accent'=>$design['pdf_footer_accent_color'],'fontSize'=>8]);
        return [$css,$html,$footer];
    }
}
