<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferContactRoleService;
use App\Services\OfferPaymentTermsService;
use App\Services\OfferStructureLayout;
use DomainException;
use PDO;

/** Captured commercial customer data; no legacy/global customer fallback or render-time reads. */
final class TenantOfferPdfPaymentTerms
{
    /** Caller has authorized the offer/action and owns the read-only snapshot transaction. */
    public function capture(PDO $pdo,array $stand): array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Payment terms require snapshot transaction');
        TenantOfferPdfLayout::assertStand($stand);
        $tenant=(int)$stand['tenant_id'];$offer=(int)$stand['offer_id'];$customer=(int)($stand['content']['offer']['customer_id']??0);
        // Nutzerauftrag 10.11.2026: Übersteuerung im Angebot im selben Lesestand erfassen.
        $overrideAvailable=OfferPaymentTermsService::overrideAvailable($pdo);
        // Nutzerauftrag 25.11.2026: Zusatztext-Übersteuerung (Migration 549) im selben Lesestand.
        $noteOverride=\App\Services\OfferPaymentNoteOverride::available($pdo);
        $q=$pdo->prepare('SELECT customer_id'.($overrideAvailable?','.implode(',',OfferPaymentTermsService::OVERRIDE_COLUMNS):'').($noteOverride?','.implode(',',\App\Services\OfferPaymentNoteOverride::COLUMNS):'').' FROM offers WHERE tenant_id=? AND id=?');$q->execute([$tenant,$offer]);
        $row=$q->fetch(PDO::FETCH_ASSOC);
        if($customer<1||!$row||(int)$row['customer_id']!==$customer)throw new DomainException('Ungültiger Angebotskunde für Zahlungsbedingungen.');
        $override=$overrideAvailable?OfferPaymentTermsService::overrideFromRow($row):null;
        $paymentStore=new TenantCustomerPaymentTerms($pdo);
        if ($paymentStore->enabled()) {
            $relation=$paymentStore->read($tenant,$customer); $tiers=$relation['tiers'];
        } else {
            if (\App\Core\DatabaseSchema::tableExists($pdo,'tenant_customer_payment_rollout')) throw new DomainException('Mandantenzahlungsbedingungen sind noch nicht aktiviert.');
            $relation=(new TenantCustomerRelation($pdo))->row($tenant,$customer)??[];
            $tiers=(new TenantCustomerRelation($pdo))->tiers($tenant,$customer);
        }
        $defaults=(new TenantCustomerDefaults($pdo))->load($tenant);
        $net=$relation['payment_terms_days']??null;
        $net=$net!==null&&trim((string)$net)!==''?max(0,min(3650,(int)$net)):null;
        $cycle=trim((string)($relation['invoice_cycle']??''));
        if($override!==null){$net=$override['payment_terms_days'];$cycle=$override['invoice_cycle'];$tiers=$override['tiers'];}
        $layout=new OfferStructureLayout(array_column($stand['structure_rules'],null,'area_key'));
        $daily=false;$other=false;
        foreach($stand['structure']['blocks'] as $block){
            if(OfferContactRoleService::isPrimaryDailyPriceBlock($block))$daily=true;
            elseif(OfferContactRoleService::countsAgainstPureDailyPrice($block,$layout))$other=true;
        }
        $values=OfferPaymentTermsService::formatSnapshot($net,$cycle,$tiers,$defaults['customer_default_payment_terms_days'],$defaults['customer_default_invoice_cycle_days'],$daily&&!$other,$override!==null);
        // Nutzerauftrag 25.11.2026: Mandanten-Zusatztext im selben Lesestand erfassen.
        $values[TenantCustomerDefaults::NOTE_KEY]=\App\Services\OfferPaymentNoteOverride::resolve($row,(string)($defaults[TenantCustomerDefaults::NOTE_KEY]??''));
        return ['tenant_id'=>$tenant,'offer_id'=>$offer,'customer_id'=>$customer,'values'=>$values];
    }

    /** Annual introduction only; older captures keep their original stored value. */
    public function introductionInvoiceCycle(array $stand): string
    {
        $values = $this->values($stand);
        if (!array_key_exists('customer.invoice_cycle', $values)) throw new DomainException('Zahlungsbedingungsstand für die Einleitung fehlt.');
        $captured = $stand['payment_terms']['values'];
        if (!array_key_exists('invoice_cycle_resolved_text', $captured)) return $values['customer.invoice_cycle'];
        if (!is_string($captured['invoice_cycle_resolved_text'])) throw new DomainException('Ungültiger Fakturenlauf für die Einleitung.');
        return $captured['invoice_cycle_resolved_text'];
    }

    /** Annual introduction only; stands captured before 25.11.2026 have no additional line. */
    public function introductionNote(array $stand): string
    {
        $this->values($stand);
        $note = $stand['payment_terms']['values'][TenantCustomerDefaults::NOTE_KEY] ?? '';
        if (!is_string($note)) throw new DomainException('Ungültiger Zusatztext für die Einleitung.');
        return trim($note);
    }

    public function values(array $stand): array
    {
        // Older synthetic/unused stands stay compatible until a payment variable is requested.
        if(!isset($stand['payment_terms']))return [];
        $captured=$stand['payment_terms'];
        if(!is_array($captured)||(int)($captured['tenant_id']??0)!==(int)$stand['tenant_id']||(int)($captured['offer_id']??0)!==(int)$stand['offer_id']||(int)($captured['customer_id']??0)!==(int)($stand['content']['offer']['customer_id']??0))throw new DomainException('Fremder Zahlungsbedingungsstand.');
        $values=$captured['values']??null;
        if(!is_array($values))throw new DomainException('Zahlungsbedingungsstand fehlt.');
        foreach(['content','payment_terms_text','invoice_cycle_text'] as $key)if(!is_string($values[$key]??null))throw new DomainException('Ungültiger Zahlungsbedingungswert.');
        return ['offer.payment_terms_content'=>$values['content'],'offer.customer_payment_terms'=>$values['content'],'customer.payment_terms'=>$values['payment_terms_text'],'customer.invoice_cycle'=>$values['invoice_cycle_text']];
    }
}
