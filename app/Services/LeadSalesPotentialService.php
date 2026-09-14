<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

final class LeadSalesPotentialService
{
    public const PERIODS = ['year'=>'pro Jahr','month'=>'pro Monat','week'=>'pro Woche'];
    public const OFFER_TYPES = ['daily_prices'=>'Tagespreise','offers'=>'Angebote','tenders'=>'Ausschreibungen'];

    public static function ready(PDO $pdo): bool
    {
        $columns = DatabaseSchema::columns($pdo,'leads');
        return isset($columns['expected_revenue'],$columns['expected_revenue_period'],$columns['offer_types_json']);
    }

    public static function normalize(array $input): array
    {
        $amount = $input['expected_revenue'] ?? '';
        if (!is_string($amount) && !is_int($amount)) throw new DomainException('Bitte einen gültigen erwarteten Umsatz eingeben.');
        $amount = trim((string)$amount);
        if ($amount !== '') {
            if (str_contains($amount,',')) {
                if (!preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,2})?$/D',$amount)) throw new DomainException('Umsatz bitte mit höchstens zwei Nachkommastellen eingeben.');
                $amount = str_replace(',','.',str_replace('.','',$amount));
            } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $amount)) {
                $amount = str_replace('.', '', $amount);
            }
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/D',$amount)) throw new DomainException('Umsatz bitte als positiven Betrag mit höchstens zwei Nachkommastellen eingeben.');
            [$whole,$fraction] = array_pad(explode('.',$amount,2),2,'');
            $whole = ltrim($whole,'0') ?: '0';
            if (strlen($whole)>13) throw new DomainException('Der erwartete Umsatz ist zu groß.');
            $amount = $whole.'.'.str_pad($fraction,2,'0');
        }
        $period = $input['expected_revenue_period'] ?? 'year';
        if (!is_string($period) || !isset(self::PERIODS[$period])) throw new DomainException('Bitte pro Jahr, pro Monat oder pro Woche auswählen.');
        $types = $input['offer_types'] ?? [];
        if (!is_array($types)) throw new DomainException('Bitte gültige Angebotsarten auswählen.');
        foreach ($types as $type) if (!is_string($type) || !isset(self::OFFER_TYPES[$type])) throw new DomainException('Die ausgewählte Angebotsart ist ungültig.');
        $types = array_values(array_intersect(array_keys(self::OFFER_TYPES),$types));
        return ['expected_revenue'=>$amount !== '' ? $amount : null,'expected_revenue_period'=>$period,'offer_types'=>$types];
    }

    /** Missing marker means an older or unrelated form must preserve these values. */
    public static function fromPost(PDO $pdo,array $post): ?array
    {
        if (!isset($post['sales_potential_present'])) return null;
        if (!self::ready($pdo)) throw new DomainException('Die Umsatzplanung ist noch nicht verfügbar. Bitte die Administration informieren.');
        return self::normalize($post);
    }

    /** Called within the transaction that saves the lead master data. */
    public static function save(PDO $pdo,int $leadId,?array $values): void
    {
        if ($values === null) return;
        if (!$pdo->inTransaction()) throw new \LogicException('Lead sales potential requires the lead save transaction.');
        $values = self::normalize($values);
        $stmt = $pdo->prepare('UPDATE leads SET expected_revenue=:amount,expected_revenue_period=:period,offer_types_json=:types WHERE id=:id');
        $stmt->execute([':amount'=>$values['expected_revenue'],':period'=>$values['expected_revenue_period'],':types'=>json_encode($values['offer_types'],JSON_THROW_ON_ERROR),':id'=>$leadId]);
    }

    public static function formData(PDO $pdo,array $lead): array
    {
        $types = json_decode((string)($lead['offer_types_json'] ?? '[]'),true);
        $period = (string)($lead['expected_revenue_period'] ?? 'year');
        return ['ready'=>self::ready($pdo),'amount'=>(string)($lead['expected_revenue'] ?? ''),'period'=>isset(self::PERIODS[$period])?$period:'year','types'=>is_array($types)?array_values(array_intersect(array_keys(self::OFFER_TYPES),$types)):[]];
    }

    public static function summary(array $data): array
    {
        $amount = (string)($data['amount'] ?? '');
        return ['revenue'=>$amount !== '' ? number_format((float)$amount,2,',','.').' EUR '.(self::PERIODS[$data['period']] ?? '') : 'Nicht angegeben',
            'types'=>implode(', ',array_map(fn($type)=>self::OFFER_TYPES[$type],$data['types'] ?? [])) ?: 'Nicht angegeben'];
    }

    /** The PDF section is shown only when both revenue and offer types are defined. */
    public static function pdfSummary(array $lead): ?array
    {
        try {
            $values = self::normalize([
                'expected_revenue'=>(string)($lead['expected_revenue'] ?? ''),
                'expected_revenue_period'=>$lead['expected_revenue_period'] ?? 'year',
                'offer_types'=>json_decode((string)($lead['offer_types_json'] ?? '[]'), true),
            ]);
        } catch (DomainException) { return null; }
        if ($values['expected_revenue'] === null || !$values['offer_types']) return null;
        return self::summary(['amount'=>$values['expected_revenue'], 'period'=>$values['expected_revenue_period'], 'types'=>$values['offer_types']]);
    }
}
