<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class MailOfferPricePrefillService
{
    public static function validatePost(array $post): void
    {
        if(($post['mail_offer_prefilled']??'')!=='1')return;
        $type=($post['spot_request_type']??'')==='ftl'?'ftl':'ltl';
        $relations=$post['spot_request_'.$type.'_relations']??[];
        if(!is_array($relations)||!$relations)throw new \InvalidArgumentException('Bitte die Transportrelation der Mailanfrage ergänzen.');
        foreach($relations as $relation)foreach(['sender','recipient'] as $side){
            $stops=is_array($relation)?($relation[$side.'_stops']??[]):[];
            if(!is_array($stops)||!$stops)throw new \InvalidArgumentException('Bitte Abhol- und Lieferland der Mailanfrage ergänzen.');
            foreach($stops as $stop)if(!is_array($stop)||!is_string($stop['country']??null)||!preg_match('/^[A-Z]{2}$/D',$stop['country'])){
                throw new \InvalidArgumentException('Bitte fehlende Abhol- und Lieferländer ergänzen. Aus der Mail wurde kein Land vorbelegt.');
            }
        }
    }
    public static function load(PDO $pdo,array $session,array $query,int $actor): array
    {
        $empty=['customer_id'=>0,'contact_id'=>0,'type'=>'ltl','note'=>'','loading_date_from'=>'','loading_date_to'=>'','ltl'=>[],'ftl'=>[],'offer_id'=>0];
        if(empty($query['mail_offer_token']))return $empty;
        \App\Tenancy\LegacyOfferAccess::requireLegacy();
        $review=MailOfferSessionService::get($session,(string)$query['mail_offer_token'],$actor);
        if($review['offer_id']<1)throw new \DomainException('Bitte zuerst den Angebotsentwurf speichern.');
        MailOfferSourceService::selection($pdo,$actor,$review['mail']);
        $s=$pdo->prepare('SELECT customer_id,customer_contact_id,offer_number FROM offers WHERE id=? AND created_by=?');$s->execute([$review['offer_id'],$actor]);$offer=$s->fetch(PDO::FETCH_ASSOC);
        if(!$offer)throw new \DomainException('Der zugehörige Angebotsentwurf ist nicht verfügbar.');
        $type=($query['mail_type']??'ltl')==='ftl'?'ftl':'ltl';
        $blankStop=array_fill_keys(['name','street','country','zip','city'],'');
        $blankRelation=['preserve_missing_countries'=>true,'sender_stops'=>[$blankStop],'recipient_stops'=>[$blankStop],'quantity'=>'','trailer'=>'','loading_type'=>'define',
            'positions'=>[array_fill_keys(['quantity','loading_unit_code','dimensions','height_cm','weight_kg','price'],'')]];
        return ['customer_id'=>(int)$offer['customer_id'],'contact_id'=>(int)$offer['customer_contact_id'],'type'=>$type,
            'note'=>'Zu Angebotsentwurf '.(trim((string)($offer['offer_number'] ?? '')) ?: 'ohne Angebotsnummer')."\n".MailOfferDataService::note($review),
            'loading_date_from'=>$review['analysis']['loading_date_from'],'loading_date_to'=>$review['analysis']['loading_date_to'],
            'ltl'=>array_map(static fn(array $r):array=>$r+['preserve_missing_countries'=>true],MailOfferDataService::relations($review,'ltl'))?:[$blankRelation],'ftl'=>array_map(static fn(array $r):array=>$r+['preserve_missing_countries'=>true],MailOfferDataService::relations($review,'ftl'))?:[$blankRelation],'offer_id'=>$review['offer_id']];
    }
}
