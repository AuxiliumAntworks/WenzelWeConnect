<?php
declare(strict_types=1);

namespace App\Views;

/** PDF HTML and plain-text presentation of Tagespreis offer rows. */
final class OfferFreightSpotRenderer
{
    public static function moneyText(float $value, bool $currencyPrefix = false): string {
        return $currencyPrefix ? '€ '.number_format($value, 2, ',', '.') : number_format($value, 2, ',', '.').' EUR';
    }

    public static function rowPriceText(array $row, bool $currencyPrefix = false): string {
        foreach (['price', 'unit_price', 'einzelpreis'] as $key) {
            $raw = trim((string)($row[$key] ?? ''));
            if ($raw !== '') { return self::moneyText(\App\Services\OfferFreightSpotService::priceFloat($raw), $currencyPrefix); }
        }
        return '';
    }

    public static function isCustomLoadingUnit(array $row): bool {
        return \App\Services\OfferFreightSpotService::isCustomLoadingUnit($row);
    }

    public static function loadingLines(array $row): array {
        $label = trim((string)($row['loading_unit_label'] ?? ''));
        if ($label === '') { $label = trim((string)($row['loading_unit_code'] ?? '')); }
        $dimensions = trim((string)($row['dimensions'] ?? ''));
        $isCustomFormat = self::isCustomLoadingUnit($row);
        $customName = \App\Services\OfferFreightSpotService::customLoadingName($row);
        $lines = $customName !== '' ? [$customName] : [];
        if ($label !== '') {
            $parts = preg_split('/\s+·\s+/u', $label) ?: [$label];
            if (count($parts) > 1) {
                $last = trim((string)array_pop($parts));
                $first = trim(implode(' · ', array_map('trim', $parts)));
                if ($customName === '' && $first !== '') { $lines[] = $first; }
                if ($last !== '' && preg_match('/\d+\s*[×xX]\s*\d+\s*cm/u', $last)) {
                    // Technische Abmessungen im PDF nur bei Sonderformat ausgeben.
                    if ($isCustomFormat && $dimensions === '') { $dimensions = $last; }
                } elseif ($customName === '' && $last !== '') {
                    $lines[] = $last;
                }
            } elseif ($customName === '') {
                $lines[] = $label;
            }
        }
        if ($isCustomFormat && $dimensions !== '') {
            $already = false;
            foreach ($lines as $line) {
                if (mb_strtolower(trim($line), 'UTF-8') === mb_strtolower($dimensions, 'UTF-8')) { $already = true; break; }
            }
            if (!$already) { $lines[] = $dimensions; }
        }
        return array_values(array_filter($lines, static fn($v) => trim((string)$v) !== ''));
    }

    public static function typeLabel(string $type): string {
        $type = strtolower(trim($type));
        return match ($type) {
            'ftl' => 'Komplettladung',
            'piecegut', 'stueckgut', 'stückgut', 'sg' => 'Stückgut',
            'other' => 'Sonstige',
            default => 'Teilladung',
        };
    }

    public static function rowRelationText(array $row, ?array $countryOptions = null): string {
        $sender = \App\Services\SpotPriceRequestService::stopsCompactLabel(\App\Services\SpotPriceRequestService::relationStops($row, 'sender'), $countryOptions);
        $recipient = \App\Services\SpotPriceRequestService::stopsCompactLabel(\App\Services\SpotPriceRequestService::relationStops($row, 'recipient'), $countryOptions);
        if ($sender === '' && $recipient === '') { return ''; }
        return ($sender !== '' ? $sender : '—').' → '.($recipient !== '' ? $recipient : '—');
    }

    public static function rowDescriptionText(array $row, ?array $countryOptions = null): string {
        $parts = [];
        $parts[] = self::typeLabel((string)($row['spot_type'] ?? 'ltl'));
        $route = self::rowRelationText($row, $countryOptions);
        if ($route !== '') { $parts[] = $route; }
        $description = trim((string)($row['description'] ?? ''));
        if ($description !== '') { $parts[] = $description; }
        return implode("\n", array_filter($parts));
    }

    public static function cleanDescriptionLines(array $row, ?array $countryOptions = null): array {
        $description = trim((string)($row['description'] ?? ''));
        if ($description === '') { return []; }
        $route = self::rowRelationText($row, $countryOptions);
        $type = self::typeLabel((string)($row['spot_type'] ?? 'ltl'));
        $normalize = static function (string $value): string {
            $value = html_entity_decode($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $value = str_replace(["\r", "\n", "\t"], ' ', $value);
            $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
            return mb_strtolower(trim($value), 'UTF-8');
        };
        $routeNorm = $normalize($route);
        $typeNorm = $normalize($type);
        $tagespreisNorm = $normalize($type.' Tagespreis');
        $dimensions = trim((string)($row['dimensions'] ?? ''));
        $dimensionsNorm = $normalize($dimensions);
        $dimensionValuePattern = '';
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*[×xX*]\s*(\d+(?:[.,]\d+)?)(?:\s*[×xX*]\s*(\d+(?:[.,]\d+)?))?\s*(mm|cm|m)?/u', $dimensions, $dimensionParts)) {
            $dimensionValuePattern = preg_quote((string)$dimensionParts[1], '/').'\s*[×xX*]\s*'.preg_quote((string)$dimensionParts[2], '/');
            if (trim((string)($dimensionParts[3] ?? '')) !== '') {
                $dimensionValuePattern .= '\s*[×xX*]\s*'.preg_quote((string)$dimensionParts[3], '/');
            }
            $dimensionValuePattern .= '\s*(?:mm|cm|m)?';
        }
        $out = [];
        foreach (preg_split('/\R/u', $description) ?: [] as $line) {
            $line = trim((string)$line);
            if ($line === '') { continue; }
            $n = $normalize($line);
            if ($n === '') { continue; }
            if (preg_match('/^dispo\s*:/iu', $line)) { continue; }
            if (preg_match('/^(adr|b2c|aviso|ladebordwand|ladeboardwand|lademitteltausch)(\s*,\s*(adr|b2c|aviso|ladebordwand|ladeboardwand|lademitteltausch))*$/iu', $line)) { continue; }
            if (preg_match('/^(kein\s+gefahrengut\s*\(adr\)|gefahrengut\s*\(adr\)|zustellung\s+b2b|zustellung\s+b2c|kein\s+aviso|aviso|keine\s+ladebordwand|keine\s+ladeboardwand|ladebordwand|ladeboardwand)$/iu', $line)) { continue; }
            // Optionsangaben werden im PDF aus strukturierten Feldern genau einmal aufgebaut.
            // Ältere Datenstände können dieselben Texte zusätzlich in der Beschreibung enthalten,
            // teils mehrfach und ohne saubere Zeilenumbrüche. Diese technischen Optionsphrasen
            // werden deshalb aus jeder Beschreibungszeile entfernt, bevor sie im Hinweis erscheint.
            $cleanLine = preg_replace('/kein\s+gefahrengut\s*\(adr\)|gefahrengut\s*\(adr\)|zustellung\s+b2b|zustellung\s+b2c|kein\s+aviso|kein\s+palettentausch|keine\s+ladebordwand|keine\s+ladeboardwand|ladebordwand|ladeboardwand|lademitteltausch|\badr\b|\bb2c\b|\baviso\b/iu', ' ', $line) ?? $line;
            if ($dimensions !== '') {
                $cleanLine = preg_replace('/(?:Abmessungen|Größe|Grösse|Maße|Masse)\s*:?\s*'.preg_quote($dimensions, '/').'/iu', ' ', $cleanLine) ?? $cleanLine;
                $cleanLine = preg_replace('/'.preg_quote($dimensions, '/').'/iu', ' ', $cleanLine) ?? $cleanLine;
            }
            if ($dimensionValuePattern !== '') {
                $cleanLine = preg_replace('/(?:Abmessung(?:en)?|Größe|Grösse|Maße|Masse)\s*(?:\(?(?:L(?:änge)?\s*[×xX*]\s*B(?:reite)?(?:\s*[×xX*]\s*H(?:öhe)?)?)\)?)?\s*:?\s*'.$dimensionValuePattern.'/iu', ' ', $cleanLine) ?? $cleanLine;
                $cleanLine = preg_replace('/'.$dimensionValuePattern.'/iu', ' ', $cleanLine) ?? $cleanLine;
            }
            // Auch ohne befülltes dimensions-Feld dürfen technische Größenangaben aus
            // älteren Beschreibungen nicht unter „Beschreibung“ stehen bleiben.
            $cleanLine = preg_replace('/(?:Abmessung(?:en)?|Größe|Grösse|Maße|Masse)\s*(?:\(?(?:L(?:änge)?\s*[×xX*]\s*B(?:reite)?(?:\s*[×xX*]\s*H(?:öhe)?)?)\)?)?\s*:?\s*\d+(?:[.,]\d+)?\s*[×xX*]\s*\d+(?:[.,]\d+)?(?:\s*[×xX*]\s*\d+(?:[.,]\d+)?)?\s*(?:mm|cm|m)?/iu', ' ', $cleanLine) ?? $cleanLine;
            // Wenn der konkrete Maßwert zuvor entfernt wurde, darf auch eine am
            // Zeilenende verbliebene technische Überschrift nicht sichtbar bleiben.
            $cleanLine = preg_replace('/(?:Abmessung(?:en)?|Größe|Grösse|Maße|Masse)\s*(?:\(?(?:L(?:änge)?\s*[×xX*]\s*B(?:reite)?(?:\s*[×xX*]\s*H(?:öhe)?)?)\)?)?\s*:?\s*$/iu', ' ', $cleanLine) ?? $cleanLine;
            $cleanLine = preg_replace('/\s*(,|;|\||·)\s*/u', ' ', $cleanLine) ?? $cleanLine;
            $cleanLine = preg_replace('/\s+/u', ' ', $cleanLine) ?? $cleanLine;
            $cleanLine = trim($cleanLine);
            if ($cleanLine === '') { continue; }
            $cleanNorm = $normalize($cleanLine);
            if ($cleanNorm === '') { continue; }
            if (preg_match('/^(abmessungen|größe|grösse|maße|masse)\s*:?$/iu', $cleanLine)) { continue; }
            if ($dimensionsNorm !== '' && in_array($cleanNorm, [
                $dimensionsNorm,
                $normalize('Abmessungen: '.$dimensionsNorm),
                $normalize('Größe: '.$dimensionsNorm),
                $normalize('Maße: '.$dimensionsNorm),
            ], true)) { continue; }
            if ($cleanNorm === $typeNorm || $cleanNorm === $tagespreisNorm) { continue; }
            if ($routeNorm !== '' && ($cleanNorm === $routeNorm || str_contains($cleanNorm, $routeNorm))) { continue; }
            if (preg_match('/^relation\s+\d+$/iu', $cleanLine)) { continue; }
            if (preg_match('/^beladung\s*:/iu', $cleanLine)) { continue; }
            $out[] = $cleanLine;
        }
        return array_values(array_unique($out));
    }

    public static function pdfHeading(array $row, ?array $countryOptions = null): string {
        $type = self::typeLabel((string)($row['spot_type'] ?? 'ltl'));
        $route = self::rowRelationText($row, $countryOptions);
        $heading = trim('Fracht '.$type);
        if ($route !== '') { $heading .= ' · '.$route; }
        return $heading;
    }

    /** Eigene Zeile „Mautkosten“ unter den Positionen einer Relation (Nutzerauftrag 11.11.2026). */
    public static function tollRowHtml(float $toll, int $columnCount, bool $currencyPrefix, string $label = 'Mautkosten'): string {
        $ePdf = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<tr><td colspan="'.max(1, $columnCount - 1).'" style="border-bottom:0.25mm solid #f0f3f6;padding:8px 7px 8px 0;vertical-align:top;color:#111429;font-size:10pt;font-weight:600;">'.$ePdf($label).'</td>'
            .'<td style="border-bottom:0.25mm solid #f0f3f6;padding:8px 0 8px 7px;vertical-align:top;text-align:right;color:#111429;font-size:10pt;font-weight:bold;white-space:nowrap;">'.$ePdf(self::moneyText($toll, $currencyPrefix)).'</td></tr>';
    }

    /** Gesammelte „zzgl. Mautkosten“ direkt unter dem Transportart-Preis (Nutzerentscheidung 11.11.2026). */
    public static function categoryExtraTollHtml(float $toll, bool $currencyPrefix): string {
        $ePdf = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0 0 2px 0;font-size:10pt;"><tr>'
            .'<td style="width:65%;padding:6px 0 0 0;text-align:left;vertical-align:top;color:#111429;font-size:10pt;font-weight:600;">zzgl. Mautkosten</td>'
            .'<td style="width:35%;padding:6px 0 0 0;text-align:right;vertical-align:top;color:#111429;font-size:10pt;font-weight:bold;white-space:nowrap;">'.$ePdf(self::moneyText($toll, $currencyPrefix)).'</td>'
            .'</tr></table>';
    }

    /**
     * Mautzeile je Relation: „Maut extra ausweisen“ immer als „zzgl. Mautkosten“ (auch ohne Preisspalte
     * und in Gesamtleistungen), sonst „Mautkosten“ nur bei sichtbarer Preisspalte außerhalb von Paketen.
     * @return array{0:string,1:float}|null
     */
    public static function tollLine(array $headRow, bool $showUnitPrice): ?array {
        $toll = \App\Services\OfferFreightSpotService::relationToll($headRow);
        if ($toll <= 0) { return null; }
        if (\App\Services\OfferFreightSpotService::relationTollExtra($headRow)) { return ['zzgl. Mautkosten', $toll]; }
        return $showUnitPrice && empty($headRow['price_package']) ? ['Mautkosten', $toll] : null;
    }

    public static function showUnitPriceColumn(array $settings, string $groupType): bool {
        $groupType = mb_strtolower(trim($groupType), 'UTF-8');
        if (in_array($groupType, ['stueckgut', 'stückgut', 'sg'], true)) { $groupType = 'piecegut'; }
        if (in_array($groupType, ['ltl', 'piecegut'], true)) { return !empty($settings['ltl']); }
        if ($groupType === 'ftl') { return !empty($settings['ftl']); }
        return false;
    }

    public static function html(array $data, ?array $countryOptions = null, string $colliLayout = 'legacy'): string {
        if (!isset(\App\Services\OfferPdfCoverLayout::COLLI_LAYOUTS[$colliLayout])) throw new \InvalidArgumentException('Ungültige Colliaufstellung.');
        $compactColli = $colliLayout === 'compact';
        $currencyPrefix=!empty($data['pdf_currency_prefix']);
        $rows = \App\Services\OfferFreightSpotService::normalizeRows($data['spot_rows'] ?? []);
        if (!empty($data['spot_tours'])) $rows = \App\Services\OfferFreightSpotService::filterBusinessRows($rows, $countryOptions);
        $dateFrom = trim((string)($data['spot_service_date_from'] ?? ''));
        $dateTo = trim((string)($data['spot_service_date_to'] ?? ''));
        $transitTime = trim((string)($data['spot_transit_time'] ?? ''));
        $desc = trim((string)($data['spot_service_description'] ?? ''));
        $pdfPriceSettings = \App\Services\OfferFreightSpotService::pdfPriceSettings($data);
        $pdfTotalSettings = \App\Services\OfferFreightSpotService::pdfTotalSettings($data);
        if (preg_match('/^übernommen\s+aus\s+tagespreis-preisanfrage/iu', $desc)) { $desc = ''; }

        $ePdf = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $formatDate = static function (string $value): string {
            $value = trim($value);
            if ($value === '') { return ''; }
            $ts = strtotime($value);
            return $ts !== false ? date('d.m.Y', $ts) : $value;
        };
        $dateRange = trim(($dateFrom !== '' ? $formatDate($dateFrom) : '').($dateTo !== '' ? ' bis '.$formatDate($dateTo) : ''));

        // Seitenumbruch-Platzhalter in der direkten SPOT-Beschreibung sauber behandeln.
        // Der Einleitungstext vor {{pdf_pagebreak}} muss vollständig erhalten bleiben;
        // erst danach wird die Matrix gerendert.
        $descWithPagebreakTokens = \App\Views\OfferContentRenderer::markPageBreakPlaceholders($desc);
        $descSegments = explode(\App\Views\OfferContentRenderer::pageBreakToken(), $descWithPagebreakTokens);
        $descFirstSegment = trim((string)array_shift($descSegments));
        $hasDescriptionPagebreak = !empty($descSegments);

        $html = '';
        $renderIntroBlock = static function (bool $includeDates, bool $includeTransitTime, string $description) use ($dateRange, $transitTime, $ePdf): string {
            $description = trim(str_replace(\App\Views\OfferContentRenderer::pageBreakToken(), '', $description));
            $hasMeta = ($includeDates && $dateRange !== '') || ($includeTransitTime && $transitTime !== '');
            if (!$hasMeta && $description === '') { return ''; }

            $out = '<div style="margin:0 0 11px 0;font-size:10pt;line-height:1.42;color:#111429;">';
            if ($hasMeta) {
                $out .= '<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0 0 8px 0;">';
                $out .= '<tr>';
                if ($includeDates && $dateRange !== '') {
                    $out .= '<td style="width:50%;padding:0 12px 7px 0;border-bottom:0.35mm solid #edf1f5;vertical-align:top;">';
                    $out .= '<span style="font-size:8pt;color:#6d7785;text-transform:uppercase;letter-spacing:.35px;font-weight:bold;">Leistungszeitraum</span><br>';
                    $out .= '<span style="font-size:10.2pt;color:#111429;font-weight:600;">'.$ePdf($dateRange).'</span>';
                    $out .= '</td>';
                }
                if ($includeTransitTime && $transitTime !== '') {
                    $out .= '<td style="width:50%;padding:0 0 7px 12px;border-bottom:0.35mm solid #edf1f5;vertical-align:top;">';
                    $out .= '<span style="font-size:8pt;color:#6d7785;text-transform:uppercase;letter-spacing:.35px;font-weight:bold;">Regellaufzeit</span><br>';
                    $out .= '<span style="font-size:10.2pt;color:#111429;font-weight:600;">'.$ePdf($transitTime).'</span>';
                    $out .= '</td>';
                }
                $out .= '</tr>';
                $out .= '</table>';
            }
            if ($description !== '') {
                $out .= '<div style="margin:6px 0 11px 0;color:#202634;font-size:10pt;line-height:1.48;">'.nl2br($ePdf($description)).'</div>';
            }
            $out .= '</div>';
            return $out;
        };

        $html .= $renderIntroBlock(true, true, $descFirstSegment);
        if ($hasDescriptionPagebreak) {
            foreach ($descSegments as $descSegment) {
                $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                $descSegment = trim((string)$descSegment);
                if ($descSegment !== '') {
                    $html .= $renderIntroBlock(false, false, $descSegment);
                }
            }
        }
        if (!$rows) { return $html.OfferFreightTourRenderer::html($data['spot_tours'] ?? [], $currencyPrefix, $countryOptions ?? []); }

        $packages = \App\Services\SpotPricePackageService::summaries($rows);
        $groups = [];
        foreach ($rows as $rowIndex => $row) {
            $rowType = strtolower(trim((string)($row['spot_type'] ?? 'ltl')));
            // Gespeicherte Relationen für Positions- und Gesamtgewichte getrennt halten.
            // Identische aufeinanderfolgende Köpfe werden erst bei der Ausgabe unterdrückt.
            $key = $rowType === 'ftl' && trim((string)($row['relation_uid'] ?? '')) === ''
                ? 'ftl-row-'.(int)$rowIndex
                : \App\Services\OfferFreightSpotService::relationKey($row);
            if (!isset($groups[$key])) { $groups[$key] = ['head' => $row, 'rows' => []]; }
            $groups[$key]['rows'][] = $row;
        }

        $categoryTotals = ['ltl' => 0.0, 'ftl' => 0.0];
        $categoryHasPrice = ['ltl' => false, 'ftl' => false];
        $categoryTotalWeights = ['ltl' => 0.0];
        $categoryHasTotalWeight = ['ltl' => false];
        $hasLtlUpToPrice = (bool)array_filter($rows, [\App\Services\OfferFreightSpotService::class, 'priceUpToQuantity']);
        $ltlQuantityLabels = [];
        if ($hasLtlUpToPrice) {
            foreach ($rows as $row) {
                if (!in_array($row['spot_type'], ['ltl', 'piecegut'], true)) { continue; }
                $loadingLines = self::loadingLines($row);
                $ltlQuantityLabels[] = (\App\Services\OfferFreightSpotService::priceUpToQuantity($row) ? 'Bis ' : '')
                    .$row['quantity'].' '.($loadingLines[0] ?? 'Lademittel');
            }
        }
        foreach ($rows as $row) {
            $price = trim((string)($row['price'] ?? $row['unit_price'] ?? ''));
            if ($price === '' || !empty($row['price_package'])) { continue; }
            $rowType = mb_strtolower(trim((string)($row['spot_type'] ?? 'ltl')), 'UTF-8');
            if (in_array($rowType, ['stueckgut', 'stückgut', 'sg'], true)) { $rowType = 'piecegut'; }
            $bucket = $rowType === 'ftl' ? 'ftl' : 'ltl';
            $categoryTotals[$bucket] += \App\Services\OfferFreightSpotService::totalPrice($row);
            $categoryHasPrice[$bucket] = true;
        }
        $categoryHasExtraToll = ['ltl' => false, 'ftl' => false];
        $categoryExtraToll = ['ltl' => 0.0, 'ftl' => 0.0];
        foreach ($groups as $group) {
            $tollHead = (array)($group['head'] ?? []);
            if (!empty($tollHead['price_package'])) { continue; }
            $bucket = mb_strtolower(trim((string)($tollHead['spot_type'] ?? 'ltl')), 'UTF-8') === 'ftl' ? 'ftl' : 'ltl';
            // Extra ausgewiesene Maut: Summen heißen „Preis“ statt „Gesamtpreis“ (Nutzerentscheidung 11.11.2026).
            if (\App\Services\OfferFreightSpotService::relationTollExtra($tollHead)) {
                $categoryHasExtraToll[$bucket] = true;
                $categoryExtraToll[$bucket] += \App\Services\OfferFreightSpotService::relationToll($tollHead);
            }
            $toll = \App\Services\OfferFreightSpotService::relationTollInTotal($tollHead);
            if ($toll <= 0) { continue; }
            $categoryTotals[$bucket] += $toll;
            $categoryHasPrice[$bucket] = true;
        }
        // Extra Maut steht gesammelt unter dem Transportart-Preis; nur ohne sichtbaren Preis am Ende der Relation.
        $categoryTotalVisible = ['ltl' => $categoryHasPrice['ltl'] && !empty($pdfTotalSettings['ltl']), 'ftl' => $categoryHasPrice['ftl'] && !empty($pdfTotalSettings['ftl'])];
        $categoryPriceHeading = static fn(string $type): string => !empty($categoryHasExtraToll[$type]) ? 'Preis' : 'Gesamtpreis';

        $renderedGroups = [];
        $lastGroupByCategory = [];
        $relationNumber = 0;
        $previousRelationHeader = null;
        $previousBreakAfter = false;
        foreach ($groups as $group) {
            $groupHtml = '';
            $headRow = (array)($group['head'] ?? []);
            $pageBreak = \App\Services\OfferFreightSpotService::relationPageBreak($headRow['relation_page_break'] ?? null);
            $breakBefore = in_array($pageBreak, ['before', 'both'], true);
            if ($breakBefore && !$previousBreakAfter) { $groupHtml .= OfferContentRenderer::pageBreakHtml(); }
            if ($breakBefore || $previousBreakAfter) { $previousRelationHeader = null; }
            $groupType = strtolower(trim((string)($headRow['spot_type'] ?? 'ltl')));
            if (in_array($groupType, ['stueckgut','stückgut','sg'], true)) { $groupType = 'piecegut'; }
            $typeLabel = self::typeLabel($groupType);
            $freightTypeLabel = trim('Fracht '.$typeLabel);
            $showGroupUnitPrice = self::showUnitPriceColumn($pdfPriceSettings, $groupType) && empty($headRow['price_package']);
            $relationWeightMode = strtolower(trim((string)($headRow['relation_weight_mode'] ?? 'positions')));
            $showRelationTotalWeight = $groupType !== 'ftl' && $relationWeightMode === 'total';
            $relationTotalWeightKg = trim((string)($headRow['relation_total_weight_kg'] ?? ''));
            if ($showRelationTotalWeight && $relationTotalWeightKg !== '') {
                $categoryTotalWeights['ltl'] += \App\Services\OfferFreightSpotService::decimalFloat($relationTotalWeightKg);
                $categoryHasTotalWeight['ltl'] = true;
            } elseif ($hasLtlUpToPrice && in_array($groupType, ['ltl', 'piecegut'], true)) {
                foreach ($group['rows'] as $row) {
                    if (trim((string)($row['weight_kg'] ?? '')) === '') { continue; }
                    $categoryTotalWeights['ltl'] += \App\Services\OfferFreightSpotService::decimalFloat($row['weight_kg']);
                    $categoryHasTotalWeight['ltl'] = true;
                }
            }
            $senderStops = \App\Services\SpotPriceRequestService::relationStops($headRow, 'sender');
            $recipientStops = \App\Services\SpotPriceRequestService::relationStops($headRow, 'recipient');
            $senderFull = \App\Services\SpotPriceRequestService::stopsFullLabel($senderStops, "\n", $countryOptions);
            $recipientFull = \App\Services\SpotPriceRequestService::stopsFullLabel($recipientStops, "\n", $countryOptions);
            $viceVersa = \App\Services\OfferFreightSpotService::relationViceVersa($headRow);
            $relationHeader = [$groupType, $senderStops, $recipientStops, $viceVersa];
            $showRelationHeader = !in_array($groupType, ['ltl', 'piecegut', 'ftl'], true)
                || $relationHeader !== $previousRelationHeader;
            $previousRelationHeader = $relationHeader;
            if ($showRelationHeader) { $relationNumber++; }
            $relationLabel = 'Relation '.str_pad((string)$relationNumber, 2, '0', STR_PAD_LEFT);

            // Ein gemeinsamer Kopf für aufeinanderfolgende identische Relationen.
            // Ausschließlich der kleine Kopf aus Titel und Route wird zusammengehalten. Die
            // nachfolgende Positions-/FTL-Tabelle bleibt mehrseitig und frei umbrechbar.
            $groupHtml .= '<div style="margin:'.($showRelationHeader ? '14' : '4').'px 0 9px 0;">';
            if ($showRelationHeader) {
                $groupHtml .= '<div style="page-break-inside:avoid;">';
                // Ohne dicke Linie über dem Relationskopf (Nutzerentscheidung 05.11.2026).
                $groupHtml .= '<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;background:#f4f7f9;font-size:10pt;">';
                $groupHtml .= '<tr>';
                $groupHtml .= '<td style="width:72%;padding:7px 9px;vertical-align:middle;">';
                $groupHtml .= '<span style="font-size:7.6pt;color:#6d7785;text-transform:uppercase;letter-spacing:.45px;font-weight:bold;">'.$ePdf($relationLabel).'</span><br>';
                $groupHtml .= '<span style="font-size:11.2pt;color:#111429;font-weight:700;line-height:1.3;">'.$ePdf($freightTypeLabel).'</span>';
                $groupHtml .= '</td>';
                $groupHtml .= '<td style="width:28%;padding:7px 9px;text-align:right;vertical-align:middle;">';
                $groupHtml .= '</td>';
                $groupHtml .= '</tr></table>';
                $groupHtml .= '<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0 0 7px 0;font-size:8.9pt;line-height:1.38;border-left:0.25mm solid #e1e6ec;border-right:0.25mm solid #e1e6ec;border-bottom:0.25mm solid #e1e6ec;">';
                $groupHtml .= '<tr>';
                $groupHtml .= '<td style="width:46%;padding:8px 9px;vertical-align:top;background:#ffffff;">';
                $groupHtml .= '<span style="font-size:7.4pt;color:#6d7785;text-transform:uppercase;font-weight:bold;letter-spacing:.35px;">Abgang / Abholung</span><br>';
                $groupHtml .= '<span style="color:#111429;font-weight:bold;">'.($senderFull !== '' ? nl2br($ePdf($senderFull)) : '—').'</span></td>';
                // „vice versa“: Doppelpfeil mit kleinem Hinweis darunter (Nutzerentscheidung 11.11.2026, alle Vorlagen).
                $groupHtml .= $viceVersa
                    ? '<td style="width:8%;padding:8px 2px;vertical-align:middle;text-align:center;background:#ffffff;color:#82BC21;font-size:15pt;font-weight:bold;line-height:1;">&#8596;<br><span style="font-size:7pt;color:#6d7785;font-weight:bold;white-space:nowrap;">vice versa</span></td>'
                    : '<td style="width:8%;padding:8px 2px;vertical-align:middle;text-align:center;background:#ffffff;color:#82BC21;font-size:15pt;font-weight:bold;">&#8594;</td>';
                $groupHtml .= '<td style="width:46%;padding:8px 9px;vertical-align:top;background:#ffffff;">';
                $groupHtml .= '<span style="font-size:7.4pt;color:#6d7785;text-transform:uppercase;font-weight:bold;letter-spacing:.35px;">Ziel / Zustellung</span><br>';
                $groupHtml .= '<span style="color:#111429;font-weight:bold;">'.($recipientFull !== '' ? nl2br($ePdf($recipientFull)) : '—').'</span></td>';
                $groupHtml .= '</tr></table>';
                $groupHtml .= '</div>';
            }

            $inlineFeatures = in_array($groupType, ['ltl', 'piecegut', 'ftl'], true);
            if ($groupType === 'ftl') {
                // FTL ist relationsbezogen: kein künstlicher Lademittel-/Gewichtsaufbau.
                $groupHtml .= '<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;font-size:10pt;">';
                $groupHtml .= '<thead><tr>';
                $groupHtml .= '<th style="width:10%;border-bottom:0.35mm solid #e9edf2;padding:5px 6px 5px 0;text-align:left;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;white-space:nowrap;">Anzahl</th>';
                $groupHtml .= '<th style="width:'.($showGroupUnitPrice ? '24' : '30').'%;border-bottom:0.35mm solid #e9edf2;padding:5px 7px;text-align:left;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;">Fahrzeug / Trailer</th>';
                $groupHtml .= '<th style="width:'.($showGroupUnitPrice ? '48' : '60').'%;border-bottom:0.35mm solid #e9edf2;padding:5px 7px;text-align:left;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;">Beladungsart</th>';
                if ($showGroupUnitPrice) {
                    $groupHtml .= '<th style="width:18%;border-bottom:0.35mm solid #e9edf2;padding:5px 0 5px 7px;text-align:right;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;white-space:nowrap;">Einzelpreis</th>';
                }
                $groupHtml .= '</tr></thead><tbody>';
                foreach ((array)($group['rows'] ?? []) as $row) {
                    if (!is_array($row)) { continue; }
                    $loadingLines = self::loadingLines($row);
                    $vehicleText = $loadingLines ? implode("\n", $loadingLines) : 'Standard-Planentrailer';
                    $loadingTypeText = \App\Services\FreightLoadingTypeService::label((string)($row['loading_type'] ?? 'define'), (string)($row['loading_type_other'] ?? ''));
                    $descriptionLines = self::cleanDescriptionLines($row, $countryOptions);
                    $quantityText = trim((string)($row['quantity'] ?? ''));
                    if ($quantityText === '') { $quantityText = '—'; }
                    $hasDescription = !empty($descriptionLines);
                    $rowBorder = $hasDescription ? 'border-bottom:0;' : 'border-bottom:0.25mm solid #f0f3f6;';
                    $groupHtml .= '<tr>';
                    $groupHtml .= '<td style="'.$rowBorder.'padding:8px 6px 8px 0;vertical-align:top;color:#111429;font-size:10pt;font-weight:bold;">'.$ePdf($quantityText).'</td>';
                    $groupHtml .= '<td style="'.$rowBorder.'padding:8px 7px;vertical-align:top;color:#111429;font-size:10pt;font-weight:bold;line-height:1.42;">'.nl2br($ePdf($vehicleText)).'</td>';
                    $groupHtml .= '<td style="'.$rowBorder.'padding:8px 7px;vertical-align:top;color:#202634;font-size:10pt;line-height:1.42;">'.$ePdf($loadingTypeText).'</td>';
                    if ($showGroupUnitPrice) {
                        $rowPriceText = self::rowPriceText($row, $currencyPrefix);
                        $rowPriceHtml = $rowPriceText !== '' ? $ePdf($rowPriceText) : '<span style="color:#8a94a3;">—</span>';
                        $groupHtml .= '<td style="'.$rowBorder.'padding:8px 0 8px 7px;vertical-align:top;text-align:right;color:#111429;font-size:10pt;font-weight:bold;white-space:nowrap;">'.$rowPriceHtml.'</td>';
                    }
                    $groupHtml .= '</tr>';
                    if ($hasDescription) {
                        $descriptionColspan = $showGroupUnitPrice ? 3 : 2;
                        $groupHtml .= '<tr>';
                        $groupHtml .= '<td style="border-bottom:0.25mm solid #f0f3f6;padding:0 6px 8px 0;"></td>';
                        $groupHtml .= '<td colspan="'.$descriptionColspan.'" style="border-bottom:0.25mm solid #f0f3f6;padding:0 7px 8px 7px;vertical-align:top;color:#202634;font-size:9.3pt;line-height:1.42;">';
                        $groupHtml .= '<span style="color:#6d7785;font-size:7.8pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">Beschreibung</span><br>'.nl2br($ePdf(implode("\n", $descriptionLines)));
                        $groupHtml .= '</td></tr>';
                    }
                }
                $tollLine = self::tollLine($headRow, $showGroupUnitPrice);
                $tollExtra = \App\Services\OfferFreightSpotService::relationTollExtra($headRow);
                if ($tollLine && !$tollExtra) { $groupHtml .= self::tollRowHtml($tollLine[1], $showGroupUnitPrice ? 4 : 3, $currencyPrefix, $tollLine[0]); }
                if ($inlineFeatures) {
                    $groupHtml .= (new ViewRenderer())->render('offers/spot/feature-line', [
                        'columnCount' => $showGroupUnitPrice ? 4 : 3,
                        'features' => \App\Services\OfferFreightSpotService::relationOptionLines($headRow),
                    ]);
                }
                // „zzgl. Mautkosten“ steht am Ende der Relation (Komplettladung ohne Relationspreiszeile).
                if ($tollLine && $tollExtra && (!empty($headRow['price_package']) || !$categoryTotalVisible['ftl'])) { $groupHtml .= self::tollRowHtml($tollLine[1], $showGroupUnitPrice ? 4 : 3, $currencyPrefix, $tollLine[0]); }
                $groupHtml .= '</tbody></table>';
            } else {
                // Stückgut/LTL bleibt positionsbezogen und kann mehrere Lademittelzeilen je Relation enthalten.
                // Lange Freitextnamen dürfen die Überschrift Anzahl nicht auseinanderziehen.
                $hasCustomName = (bool)array_filter((array)($group['rows'] ?? []), static fn(array $row): bool => \App\Services\OfferFreightSpotService::customLoadingName($row) !== '');
                $hasUpToPrice = (bool)array_filter((array)($group['rows'] ?? []), [\App\Services\OfferFreightSpotService::class, 'priceUpToQuantity']);
                $quantityWidth = $compactColli && $showGroupUnitPrice && !$hasCustomName ? '10' : ($showGroupUnitPrice && !$hasCustomName ? '8' : '9');
                $loadingWidth = $compactColli && $showGroupUnitPrice && !$hasCustomName ? '23' : ($showGroupUnitPrice ? ($hasCustomName ? '24' : '25') : '30');
                $groupHtml .= '<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;font-size:10pt;">';
                $groupHtml .= '<thead><tr>';
                $groupHtml .= '<th style="width:'.$quantityWidth.'%;border-bottom:0.35mm solid #e9edf2;padding:5px 6px 5px 0;text-align:left;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;white-space:nowrap;">Anzahl</th>';
                $groupHtml .= '<th style="width:'.$loadingWidth.'%;border-bottom:0.35mm solid #e9edf2;padding:5px 7px;text-align:left;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;">Lademittel</th>';
                $groupHtml .= '<th style="width:'.($showGroupUnitPrice ? ($inlineFeatures ? '49' : '24') : ($inlineFeatures ? '61' : '28')).'%;border-bottom:0.35mm solid #e9edf2;padding:5px 7px;text-align:left;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;">'.($showRelationTotalWeight ? 'Höhe' : ($compactColli ? 'Gewicht / Abmessungen' : 'Gewicht / Höhe')).'</th>';
                if (!$inlineFeatures) {
                    $groupHtml .= '<th style="width:'.($showGroupUnitPrice ? '25' : '33').'%;border-bottom:0.35mm solid #e9edf2;padding:5px 7px;text-align:left;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;">Leistungsmerkmale</th>';
                }
                if ($showGroupUnitPrice) {
                    $groupHtml .= '<th style="width:18%;border-bottom:0.35mm solid #e9edf2;padding:5px 0 5px 7px;text-align:right;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;white-space:nowrap;">'.($hasUpToPrice ? 'Preis' : 'Einzelpreis').'</th>';
                }
                $groupHtml .= '</tr></thead><tbody>';
                foreach ((array)($group['rows'] ?? []) as $row) {
                    if (!is_array($row)) { continue; }
                    $loadingLines = self::loadingLines($row);
                    $positionDimensions = trim((string)($row['dimensions'] ?? ''));
                    if ($positionDimensions !== '') {
                        // Abmessungen gehören im PDF in die Gewichts-/Abmessungsspalte und
                        // dürfen nicht zusätzlich unter dem Lademittel erscheinen.
                        $loadingLines = array_values(array_filter($loadingLines, static fn($line) => mb_strtolower(trim((string)$line), 'UTF-8') !== mb_strtolower($positionDimensions, 'UTF-8')));
                    }
                    $priceUpTo = \App\Services\OfferFreightSpotService::priceUpToQuantity($row);
                    if ($priceUpTo) {
                        $loadingLines[0] = 'Bis '.trim((string)($row['quantity'] ?? '')).' '.($loadingLines[0] ?? 'Lademittel');
                    }
                    $loadingHtml = $loadingLines ? '<span style="color:#111429;font-weight:'.($priceUpTo ? 'bold' : '600').';">'.$ePdf((string)$loadingLines[0]).'</span>' : '<span style="color:#8a94a3;">—</span>';
                    if (count($loadingLines) > 1) {
                        $loadingHtml .= '<br><span style="color:#111429;">'.nl2br($ePdf(implode("\n", array_slice($loadingLines, 1)))).'</span>';
                    }
                    $weightHeight = [];
                    $weightKg = trim((string)($row['weight_kg'] ?? ''));
                    $palletHeightCm = trim((string)($row['pallet_height_cm'] ?? ''));
                    if (!$showRelationTotalWeight && $weightKg !== '') { $weightHeight[] = 'Gewicht: '.($priceUpTo ? 'bis ' : '').$weightKg.' kg'; }
                    if ($palletHeightCm !== '') { $weightHeight[] = 'Höhe: '.$palletHeightCm.' cm'; }
                    if ($positionDimensions !== '') { $weightHeight[] = 'Größe: '.$positionDimensions; }
                    $weightHeightHtml = $weightHeight ? $ePdf(implode($compactColli ? ' · ' : "\n", $weightHeight)) : '<span style="color:#8a94a3;">—</span>';
                    if (!$compactColli && $weightHeight) $weightHeightHtml = nl2br($weightHeightHtml);
                    $hintLines = array_values(array_unique(\App\Services\OfferFreightSpotService::relationOptionLines($row)));
                    $descriptionLines = self::cleanDescriptionLines($row, $countryOptions);
                    $featuresHtml = $hintLines ? nl2br($ePdf(implode("\n", $hintLines))) : '';
                    if ($featuresHtml === '') { $featuresHtml = '<span style="color:#8a94a3;">—</span>'; }
                    $quantityText = trim((string)($row['quantity'] ?? ''));
                    if ($quantityText === '') { $quantityText = '—'; }
                    $hasDescription = !empty($descriptionLines);
                    $rowBorder = $hasDescription ? 'border-bottom:0;' : 'border-bottom:0.25mm solid #f0f3f6;';
                    $colliCellPadding = $compactColli ? 'padding-top:0.7mm;padding-bottom:0.7mm;' : '';
                    $groupHtml .= '<tr>';
                    if ($priceUpTo) {
                        $groupHtml .= '<td colspan="2" style="'.$rowBorder.'padding:8px 7px 8px 0;'.$colliCellPadding.'vertical-align:top;color:#202634;font-size:10pt;line-height:1.42;">'.$loadingHtml.'</td>';
                    } else {
                        $groupHtml .= '<td style="'.$rowBorder.'padding:8px 6px 8px 0;'.$colliCellPadding.'vertical-align:top;color:#111429;font-size:10pt;font-weight:bold;">'.$ePdf($quantityText).'</td>';
                        $groupHtml .= '<td style="'.$rowBorder.'padding:8px 7px;'.$colliCellPadding.'vertical-align:top;color:#202634;font-size:10pt;line-height:1.42;">'.$loadingHtml.'</td>';
                    }
                    $groupHtml .= '<td style="'.$rowBorder.'padding:8px 7px;'.$colliCellPadding.'vertical-align:top;color:#202634;font-size:10pt;line-height:1.42;">'.$weightHeightHtml.'</td>';
                    if (!$inlineFeatures) {
                        $groupHtml .= '<td style="'.$rowBorder.'padding:8px 7px;'.$colliCellPadding.'vertical-align:top;color:#202634;font-size:10pt;line-height:1.42;">'.$featuresHtml.'</td>';
                    }
                    if ($showGroupUnitPrice) {
                        $rowPriceText = self::rowPriceText($row, $currencyPrefix);
                        $rowPriceHtml = $rowPriceText !== '' ? $ePdf($rowPriceText) : '<span style="color:#8a94a3;">—</span>';
                        if ($hasUpToPrice && $rowPriceText !== '') { $rowPriceHtml .= '<br><span style="font-size:8pt;font-weight:normal;">'.($priceUpTo ? 'pauschal' : 'je Lademittel').'</span>'; }
                        $groupHtml .= '<td style="'.$rowBorder.'padding:8px 0 8px 7px;'.$colliCellPadding.'vertical-align:top;text-align:right;color:#111429;font-size:10pt;font-weight:bold;white-space:nowrap;">'.$rowPriceHtml.'</td>';
                    }
                    $groupHtml .= '</tr>';
                    if ($hasDescription) {
                        $descriptionColspan = ($showGroupUnitPrice ? 4 : 3) - (int)$inlineFeatures;
                        $groupHtml .= '<tr>';
                        $groupHtml .= '<td style="border-bottom:0.25mm solid #f0f3f6;padding:0 6px 8px 0;"></td>';
                        $groupHtml .= '<td colspan="'.$descriptionColspan.'" style="border-bottom:0.25mm solid #f0f3f6;padding:0 7px 8px 7px;vertical-align:top;color:#202634;font-size:9.3pt;line-height:1.42;">';
                        $groupHtml .= '<span style="color:#6d7785;font-size:7.8pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">Beschreibung</span><br>'.nl2br($ePdf(implode("\n", $descriptionLines)));
                        $groupHtml .= '</td></tr>';
                    }
                }
                $tollLine = self::tollLine($headRow, $showGroupUnitPrice);
                $tollExtra = \App\Services\OfferFreightSpotService::relationTollExtra($headRow);
                $tollColumns = ($showGroupUnitPrice ? 4 : 3) + ($inlineFeatures ? 0 : 1);
                if ($tollLine && !$tollExtra) { $groupHtml .= self::tollRowHtml($tollLine[1], $tollColumns, $currencyPrefix, $tollLine[0]); }
                if ($inlineFeatures) {
                    $groupHtml .= (new ViewRenderer())->render('offers/spot/feature-line', [
                        'columnCount' => $showGroupUnitPrice ? 4 : 3,
                        'features' => \App\Services\OfferFreightSpotService::relationOptionLines($headRow),
                    ]);
                }
                $relationTotal = \App\Services\OfferFreightSpotService::relationTotalWithToll((array)($group['rows'] ?? []));
                if (in_array($groupType, ['ltl', 'piecegut'], true) && empty($headRow['price_package']) && !empty($data['spot_show_ltl_relation_total_price_pdf']) && $relationTotal !== null) {
                    $groupHtml .= '<tr><td colspan="'.($showGroupUnitPrice ? 3 : 2).'" style="border-top:0.35mm solid #111429;padding:8px 7px 0 0;color:#111429;font-weight:bold;">'.($tollExtra ? 'Preis der Relation' : 'Gesamtpreis der Relation').'</td>';
                    $groupHtml .= '<td style="border-top:0.35mm solid #111429;padding:8px 0 0 7px;text-align:right;color:#111429;font-weight:bold;white-space:nowrap;">'.$ePdf(self::moneyText($relationTotal, $currencyPrefix)).'</td></tr>';
                }
                // „zzgl. Mautkosten“ unter dem Relationspreis bzw. am Ende der Relation (Nutzerentscheidung 11.11.2026).
                if ($tollLine && $tollExtra && (!empty($headRow['price_package']) || !$categoryTotalVisible['ltl'])) { $groupHtml .= self::tollRowHtml($tollLine[1], $tollColumns, $currencyPrefix, $tollLine[0]); }
                $groupHtml .= '</tbody></table>';
            }
            if (!empty($headRow['price_package'])) {
                $groupHtml .= '<p style="font-size:9pt;">Teil der Gesamtleistung '.(int)$packages[$headRow['price_package']]['number'].' – nur gemeinsam beauftragbar.</p>';
            }
            $groupHtml .= '</div>';
            $previousBreakAfter = in_array($pageBreak, ['after', 'both'], true);
            $category = $groupType === 'ftl' ? 'ftl' : 'ltl';
            $lastGroupByCategory[$category] = count($renderedGroups);
            $renderedGroups[] = ['html' => $groupHtml, 'category' => $category, 'break_after' => $previousBreakAfter];
        }

        $totalHtmlByCategory = [];
        $visibleTotals = [];
        if ($categoryHasPrice['ltl'] && !empty($pdfTotalSettings['ltl'])) {
            $visibleTotals[] = ['type' => 'ltl', 'label' => 'Stückgut / Teilladung', 'amount' => $categoryTotals['ltl']];
        }
        if ($categoryHasPrice['ftl'] && !empty($pdfTotalSettings['ftl'])) {
            $visibleTotals[] = ['type' => 'ftl', 'label' => $categoryPriceHeading('ftl').' Komplettladung', 'amount' => $categoryTotals['ftl']];
        }
        if ($visibleTotals) {
            // Mixed transport types need their labels even in the compact Colli layout.
            $showLtlTotalTypeLabel = !$compactColli || (bool)array_filter($rows, static fn(array $row): bool => $row['spot_type'] === 'ftl');
            foreach ($visibleTotals as $totalRow) {
                $totalHtml = '';
                $topPadding = '8px';
                // Each summary has its own column grid (quantity/weight/price versus label/price).
                // Sharing a table shifts the price into an intermediate column in mPDF.
                $totalTableStyle = 'margin:12px 0 2px 0;font-size:10pt;border-top:0.45mm solid #111429;';
                $totalHtml .= '<table style="width:100%;border-collapse:separate;border-spacing:0;'.$totalTableStyle.'">';
                $totalHtml .= '<tr>';
                if ((string)($totalRow['type'] ?? '') === 'ltl' && $hasLtlUpToPrice) {
                    $totalHtml .= (new ViewRenderer())->render('offers/spot/ltl-total', [
                        'topPadding' => $topPadding,
                        'showTypeLabel' => $showLtlTotalTypeLabel,
                        'quantityLabels' => $ltlQuantityLabels,
                        'weightText' => $categoryHasTotalWeight['ltl']
                            ? 'Bis '.rtrim(rtrim(number_format($categoryTotalWeights['ltl'], 2, ',', '.'), '0'), ',').' kg'
                            : '—',
                        'priceText' => self::moneyText((float)$totalRow['amount'], $currencyPrefix),
                        'priceHeading' => $categoryPriceHeading('ltl'),
                    ]);
                } elseif ((string)($totalRow['type'] ?? '') === 'ltl' && !empty($categoryHasTotalWeight['ltl'])) {
                    $totalWeightText = rtrim(rtrim(number_format($categoryTotalWeights['ltl'], 2, ',', '.'), '0'), ',').' kg';
                    $ltlHasUnitPriceColumn = !empty($pdfPriceSettings['ltl']);
                    if ($showLtlTotalTypeLabel) { $totalHtml .= '<td style="width:'.($ltlHasUnitPriceColumn ? '37' : '44').'%;padding:'.$topPadding.' 7px 0 0;text-align:left;color:#111429;font-size:9.5pt;font-weight:600;">'.$ePdf((string)$totalRow['label']).'</td>'; }
                    $totalHtml .= '<td style="width:'.(!$showLtlTotalTypeLabel ? ($ltlHasUnitPriceColumn ? '82' : '67') : ($ltlHasUnitPriceColumn ? '20' : '23')).'%;padding:'.$topPadding.' 7px 0 7px;text-align:left;color:#111429;white-space:nowrap;"><span style="color:#6d7785;font-size:7.7pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">Gesamtgewicht</span><br><strong style="font-size:12.4pt;">'.$ePdf($totalWeightText).'</strong></td>';
                    if ($ltlHasUnitPriceColumn && $showLtlTotalTypeLabel) { $totalHtml .= '<td style="width:25%;padding:'.$topPadding.' 7px 0 7px;"></td>'; }
                    $totalHtml .= '<td style="width:'.($ltlHasUnitPriceColumn ? '18' : '33').'%;padding:'.$topPadding.' 0 0 7px;text-align:right;color:#111429;white-space:nowrap;"><span style="color:#6d7785;font-size:7.7pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">'.$ePdf($categoryPriceHeading((string)$totalRow['type'])).'</span><br><strong style="font-size:12.4pt;">'.$ePdf(self::moneyText((float)$totalRow['amount'], $currencyPrefix)).'</strong></td>';
                } elseif ((string)($totalRow['type'] ?? '') === 'ltl') {
                    $ltlHasUnitPriceColumn = !empty($pdfPriceSettings['ltl']);
                    if ($showLtlTotalTypeLabel) { $totalHtml .= '<td style="width:'.($ltlHasUnitPriceColumn ? '82' : '67').'%;padding:'.$topPadding.' 7px 0 0;text-align:left;color:#111429;font-size:9.5pt;font-weight:600;">'.$ePdf((string)$totalRow['label']).'</td>'; }
                    $totalHtml .= '<td style="width:'.(!$showLtlTotalTypeLabel ? '100' : ($ltlHasUnitPriceColumn ? '18' : '33')).'%;padding:'.$topPadding.' 0 0 7px;text-align:right;color:#111429;white-space:nowrap;"><span style="color:#6d7785;font-size:7.7pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">'.$ePdf($categoryPriceHeading((string)$totalRow['type'])).'</span><br><strong style="font-size:12.4pt;">'.$ePdf(self::moneyText((float)$totalRow['amount'], $currencyPrefix)).'</strong></td>';
                } else {
                    $totalHtml .= '<td style="width:65%;padding:'.$topPadding.' 0 0 0;text-align:left;color:#111429;font-size:9.5pt;font-weight:600;">'.$ePdf((string)$totalRow['label']).'</td>';
                    $totalHtml .= '<td style="width:35%;padding:'.$topPadding.' 0 0 0;text-align:right;color:#111429;white-space:nowrap;"><span style="color:#6d7785;font-size:7.7pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">'.$ePdf($categoryPriceHeading((string)$totalRow['type'])).'</span><br><strong style="font-size:12.4pt;">'.$ePdf(self::moneyText((float)$totalRow['amount'], $currencyPrefix)).'</strong></td>';
                }
                $totalHtml .= '</tr></table>';
                if (($categoryExtraToll[$totalRow['type']] ?? 0.0) > 0) { $totalHtml .= self::categoryExtraTollHtml($categoryExtraToll[$totalRow['type']], $currencyPrefix); }
                $totalHtmlByCategory[$totalRow['type']] = $totalHtml;
            }
        }
        // Keep checkbox semantics: one category total after its last relation, before its page break.
        foreach ($renderedGroups as $groupIndex => $renderedGroup) {
            $html .= $renderedGroup['html'];
            $category = $renderedGroup['category'];
            if ($lastGroupByCategory[$category] === $groupIndex) {
                $html .= $totalHtmlByCategory[$category] ?? '';
            }
            if ($renderedGroup['break_after']) { $html .= OfferContentRenderer::pageBreakHtml(); }
        }
        $html .= (new ViewRenderer())->render('offers/spot/price-package-totals', compact('packages'));
        return $html.OfferFreightTourRenderer::html($data['spot_tours'] ?? [], $currencyPrefix, $countryOptions ?? []);
    }

    public static function plain(array $data, ?array $countryOptions = null): string {
        $currencyPrefix=!empty($data['pdf_currency_prefix']);
        $lines = [];
        $dateFrom = trim((string)($data['spot_service_date_from'] ?? ''));
        $dateTo = trim((string)($data['spot_service_date_to'] ?? ''));
        $transitTime = trim((string)($data['spot_transit_time'] ?? ''));
        if ($dateFrom !== '' || $dateTo !== '') { $lines[] = 'Leistungszeitraum: '.trim($dateFrom.' bis '.$dateTo); }
        if ($transitTime !== '') { $lines[] = 'Regellaufzeit: '.$transitTime; }
        $desc = trim((string)($data['spot_service_description'] ?? ''));
        if (preg_match('/^übernommen\s+aus\s+tagespreis-preisanfrage/iu', $desc)) { $desc = ''; }
        $desc = \App\Views\OfferContentRenderer::removePageBreakTokensFromPlain($desc);
        if ($desc !== '') { $lines[] = 'Beschreibung: '.$desc; }
        $rows = \App\Services\OfferFreightSpotService::normalizeRows($data['spot_rows'] ?? []);
        if (!empty($data['spot_tours'])) $rows = \App\Services\OfferFreightSpotService::filterBusinessRows($rows, $countryOptions);
        $pdfTotalSettings = \App\Services\OfferFreightSpotService::pdfTotalSettings($data);
        $packages = \App\Services\SpotPricePackageService::summaries($rows);
        $groups = [];
        foreach ($rows as $rowIndex => $row) {
            $key = ($row['spot_type'] ?? '') === 'ftl' && trim((string)($row['relation_uid'] ?? '')) === ''
                ? 'ftl-row-'.(int)$rowIndex
                : \App\Services\OfferFreightSpotService::relationKey($row);
            if (!isset($groups[$key])) { $groups[$key] = ['head' => $row, 'rows' => []]; }
            $groups[$key]['rows'][] = $row;
        }
        $categoryTotals = ['ltl' => 0.0, 'ftl' => 0.0];
        $categoryHasPrice = ['ltl' => false, 'ftl' => false];
        $groups = array_values($groups);
        $lastGroupByCategory = [];
        foreach ($groups as $groupIndex => $group) {
            $category = ($group['head']['spot_type'] ?? 'ltl') === 'ftl' ? 'ftl' : 'ltl';
            $lastGroupByCategory[$category] = $groupIndex;
        }
        $categoryHasExtraToll = ['ltl' => false, 'ftl' => false];
        $categoryExtraToll = ['ltl' => 0.0, 'ftl' => 0.0];
        $categoryTotalVisible = ['ltl' => false, 'ftl' => false];
        foreach ($groups as $group) {
            $tollHead = (array)($group['head'] ?? []);
            if (!empty($tollHead['price_package'])) { continue; }
            $bucket = ($tollHead['spot_type'] ?? 'ltl') === 'ftl' ? 'ftl' : 'ltl';
            foreach ((array)($group['rows'] ?? []) as $priceRow) {
                if (is_array($priceRow) && trim((string)($priceRow['price'] ?? $priceRow['unit_price'] ?? '')) !== '') { $categoryTotalVisible[$bucket] = true; }
            }
            if (\App\Services\OfferFreightSpotService::relationTollExtra($tollHead)) {
                $categoryHasExtraToll[$bucket] = true;
                $categoryExtraToll[$bucket] += \App\Services\OfferFreightSpotService::relationToll($tollHead);
            }
            $toll = \App\Services\OfferFreightSpotService::relationTollInTotal($tollHead);
            if ($toll <= 0) { continue; }
            $categoryTotals[$bucket] += $toll;
            $categoryHasPrice[$bucket] = true;
            $categoryTotalVisible[$bucket] = true;
        }
        foreach (['ltl', 'ftl'] as $bucket) { $categoryTotalVisible[$bucket] = $categoryTotalVisible[$bucket] && !empty($pdfTotalSettings[$bucket]); }
        $pdfPriceSettings = \App\Services\OfferFreightSpotService::pdfPriceSettings($data);
        $plainRelationNumber = 0;
        foreach ($groups as $groupIndex => $group) {
            $plainRelationNumber++;
            $head = (array)($group['head'] ?? []);
            $lines[] = 'Relation '.str_pad((string)$plainRelationNumber, 2, '0', STR_PAD_LEFT).' · '.self::pdfHeading($head, $countryOptions);
            if (!empty($head['price_package'])) { $lines[] = 'Teil der Gesamtleistung '.$packages[$head['price_package']]['number'].' – nur gemeinsam beauftragbar.'; }
            foreach ((array)($group['rows'] ?? []) as $row) {
                if (!is_array($row)) { continue; }
                $meta = [];
                if (trim((string)($row['weight_kg'] ?? '')) !== '') { $meta[] = 'Gewicht '.(\App\Services\OfferFreightSpotService::priceUpToQuantity($row) ? 'bis ' : '').$row['weight_kg'].' kg'; }
                if (trim((string)($row['pallet_height_cm'] ?? '')) !== '') { $meta[] = 'Höhe '.$row['pallet_height_cm'].' cm'; }
                $descLines = self::cleanDescriptionLines($row, $countryOptions);
                $price = trim((string)($row['price'] ?? $row['unit_price'] ?? ''));
                if ($price !== '' && empty($row['price_package'])) {
                    $rowType = mb_strtolower(trim((string)($row['spot_type'] ?? 'ltl')), 'UTF-8');
                    if (in_array($rowType, ['stueckgut', 'stückgut', 'sg'], true)) { $rowType = 'piecegut'; }
                    $bucket = $rowType === 'ftl' ? 'ftl' : 'ltl';
                    $categoryTotals[$bucket] += \App\Services\OfferFreightSpotService::totalPrice($row);
                    $categoryHasPrice[$bucket] = true;
                }
                $loadingLines = self::loadingLines($row);
                $loadingText = \App\Services\OfferFreightSpotService::priceUpToQuantity($row)
                    ? 'Bis '.($row['quantity'] ?? '').' '.implode(' / ', $loadingLines)
                    : ($row['quantity'] ?? '').' | '.implode(' / ', $loadingLines);
                $lines[] = trim($loadingText.' | '.implode(' · ', $meta).' | '.implode(' · ', $descLines));
            }
            $headType = mb_strtolower(trim((string)($head['spot_type'] ?? 'ltl')), 'UTF-8');
            $tollLine = self::tollLine($head, self::showUnitPriceColumn($pdfPriceSettings, $headType));
            $tollExtra = \App\Services\OfferFreightSpotService::relationTollExtra($head);
            if ($tollLine && !$tollExtra) { $lines[] = $tollLine[0].': '.self::moneyText($tollLine[1], $currencyPrefix); }
            $features = \App\Services\OfferFreightSpotService::relationOptionLines($head);
            if ($features) { $lines[] = 'Leistungsmerkmale: '.implode(' · ', $features); }
            $relationTotal = \App\Services\OfferFreightSpotService::relationTotalWithToll((array)($group['rows'] ?? []));
            if (in_array((string)($head['spot_type'] ?? 'ltl'), ['ltl', 'piecegut'], true) && empty($head['price_package']) && !empty($data['spot_show_ltl_relation_total_price_pdf']) && $relationTotal !== null) {
                $lines[] = ($tollExtra ? 'Preis der Relation: ' : 'Gesamtpreis der Relation: ').self::moneyText($relationTotal, $currencyPrefix);
            }
            if ($tollLine && $tollExtra && (!empty($head['price_package']) || !$categoryTotalVisible[$headType === 'ftl' ? 'ftl' : 'ltl'])) { $lines[] = $tollLine[0].': '.self::moneyText($tollLine[1], $currencyPrefix); }
            $category = ($head['spot_type'] ?? 'ltl') === 'ftl' ? 'ftl' : 'ltl';
            if ($lastGroupByCategory[$category] === $groupIndex && $categoryHasPrice[$category] && !empty($pdfTotalSettings[$category])) {
                $label = ($categoryHasExtraToll[$category] ? 'Preis' : 'Gesamtpreis').($category === 'ftl' ? ' Komplettladung' : ' Stückgut / Teilladung');
                $lines[] = $label.': '.self::moneyText($categoryTotals[$category], $currencyPrefix);
                if ($categoryExtraToll[$category] > 0) { $lines[] = 'zzgl. Mautkosten: '.self::moneyText($categoryExtraToll[$category], $currencyPrefix); }
            }
        }
        foreach ($packages as $package) { $lines[] = $package['label']; }
        $lines[] = OfferFreightTourRenderer::plain($data['spot_tours'] ?? [], $currencyPrefix, $countryOptions ?? []);
        return implode("\n", array_filter($lines));
    }
}
