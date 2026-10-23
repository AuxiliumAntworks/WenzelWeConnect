<?php
declare(strict_types=1);

namespace App\Services;

use App\Views\OfferServiceOptionsRenderer;

/** Read-only filter for the already loaded service catalog. */
final class OfferServiceSearch
{
    public readonly string $query;
    private array $terms;

    public function __construct(mixed $query)
    {
        $this->query = is_string($query) && mb_check_encoding($query, 'UTF-8')
            ? mb_substr(trim($query), 0, 240, 'UTF-8') : '';
        $this->terms = array_unique(preg_split('/\s+/u', mb_strtolower($this->query, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    public function matches(array $row): bool
    {
        if (!$this->terms) {
            return true;
        }
        $text = mb_strtolower(implode("\n", [
            (string)($row['title'] ?? ''),
            OfferServiceOptionsRenderer::descriptionPlain($row['description'] ?? ''),
            (string)($row['transit_time'] ?? ''),
            (string)($row['price_note'] ?? ''),
        ]), 'UTF-8');
        foreach ($this->terms as $term) {
            if (!str_contains($text, $term)) {
                return false;
            }
        }
        return true;
    }
}
