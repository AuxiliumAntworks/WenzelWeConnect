<?php
declare(strict_types=1);
namespace App\Services\Toll;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/** Offline parsing only: no scripts, external entities or external resources. */
final class HtmlDocument
{
    public readonly DOMXPath $xpath;
    public readonly string $text;

    public function __construct(string $html)
    {
        if (strlen($html) > 8 * 1024 * 1024 || stripos($html, '<!ENTITY') !== false) {
            throw new RuntimeException('Quellseite zu groß oder enthält Entitätsdefinitionen.');
        }
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new RuntimeException('Ungültige HTML-Quelle.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $this->xpath = new DOMXPath($dom);
        foreach ($this->xpath->query('//script|//style') as $node) {
            $node->parentNode?->removeChild($node);
        }
        $this->text = self::clean($dom->textContent);
    }

    public static function clean(string $text): string
    {
        return trim(preg_replace('/[\s\x{00a0}\x{200b}\x{feff}]+/u', ' ', $text) ?? '');
    }

    /** Expand spans, preserving column identity. Reject malformed/unbounded tables. */
    public function table(DOMElement $table): array
    {
        $grid = [];
        foreach ($this->xpath->query('./tr|./thead/tr|./tbody/tr|./tfoot/tr', $table) as $r => $row) {
            if ($r > 2000) { throw new RuntimeException('Zu viele Tabellenzeilen.'); }
            $c = 0;
            foreach ($this->xpath->query('./th|./td', $row) as $cell) {
                while (isset($grid[$r][$c])) { $c++; }
                $rs = $cell->hasAttribute('rowspan') ? (int)$cell->getAttribute('rowspan') : 1;
                $cs = $cell->hasAttribute('colspan') ? (int)$cell->getAttribute('colspan') : 1;
                if ($rs < 1 || $rs > 500 || $cs < 1 || $cs > 100 || $c + $cs > 100) {
                    throw new RuntimeException('Unerwartete Tabellenstruktur.');
                }
                $value = self::clean($cell->textContent);
                for ($dy = 0; $dy < $rs; $dy++) {
                    for ($dx = 0; $dx < $cs; $dx++) {
                        if (isset($grid[$r + $dy][$c + $dx])) {
                            throw new RuntimeException('Überlappende Tabellenzellen.');
                        }
                        $grid[$r + $dy][$c + $dx] = $value;
                    }
                }
                $c += $cs;
            }
        }
        ksort($grid);
        foreach ($grid as &$row) { ksort($row); }
        return $grid;
    }

    public function tables(): array
    {
        $tables = [];
        foreach ($this->xpath->query('//table') as $table) { $tables[] = $this->table($table); }
        return $tables;
    }
}
