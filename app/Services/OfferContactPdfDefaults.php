<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DatabaseSchema;
use PDO;

/** Stored template defaults and optional cover use of saved offer role selections. */
final class OfferContactPdfDefaults
{
    public const LABELS = ['processor'=>'Innendienst vorauswählen','sales'=>'Kundenbetreuer vorauswählen','dispatcher'=>'Disponent vorauswählen','area_lead'=>'Bereichsleitung vorauswählen','dispatcher_mail'=>'Disponenten-Auftragsmails vorauswählen','cover_roles'=>'Ansprechpartner-Auswahl am Deckblatt beachten'];

    public static function values(mixed $raw): array
    {
        if ($raw === null || $raw === '') return [];
        if (is_string($raw)) $raw=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($raw) || array_diff(array_keys($raw),[...array_keys(self::LABELS),'processor_label','cover_processor_label'])) throw new \InvalidArgumentException('Ungültige Kontakt-Vorauswahl.');
        $values=[];
        foreach(self::LABELS as $key=>$label) {
            $value=$raw[$key]??null;
            if ($value===null || $value==='') continue;
            if (!in_array($value,[0,1,'0','1'],true)) throw new \InvalidArgumentException('Ungültige Kontakt-Vorauswahl.');
            $values[$key]=(int)$value;
        }
        foreach (['processor_label','cover_processor_label'] as $key) {
            if (!array_key_exists($key,$raw)) continue;
            $label=$raw[$key];
            if (!is_string($label) || !mb_check_encoding($label,'UTF-8') || mb_strlen($label)>160 || preg_match('/[\x00-\x1F\x7F]/u',$label)) throw new \InvalidArgumentException('Ungültige PDF-Bezeichnung für Innendienst (maximal 160 Zeichen).');
            $values[$key]=trim($label);
        }
        return $values;
    }

    public static function forTemplate(PDO $pdo,int $template): array
    {
        if ($template<1 || !DatabaseSchema::hasColumn($pdo,'offer_templates','pdf_contact_defaults_json')) return [];
        $q=$pdo->prepare('SELECT pdf_contact_defaults_json FROM offer_templates WHERE id=?');$q->execute([$template]);
        $raw=$q->fetchColumn();return $raw===false?[]:self::values($raw);
    }

    public static function processorLabel(array $values): string
    {
        return trim((string)($values['processor_label']??'')) ?: 'Innendienst';
    }

    public static function processorLabelForOffer(PDO $pdo, int $offerId): string
    {
        if (!DatabaseSchema::hasColumn($pdo,'offer_templates','pdf_contact_defaults_json') || !DatabaseSchema::hasColumn($pdo,'offers','template_id')) return 'Innendienst';
        $q=$pdo->prepare('SELECT t.pdf_contact_defaults_json FROM offers o JOIN offer_templates t ON t.id=o.template_id WHERE o.id=?');
        $q->execute([$offerId]);$raw=$q->fetchColumn();
        return self::processorLabel(self::values($raw===false?null:$raw));
    }

    public static function processorLabelFromStand(array $stand): string
    {
        $template=$stand['catalogs']['template'][(int)($stand['content']['offer']['template_id']??0)]??[];
        return self::processorLabel(self::values($template['pdf_contact_defaults_json']??null));
    }

    public static function coverProcessorLabel(array $values): string
    {
        return trim((string)($values['cover_processor_label']??'')) ?: 'Innendienst';
    }

    public static function coverContacts(PDO $pdo,array $offer): array
    {
        $id=(int)($offer['id']??0);
        $roles=(self::forTemplate($pdo,(int)($offer['template_id']??0))['cover_roles']??0)===1
            ? (OfferContactPdfService::stored($pdo,$id)??[]) : [];
        $contacts=[];
        foreach(['processor','sales'] as $role) {
            $contacts[]=array_key_exists($role,$roles)
                ? ($roles[$role]===1 ? OfferContactAssignmentService::contactByRole($id,$role,$pdo) : null)
                : OfferContactAssignmentService::visibleContactByRole($id,$role,$pdo);
        }
        return $contacts;
    }

    public static function capturedCoverRoles(array $stand): array
    {
        $offer=$stand['content']['offer'];
        $template=$stand['catalogs']['template'][(int)($offer['template_id']??0)]??[];
        if ((self::values($template['pdf_contact_defaults_json']??null)['cover_roles']??0)!==1) return [];
        $raw=$offer['contact_pdf_roles_json']??null;
        if ($raw===null || $raw==='') return [];
        try {$raw=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}
        catch (\JsonException $e) {throw new \DomainException('Ungültige Deckblatt-Kontaktauswahl.',0,$e);}
        if (!is_array($raw)) throw new \DomainException('Ungültige Deckblatt-Kontaktauswahl.');
        $roles=[];
        foreach(['processor','sales'] as $role) if(array_key_exists($role,$raw)) {
            if (!in_array($raw[$role],[0,1,'0','1',false,true],true)) throw new \DomainException('Ungültige Deckblatt-Kontaktauswahl.');
            $roles[$role]=(int)$raw[$role];
        }
        return $roles;
    }

    public static function form(PDO $pdo,int $offerId,array $offer,array $mailContexts): array
    {
        $base=OfferContactPdfService::forForm($pdo,$offerId);
        $explicit=OfferContactPdfService::stored($pdo,$offerId)!==null;
        $roles=$base;$hidden=OfferOrderMailPdfService::stored($pdo,$offerId);
        $defaults=self::forTemplate($pdo,(int)($offer['template_id']??0));
        if (!$explicit) {
            foreach(OfferContactPdfService::LABELS as $role=>$label) if(array_key_exists($role,$defaults))$roles[$role]=$defaults[$role];
            if (($defaults['dispatcher_mail']??1)===0) $hidden=OfferOrderMailPdfService::normalize(array_column($mailContexts,'email'));
        }
        return ['contactPdfBaseRoles'=>$base,'contactDefaultsExplicit'=>$explicit,'contactPdfRoles'=>$roles,'hiddenOrderMails'=>$hidden];
    }

    /**
     * Nutzerauftrag 26.11.2026: Benutzervorbelegung vor Vorlagenwerten. Als ausdrückliche Auswahl markiert, damit
     * ein Vorlagenwechsel im Formular die Rollen nicht zurücksetzt.
     */
    public static function withUserDefaults(array $form,array $userRoles): array
    {
        foreach(OfferContactPdfService::LABELS as $role=>$label) if(array_key_exists($role,$userRoles)) $form['contactPdfRoles'][$role]=$userRoles[$role]?1:0;
        $form['contactPdfBaseRoles']=$form['contactPdfRoles'];$form['contactDefaultsExplicit']=true;
        return $form;
    }
}
