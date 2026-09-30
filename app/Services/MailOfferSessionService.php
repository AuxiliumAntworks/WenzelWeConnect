<?php
declare(strict_types=1);
namespace App\Services;

/** Short-lived, actor/workspace-bound review state; no AI result is trusted from hidden inputs. */
final class MailOfferSessionService
{
    public static function start(array &$session,int $actor,array $mail): string
    {
        foreach ($session['mail_offer_reviews'] ?? [] as $key=>$row) {
            if (($row['expires'] ?? 0)<time()) { unset($session['mail_offer_reviews'][$key]); }
        }
        if (count($session['mail_offer_reviews'] ?? []) >= 8) { array_shift($session['mail_offer_reviews']); }
        $token=bin2hex(random_bytes(24));
        $session['mail_offer_reviews'][$token]=['actor'=>$actor,'workspace'=>$session['tenant_workspace']??null,'expires'=>time()+7200,'mail'=>$mail,'analysis'=>null,'clarification'=>'','selected'=>[],'block_template_id'=>0,'prepared'=>false,'offer_id'=>0];
        return $token;
    }
    public static function get(array $session,string $token,int $actor): array
    {
        $row=$session['mail_offer_reviews'][$token]??null;
        if (!preg_match('/^[a-f0-9]{48}$/D',$token) || !is_array($row) || $row['actor']!==$actor || $row['expires']<time() || $row['workspace']!==($session['tenant_workspace']??null)) {
            throw new \DomainException('Die Mailbearbeitung ist abgelaufen oder der Arbeitskontext hat sich geändert. Bitte erneut aus der Mail starten.');
        }
        return $row;
    }
    public static function confirm(array $review,array $input,array $templates): array
    {
        if (!is_array($review['analysis'])) { throw new \InvalidArgumentException('Bitte zuerst die Mail mit KI analysieren.'); }
        if (($input['reviewed']??'')!=='1') { throw new \InvalidArgumentException('Bitte Angaben und Angebotsvorlage prüfen und bestätigen.'); }
        $raw=$input['block_template_id']??'';
        if(!is_string($raw)||!ctype_digit($raw)||!isset($templates[(int)$raw])||empty($templates[(int)$raw]['available']))throw new \InvalidArgumentException('Bitte eine vollständige aktive Angebotsvorlage auswählen.');
        $template=$templates[(int)$raw];
        $selected=array_map('intval',array_column($template['blocks'],'id'));
        $suggested=array_values(array_filter(array_column($review['analysis']['services'],'block_id')));
        if(array_diff($suggested,$selected)&&(($input['resolved']??'')!=='1'||!is_string($input['clarification']??null)||trim($input['clarification'])===''))throw new \InvalidArgumentException('Die Vorlage deckt nicht alle erkannten Leistungen ab. Bitte eine passende Vorlage wählen oder die abweichende Zuordnung in der Klarstellung begründen und bestätigen.');
        $answer=$input['clarification']??'';
        if(!is_string($answer)||!mb_check_encoding($answer,'UTF-8')||mb_strlen($answer)>6000)throw new \InvalidArgumentException('Die Klarstellung darf höchstens 6.000 Zeichen enthalten.');
        if($review['analysis']['questions'] && (trim($answer)===''||($input['resolved']??'')!=='1'))throw new \InvalidArgumentException('Bitte die Rückfragen beantworten und die manuelle Klärung bestätigen oder erneut analysieren.');
        if(trim($answer)!==trim($review['clarification']) && ($input['resolved']??'')!=='1')throw new \InvalidArgumentException('Die Klarstellung wurde geändert. Bitte erneut analysieren oder die manuelle Prüfung bestätigen.');
        $review['clarification']=trim($answer);$review['selected']=array_values(array_intersect($suggested,$selected));$review['block_template_id']=(int)$raw;$review['template_name']=$template['name'];$review['template_fingerprint']=$template['fingerprint'];$review['prepared']=true;
        return $review;
    }
}
