<?php
declare(strict_types=1);
function mailOfferFixture(): array
{
    $stop=['name'=>'','street'=>'','country'=>'','zip'=>'','city'=>''];
    $result=['title'=>'Transport Wien – Graz','summary'=>'Transport von 2 Europaletten; Gewicht insgesamt 400 kg.','loading_date_from'=>'2026-10-02','loading_date_to'=>'',
        'services'=>[['block_id'=>7,'description'=>'Tagespreis für Transport','source'=>'Bitte 2 Europaletten von Wien nach Graz anbieten.']], 'questions'=>[],
        'relations'=>[['type'=>'ltl','sender'=>array_replace($stop,['country'=>'AT','city'=>'Wien']),'recipient'=>array_replace($stop,['country'=>'AT','city'=>'Graz']),
            'positions'=>[['quantity'=>2,'length_cm'=>120,'width_cm'=>80,'height_cm'=>null,'weight_kg'=>400,'loading_unit_code'=>'EUR','description'=>'Gesamtgewicht 400 kg']], 'note'=>'Abholung am 02.10.2026']]];
    $mail=['message_id'=>'synthetic-message','connection_id'=>1,'mailbox_id'=>2,'folder_id'=>'inbox','subject'=>'Bitte Angebot','text'=>'Bitte 2 Europaletten von Wien nach Graz anbieten.',
        'sender'=>['name'=>'Fiktive Kundin','email'=>'fixture@example.invalid'],'has_attachments'=>true,'match'=>['customer_id'=>1,'contact_id'=>2,'label'=>'Kunde erkannt']];
    return ['actor'=>1,'workspace'=>null,'expires'=>time()+7200,'mail'=>$mail,'analysis'=>$result,'clarification'=>'','selected'=>[7],'block_template_id'=>17,'prepared'=>true,'offer_id'=>0];
}

function mailOfferTemplates(): array
{
    return [17=>['id'=>17,'name'=>'Transport Spot vollständig','available'=>true,'fingerprint'=>'fixture-17','blocks'=>[['id'=>7,'name'=>'Frachtkosten Spot'],['id'=>9,'name'=>'Bedingungen']]],
        18=>['id'=>18,'name'=>'Lagerlogistik vollständig','available'=>true,'fingerprint'=>'fixture-18','blocks'=>[['id'=>8,'name'=>'Lagerlogistik']]],
        19=>['id'=>19,'name'=>'Ungültige Vorlage','available'=>false,'fingerprint'=>'fixture-19','blocks'=>[]]];
}
