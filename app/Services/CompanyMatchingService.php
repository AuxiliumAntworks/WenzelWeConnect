<?php

declare(strict_types=1);

namespace App\Services;

final class CompanyMatchingService
{
    public function match(array $source, array $customers): array
    {
        $sourceNumber = $this->compact((string)($source['customer_number'] ?? ''));
        $sourceUid = $this->compact((string)($source['uid'] ?? ''));
        $sourceName = self::normalizeName((string)($source['name'] ?? ''));
        $ranked = [];

        foreach ($customers as $customer) {
            $number = $this->compact((string)($customer['main_customer_number'] ?? ''));
            $uid = $this->compact((string)($customer['uid_number'] ?? ''));
            if ($sourceNumber !== '' && $sourceNumber === $number) {
                $ranked[] = $this->candidate($customer, 100, 'Kundennummer stimmt exakt überein');
                continue;
            }
            if ($sourceUid !== '' && $sourceUid === $uid) {
                $ranked[] = $this->candidate($customer, 100, 'UID stimmt exakt überein');
                continue;
            }
            $customerName = self::normalizeName((string)($customer['legal_name'] ?: $customer['name'] ?? ''));
            if ($sourceName === '' || $customerName === '') {
                continue;
            }
            $score = $sourceName === $customerName ? 96 : $this->similarity($sourceName, $customerName);
            $method = $sourceName === $customerName ? 'Firmenname stimmt nach Normalisierung überein' : 'Ähnlicher Firmenname';
            if ($this->same((string)($source['zip'] ?? ''), (string)($customer['zip'] ?? ''))) {
                $score += 3;
                $method .= ', PLZ stimmt';
            }
            if ($this->same((string)($source['city'] ?? ''), (string)($customer['city'] ?? ''))) {
                $score += 2;
                $method .= ', Ort stimmt';
            }
            if ($this->same((string)($source['country'] ?? ''), (string)($customer['country_code'] ?? ''))) {
                $score += 1;
            }
            if ($this->domain((string)($source['website'] ?? ''), (string)($source['email'] ?? '')) !== ''
                && $this->domain((string)($source['website'] ?? ''), (string)($source['email'] ?? '')) === $this->domain((string)($customer['website'] ?? ''), (string)($customer['email'] ?? ''))) {
                $score += 4;
                $method .= ', Domain stimmt';
            }
            if ($score >= 68) {
                $ranked[] = $this->candidate($customer, min(100, $score), $method);
            }
        }
        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score'] ?: $a['customer_id'] <=> $b['customer_id']);
        $ranked = array_slice($ranked, 0, 5);
        if ($ranked === []) {
            return ['status' => 'unmatched', 'score' => 0, 'method' => 'Kein ausreichend ähnliches Unternehmen gefunden', 'customer_id' => null, 'candidates' => []];
        }
        $best = $ranked[0];
        $gap = isset($ranked[1]) ? $best['score'] - $ranked[1]['score'] : 100;
        if ($best['score'] >= 95 && $gap >= 4) {
            $status = 'matched';
        } elseif ($best['score'] >= 80 && $gap >= 4) {
            $status = 'review';
        } elseif ($best['score'] >= 80) {
            $status = 'ambiguous';
        } else {
            $status = 'unmatched';
        }
        return ['status' => $status, 'score' => $best['score'], 'method' => $best['method'], 'customer_id' => $status === 'matched' ? $best['customer_id'] : null, 'candidates' => $ranked];
    }

    public static function normalizeName(string $value): string
    {
        $value = mb_strtoupper(trim($value));
        $value = strtr($value, ['Ä' => 'AE', 'Ö' => 'OE', 'Ü' => 'UE', 'ß' => 'SS', '&' => ' UND ']);
        $value = preg_replace('/\b(GMBH|MBH|AG|KG|OG|SE|E\.U\.?|E\.K\.?|LTD|LIMITED|INC|CORP|S\.R\.L\.?|S\.P\.A\.?)\b/u', ' ', $value) ?? $value;
        $value = preg_replace('/\b(CO|COMPANY)\b/u', ' ', $value) ?? $value;
        return trim(preg_replace('/[^A-Z0-9]+/u', ' ', $value) ?? $value);
    }

    private function similarity(string $a, string $b): int
    {
        similar_text($a, $b, $percent);
        $tokensA = array_values(array_filter(explode(' ', $a), static fn (string $v): bool => mb_strlen($v) > 2));
        $tokensB = array_values(array_filter(explode(' ', $b), static fn (string $v): bool => mb_strlen($v) > 2));
        $overlap = count(array_intersect($tokensA, $tokensB));
        $tokenScore = max(count($tokensA), count($tokensB)) > 0 ? ($overlap / max(count($tokensA), count($tokensB))) * 100 : 0;
        return (int)round(max($percent, $tokenScore * 0.9));
    }

    private function candidate(array $customer, int $score, string $method): array
    {
        return ['customer_id' => (int)$customer['id'], 'customer_number' => (string)($customer['main_customer_number'] ?? ''), 'name' => (string)($customer['name'] ?? ''), 'zip' => (string)($customer['zip'] ?? ''), 'city' => (string)($customer['city'] ?? ''), 'score' => $score, 'method' => $method];
    }

    private function compact(string $value): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', mb_strtoupper($value)) ?? '';
    }

    private function same(string $a, string $b): bool
    {
        return $this->compact($a) !== '' && $this->compact($a) === $this->compact($b);
    }

    private function domain(string $website, string $email): string
    {
        $value = trim($website);
        if ($value === '' && str_contains($email, '@')) {
            $value = substr(strrchr($email, '@') ?: '', 1);
        }
        $host = parse_url(str_contains($value, '://') ? $value : 'https://'.$value, PHP_URL_HOST);
        return preg_replace('/^www\./', '', mb_strtolower((string)$host)) ?? '';
    }
}
