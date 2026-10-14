<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Session-bound action link. A signature grants no permission; the writer rechecks the snapshot. */
final class TenantOfferBlockRemovalLink
{
    public static function sign(int $actor,int $tenant,int $offer,int $block,string $workspace,string $revision,string $secret): array
    {
        self::secret($secret);
        $claims=['type'=>'offer_block_removal','actor'=>$actor,'tenant'=>$tenant,'subject'=>$offer,'block'=>$block,'workspace'=>$workspace,'expected'=>$revision];
        self::claims($claims,$actor);
        $context=base64_encode(json_encode($claims,JSON_THROW_ON_ERROR));
        // Lifetime is the originating session/workspace/revision, not an arbitrary wall-clock timeout.
        return ['context'=>$context,'signature'=>hash_hmac('sha256',$context,$secret)];
    }

    public static function verify(array $input,string $secret,int $actor): array
    {
        self::secret($secret);
        foreach(['offer_id','id','tenant','tenant_context','tenant_signature'] as $key) {
            if(!isset($input[$key]) || !is_string($input[$key]))throw new DomainException('Entfernen-Link ungültig. Bitte das Angebot neu öffnen.');
        }
        if(strlen($input['tenant_context'])>2048 || !hash_equals(hash_hmac('sha256',$input['tenant_context'],$secret),$input['tenant_signature'])) {
            throw new DomainException('Entfernen-Link ungültig. Bitte das Angebot neu öffnen.');
        }
        $claims=json_decode(base64_decode($input['tenant_context'],true) ?: '',true);
        if(!is_array($claims))throw new DomainException('Entfernen-Link ungültig.');
        self::claims($claims,$actor);
        if((string)$claims['subject']!==$input['offer_id'] || (string)$claims['block']!==$input['id'] || (string)$claims['tenant']!==$input['tenant']) {
            throw new DomainException('Entfernen-Link gehört nicht zum gewählten Baustein.');
        }
        return $claims;
    }

    private static function claims(array $claims,int $actor): void
    {
        if(($claims['type']??null)!=='offer_block_removal' || $actor<1 || ($claims['actor']??null)!==$actor
            || !is_int($claims['tenant']??null) || $claims['tenant']<1
            || !is_int($claims['subject']??null) || $claims['subject']<1
            || !is_int($claims['block']??null) || $claims['block']<1
            || !is_string($claims['workspace']??null) || $claims['workspace']===''
            || !is_string($claims['expected']??null) || !preg_match('/^[a-f0-9]{64}$/D',$claims['expected'])) {
            throw new DomainException('Entfernen-Link ungültig. Bitte das Angebot neu öffnen.');
        }
    }
    private static function secret(string $secret): void
    {
        if(strlen($secret)<64)throw new DomainException('Entfernen-Link gehört nicht zur aktuellen Sitzung.');
    }
}
