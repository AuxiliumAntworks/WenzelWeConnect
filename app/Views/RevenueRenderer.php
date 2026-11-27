<?php
namespace App\Views;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Auth\Auth;
use App\Services\RevenueReportingService;

final class RevenueRenderer
{
    /** @param array<string,scalar> $bookingsQuery Filter, die der Reiter „Buchungen“ übernimmt (Nutzerauftrag 20.11.2026). */
    public static function moduleNav(string $active, array $flash = [], array $bookingsQuery = []): void
    {
        foreach ($flash as $type => $message) { Ui::toast((string)$message, (string)$type); }
        // Nutzerauftrag 20.11.2026 (alle Mandanten): Reiter „Zuordnungen“ und „Prüfung Datei“ (wie zuvor „Budgetplanung“) entfernt.
        // Die Seiten bleiben über die vorhandenen Links erreichbar (nicht zugeordnete Buchungen, „Zuordnen“, „Externe Nummern“).
        $bookingsQuery=array_filter($bookingsQuery,static fn($v):bool=>$v!==''&&$v!==null&&$v!==0&&$v!=='0');
        $items=['overview'=>['Übersicht','/system/revenue','database'],'bookings'=>['Buchungen','/system/revenue/bookings'.($bookingsQuery?'?'.http_build_query($bookingsQuery):''),'list']];echo '<nav class="wc-revenue-nav" aria-label="Umsatzmodul">';foreach($items as $key=>[$label,$href,$icon]){echo '<a class="'.($active===$key?'is-active':'').'" href="'.\e($href).'"><span uk-icon="'.$icon.'"></span><span>'.$label.'</span></a>';}echo '</nav>';
    }

    public static function filterForm(array $range,string $source,int $customerId,int $groupCustomerId,?array $selectedCustomer,array $availableYears=[]): void
    {
        $display = (string)($selectedCustomer['name'] ?? '');
        $preset = (string)($range['preset'] ?? 'year');
        $selectedYear = (int)($range['year'] ?? date('Y'));
        $selectedMonth = min(12, max(1, (int)($range['month'] ?? date('n'))));
        $selectedQuarter = min(4, max(1, (int)($range['quarter'] ?? (int)ceil((int)date('n') / 3))));
        $selectedWeek = min(53, max(1, (int)($range['week'] ?? date('W'))));
        $years = array_values(array_unique(array_filter(array_map('intval', array_merge($availableYears, [$selectedYear, (int)date('Y')])), static fn(int $year): bool => $year >= 1900 && $year <= 2200)));
        rsort($years, SORT_NUMERIC);
        $yearOptions = [];
        foreach ($years as $year) { $yearOptions[(string)$year] = (string)$year; }

        $monthOptions = [
            '1'=>'Jänner','2'=>'Februar','3'=>'März','4'=>'April','5'=>'Mai','6'=>'Juni',
            '7'=>'Juli','8'=>'August','9'=>'September','10'=>'Oktober','11'=>'November','12'=>'Dezember',
        ];
        $quarterOptions = ['1'=>'Q1','2'=>'Q2','3'=>'Q3','4'=>'Q4'];
        $maxWeek = (int)(new \DateTimeImmutable($selectedYear.'-12-28'))->format('W');
        $selectedWeek = min($selectedWeek, $maxWeek);
        $weekOptions = [];
        for ($week = 1; $week <= $maxWeek; $week++) {
            $weekOptions[(string)$week] = 'KW '.str_pad((string)$week, 2, '0', STR_PAD_LEFT);
        }

        $usesYear = in_array($preset, ['week','month','quarter','year'], true);
        $fieldState = static function (bool $visible): array {
            return [$visible ? '' : ' hidden', $visible ? '' : ' disabled'];
        };
        [$yearHidden, $yearDisabled] = $fieldState($usesYear);
        [$monthHidden, $monthDisabled] = $fieldState($preset === 'month');
        [$quarterHidden, $quarterDisabled] = $fieldState($preset === 'quarter');
        [$weekHidden, $weekDisabled] = $fieldState($preset === 'week');
        [$customHidden, $customDisabled] = $fieldState($preset === 'custom');

        $renderPeriodSelect = static function (string $name, string $label, array $options, string $value, string $hidden, string $disabled): string {
            $html = '<div class="wc-field wc-revenue-period-field" data-revenue-period-field="'.\e($name).'"'.$hidden.'>';
            $html .= '<label class="wc-field__label" for="rev-'.\e($name).'">'.\e($label).'</label>';
            $html .= '<select class="wc-select" id="rev-'.\e($name).'" name="'.\e($name).'"'.$disabled.'>';
            foreach ($options as $optionValue => $optionLabel) {
                $html .= '<option value="'.\e((string)$optionValue).'"'.((string)$optionValue === $value ? ' selected' : '').'>'.\e((string)$optionLabel).'</option>';
            }
            return $html.'</select></div>';
        };

        echo '<form class="wc-revenue-filter" method="get" data-revenue-period-form>';
        echo '<div class="wc-revenue-filter__grid">';
        echo self::select('period','Zeitraum',['week'=>'Woche','month'=>'Monat','quarter'=>'Quartal','halfyear'=>'Halbjahr','year'=>'Jahr','custom'=>'Benutzerdefiniert'],$preset);
        echo $renderPeriodSelect('year', 'Jahr', $yearOptions, (string)$selectedYear, $yearHidden, $yearDisabled);
        echo $renderPeriodSelect('quarter', 'Quartal', $quarterOptions, (string)$selectedQuarter, $quarterHidden, $quarterDisabled);
        echo $renderPeriodSelect('month', 'Monat', $monthOptions, (string)$selectedMonth, $monthHidden, $monthDisabled);
        echo $renderPeriodSelect('week', 'Kalenderwoche', $weekOptions, (string)$selectedWeek, $weekHidden, $weekDisabled);
        echo '<div class="wc-field wc-revenue-period-field" data-revenue-period-field="custom"'.$customHidden.'><label class="wc-field__label" for="rev-from">Von</label><input class="wc-input" id="rev-from" name="from" type="date" value="'.\e((string)$range['from']).'"'.$customDisabled.'></div>';
        echo '<div class="wc-field wc-revenue-period-field" data-revenue-period-field="custom"'.$customHidden.'><label class="wc-field__label" for="rev-to">Bis</label><input class="wc-input" id="rev-to" name="to" type="date" value="'.\e((string)$range['to']).'"'.$customDisabled.'></div>';
        echo self::select('source','Quelle',[''=>'Kumuliert / alle','shippingnet'=>'Shipping.net','translogica'=>'Translogica'],$source);
        echo self::customerField($display, $customerId, $groupCustomerId);
        echo self::scopeField($groupCustomerId);
        echo '</div><input type="hidden" name="group_customer_id" id="revenueGroupCustomerId" value="'.$groupCustomerId.'"><div class="wc-revenue-filter__actions"><button class="wc-button wc-button--primary"><span uk-icon="search"></span><span>Auswerten</span></button><a class="wc-button wc-button--ghost" href="/system/revenue">Zurücksetzen</a></div></form>';
        echo self::periodFilterScript().self::customerSearchScript($customerId?:$groupCustomerId,0,true);
    }

    /** Firmen-Livesuche „Unternehmen / Konzern“ (Übersicht und Buchungen, gemeinsame company-picker-Komponente). */
    public static function customerField(string $display, int $customerId, int $groupCustomerId): string
    {
        return '<div class="wc-field"><label class="wc-field__label">Unternehmen / Konzern</label><div class="wc-live-select"><input class="wc-input" id="revenueCustomerSearch" type="search" autocomplete="off" placeholder="Unternehmen suchen" value="'.\e($display).'"><input type="hidden" name="customer_id" id="revenueCustomerId" value="'.($customerId ?: $groupCustomerId).'"><div id="revenueCustomerResults" class="wc-live-select__results"></div></div></div>';
    }

    public static function scopeField(int $groupCustomerId): string
    {
        return self::select('scope','Auswertungsebene',['company'=>'Unternehmen','group'=>'Konzern'],($groupCustomerId>0?'group':'company'));
    }

    /**
     * Kennzahlen einer Buchung als Balken (Nutzerauftrag 20.11.2026, alle Mandanten/Quellen): Umsatz = Kosten + DB,
     * bei Translogica zusätzlich Umsatz = Fracht + Treibstoffzuschlag sowie verrechneter Betrag, €/km und €/t.
     * @param array<string,mixed> $row revenue_facts-Zeile
     * @param array<string,mixed>|null $tl TranslogicaRevenueDetail::forOrderNo()
     */
    public static function bookingFigures(array $row, ?array $tl): string
    {
        $revenue = (float)$row['revenue'];
        $costs = (float)$row['costs'];
        $margin = (float)$row['contribution_margin'];
        $html = '<div><div class="wc-card"><h3>Kennzahlen</h3>';
        $html .= '<div class="wc-revenue-split__total"><span>Umsatz</span><strong>'.self::money($revenue).'</strong></div>';
        $html .= self::splitBar('Umsatz aufgeteilt in Kosten und Deckungsbeitrag', $revenue, [
            ['Kosten', $costs, 'costs'],
            ['Deckungsbeitrag', $margin, 'margin'],
        ]);
        $diesel = $tl !== null ? (float)$tl['diesel'] : 0.0;
        if ($tl !== null && abs($diesel) >= 0.005) {
            $html .= self::splitBar('Umsatz aufgeteilt in Fracht und Treibstoffzuschlag', $revenue, [
                ['Fracht ohne Treibstoffzuschlag', $revenue - $diesel, 'freight'],
                ['Treibstoffzuschlag', $diesel, 'diesel'],
            ]);
        }
        $facts = [];
        if ($tl !== null) {
            $facts[] = 'Verrechnet '.self::money((float)$tl['invoiced']);
            if ((float)$tl['km_total'] > 0) { $facts[] = number_format($revenue / (float)$tl['km_total'], 2, ',', '.').' €/km'; }
            if ((float)$tl['weight_kg'] > 0) { $facts[] = number_format($revenue / ((float)$tl['weight_kg'] / 1000), 0, ',', '.').' €/t'; }
        }
        if ($facts) { $html .= '<p class="wc-revenue-split__facts">'.\e(implode(' · ', $facts)).'</p>'; }
        // Werte, die die Balken nicht zeigen: abweichender berechneter DB und importierter DB-%.
        $extra = '';
        if (abs((float)$row['contribution_margin_calculated'] - $margin) >= 0.005) { $extra .= '<dt>Deckungsbeitrag berechnet</dt><dd>'.self::money((float)$row['contribution_margin_calculated']).'</dd>'; }
        if ($row['contribution_margin_percent_imported'] !== null && $row['contribution_margin_percent_imported'] !== '') { $extra .= '<dt>DB % importiert</dt><dd>'.self::percent($row['contribution_margin_percent_imported']).'</dd>'; }
        if ($extra !== '') { $html .= '<dl class="uk-description-list">'.$extra.'</dl>'; }
        return $html.'</div></div></div>';
    }

    /** @param list<array{0:string,1:float,2:string}> $parts */
    private static function splitBar(string $label, float $total, array $parts): string
    {
        $positive = array_sum(array_map(static fn(array $p): float => max(0.0, $p[1]), $parts));
        $base = max($positive, abs($total), 0.01);
        $bar = '<div class="wc-revenue-split__bar" role="img" aria-label="'.\e($label.': '.implode(', ', array_map(static fn(array $p): string => $p[0].' '.self::plainMoney($p[1]), $parts))).'">';
        $legend = '<ul class="wc-revenue-split__legend">';
        foreach ($parts as [$name, $value, $kind]) {
            $share = $total != 0.0 ? $value / $total * 100 : null;
            if ($value > 0) { $bar .= '<span class="wc-revenue-split__part wc-revenue-split__part--'.\e($kind).'" style="flex-basis:'.round($value / $base * 100, 2).'%"></span>'; }
            $legend .= '<li><span class="wc-revenue-split__swatch wc-revenue-split__part--'.\e($kind).'" aria-hidden="true"></span><span>'.\e($name).'</span><strong'.($value < 0 ? ' class="wc-revenue-split__negative"' : '').'>'.self::money($value).'</strong><span class="wc-revenue-split__share">'.($share === null ? '—' : number_format($share, 1, ',', '.').' %').'</span></li>';
        }
        return '<div class="wc-revenue-split">'.$bar.'</div>'.$legend.'</ul></div>';
    }

    private static function plainMoney(float $value): string
    {
        return number_format($value, 2, ',', '.').' €';
    }

    /**
     * Quelldaten einer Buchung; bei Translogica gegliedert in Auftrag, Leistung und Belege (Nutzerauftrag 20.11.2026).
     * @param array<string,mixed>|null $tl
     */
    public static function bookingSourceData(string $rawJson, ?array $tl): string
    {
        $table = static function (array $rows): string {
            $html = '<div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><tbody>';
            foreach ($rows as $key => $value) {
                $html .= '<tr><th>'.\e((string)$key).'</th><td>'.\e(is_scalar($value) ? (string)$value : (json_encode($value, JSON_UNESCAPED_UNICODE) ?: '')).'</td></tr>';
            }
            return $html.'</tbody></table></div>';
        };
        $raw = json_decode($rawJson, true);
        $raw = is_array($raw) ? $raw : [];
        if ($tl === null) {
            return '<div class="wc-card uk-margin-top"><h3>Quelldaten</h3>'.$table($raw).'</div>';
        }
        $data = (array)$tl['raw'];
        $html = '<div class="uk-grid-small uk-child-width-1-2@l uk-margin-top" uk-grid>';
        foreach (\App\Services\TranslogicaRevenueDetail::GROUPS as $title => $keys) {
            $rows = [];
            foreach ($keys as $key) { if (isset($data[$key]) && (string)$data[$key] !== '') { $rows[$key] = $data[$key]; } }
            $html .= '<div><div class="wc-card"><h3>'.\e($title).'</h3>'.$table($rows).'</div></div>';
        }
        $html .= '</div><div class="wc-card uk-margin-top"><h3>Belege</h3>';
        if ($tl['documents'] === []) {
            $html .= '<p class="w-muted">Zu diesem Auftrag gibt es noch keine Belege.</p>';
        } else {
            $html .= '<div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Belegnummer</th><th>Belegart</th><th>Datum</th><th class="uk-text-right">Betrag</th></tr></thead><tbody>';
            foreach ($tl['documents'] as $d) {
                $date = preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)$d['date'], $m) === 1 ? $m[3].'.'.$m[2].'.'.$m[1] : '';
                $html .= '<tr><td><code>'.\e((string)$d['no']).'</code></td><td>'.\e((string)$d['label']).(empty($d['counts']) ? ' <span class="w-muted">(zählt nicht)</span>' : '').'</td><td>'.\e($date).'</td><td class="uk-text-right">'.self::money((float)$d['amount']).'</td></tr>';
            }
            $html .= '<tr class="wc-revenue-total-row"><td colspan="3"><strong>Verrechnet</strong></td><td class="uk-text-right"><strong>'.self::money((float)$tl['invoiced']).'</strong></td></tr></tbody></table></div>';
        }
        return $html.'</div>';
    }

    public static function periodFilterScript(): string
    {
        return '<script>(function(){const form=document.querySelector("form[data-revenue-period-form]");if(!form)return;const period=form.querySelector("select[name=period]"),year=form.querySelector("select[name=year]"),week=form.querySelector("select[name=week]");if(!period)return;const fields={year:form.querySelector("[data-revenue-period-field=year]"),quarter:form.querySelector("[data-revenue-period-field=quarter]"),month:form.querySelector("[data-revenue-period-field=month]"),week:form.querySelector("[data-revenue-period-field=week]"),custom:Array.from(form.querySelectorAll("[data-revenue-period-field=custom]"))};function setVisible(field,visible){if(!field)return;field.hidden=!visible;field.querySelectorAll("input,select").forEach(control=>{control.disabled=!visible;});}function isoWeeksInYear(value){const y=Number(value);if(!Number.isInteger(y))return 52;const date=new Date(Date.UTC(y,11,28));const day=date.getUTCDay()||7;date.setUTCDate(date.getUTCDate()+4-day);const yearStart=new Date(Date.UTC(date.getUTCFullYear(),0,1));return Math.ceil((((date-yearStart)/86400000)+1)/7);}function syncWeeks(){if(!year||!week)return;const current=Math.max(1,Number(week.value)||1),max=isoWeeksInYear(year.value);week.innerHTML="";for(let value=1;value<=max;value++){const option=document.createElement("option");option.value=String(value);option.textContent="KW "+String(value).padStart(2,"0");if(value===Math.min(current,max))option.selected=true;week.appendChild(option);}}function sync(){const mode=period.value;setVisible(fields.year,["week","month","quarter","year"].includes(mode));setVisible(fields.quarter,mode==="quarter");setVisible(fields.month,mode==="month");setVisible(fields.week,mode==="week");fields.custom.forEach(field=>setVisible(field,mode==="custom"));if(mode==="week")syncWeeks();}period.addEventListener("change",sync);if(year)year.addEventListener("change",()=>{if(period.value==="week")syncWeeks();});sync();})();</script>';
    }

    public static function customerSearchScript(int $selectedCustomerId=0,int $selectedAddressId=0,bool $withScope=false): string
    {
        return '<script>(function(){
            const input=document.getElementById("revenueCustomerSearch"),value=document.getElementById("revenueCustomerId"),box=document.getElementById("revenueCustomerResults"),address=document.getElementById("revenueAddressId"),group=document.getElementById("revenueGroupCustomerId"),scope=document.querySelector("select[name=scope]");
            if(!input||!value)return;box.hidden=true;let addressVersion=0;
            async function loadAddresses(cid,selected){
                const version=++addressVersion;if(!address)return;
                address.replaceChildren(new Option("Hauptadresse aus Kundenstamm","0"));if(!cid)return;
                try{const response=await fetch("/system/revenue/customer-addresses?customer_id="+encodeURIComponent(cid),{headers:{Accept:"application/json"}});if(!response.ok)throw Error();const rows=await response.json();if(version!==addressVersion)return;
                address.replaceChildren();rows.forEach(row=>address.add(new Option(row.label,row.id,false,String(row.id)===String(selected))));}catch(error){if(version===addressVersion)address.replaceChildren(new Option("Adressen konnten nicht geladen werden","0"));}
            }
            WenzelCompanyPicker.mount({input:input,value:value,label:"Unternehmen / Konzern",
                search:async(q,signal)=>{const response=await fetch("/system/revenue/customer-search?q="+encodeURIComponent(q),{signal:signal,headers:{Accept:"application/json"}});if(!response.ok)throw Error();return response.json();},
                onSelect:item=>{if(group)group.value=scope&&scope.value==="group"?item.id:"";loadAddresses(item.id,0);},
                onClear:()=>{if(group)group.value="";loadAddresses("",0);}
            });
            if(scope&&group)scope.addEventListener("change",()=>{group.value=scope.value==="group"?value.value:"";});
            if('.(int)$selectedCustomerId.'>0)loadAddresses('.(int)$selectedCustomerId.','.(int)$selectedAddressId.');
        })();</script>';
    }

    public static function overviewCharts(array $byMonth, array $byTeam, array $range, string $scopeTitle, int $bookingCount): void
    {
        $settings = Layout::settings();
        $validColor = static function (mixed $value, string $fallback): string {
            $candidate = strtoupper(trim((string)$value));
            return preg_match('/^#[0-9A-F]{6}$/', $candidate) ? $candidate : $fallback;
        };
        $revenueColor = $validColor($settings['chart_revenue_color'] ?? '', '#82BC21');
        $marginColor = $validColor($settings['chart_margin_color'] ?? '', '#111429');
        $teamDefaults = ['#82BC21','#111429','#2F6FA3','#E7A73D','#8B5FBF','#2A9D8F','#D96C6C','#65758B','#4B8BBE','#C56B9B','#6E8F3D','#B55A30','#3B7C7E','#8A6BBE','#9B7A2F','#5F7F95'];
        $teamPalette = [];
        foreach ($teamDefaults as $index => $fallback) {
            $teamPalette[] = $validColor($settings['chart_team_color_'.($index + 1)] ?? '', $fallback);
        }

        $chartSeries = RevenueReportingService::adaptiveChartSeries(
            $byMonth,
            (string)($range['from'] ?? ''),
            (string)($range['to'] ?? '')
        );
        $chartGranularityLabel = (string)($chartSeries['granularity_label'] ?? 'Monatliche');
        $lineConfig = [
            'labels'=>$chartSeries['labels'] ?? [],
            'series'=>[
                ['label'=>'Umsatz','color'=>$revenueColor,'values'=>$chartSeries['revenue'] ?? []],
                ['label'=>'Deckungsbeitrag','color'=>$marginColor,'values'=>$chartSeries['margin'] ?? []],
            ],
            'currency'=>'EUR',
            'granularity'=>$chartSeries['granularity'] ?? 'month',
            'ariaLabel'=>'Liniendiagramm mit Umsatz und Deckungsbeitrag für '.self::chartPeriodLabel($range),
        ];

        $positiveTeams = [];
        $nonPositiveTeams = [];
        foreach ($byTeam as $row) {
            $value = round((float)($row['revenue'] ?? 0), 2);
            $label = trim((string)($row['group_key'] ?? ''));
            if ($label === '' || $label === '—') { $label = 'Ohne Team'; }
            if ($value <= 0) {
                $nonPositiveTeams[] = $label;
                continue;
            }
            $positiveTeams[] = ['label'=>$label,'value'=>$value];
        }
        $pieItems = [];
        foreach ($positiveTeams as $index => $row) {
            $pieItems[] = [
                'label'=>(string)$row['label'],
                'value'=>(float)$row['value'],
                'color'=>$teamPalette[$index % count($teamPalette)],
            ];
        }
        $pieConfig = [
            'items'=>$pieItems,
            'currency'=>'EUR',
            'ariaLabel'=>'Tortendiagramm der Umsätze nach Teams für '.self::chartPeriodLabel($range),
        ];

        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $lineJson = json_encode($lineConfig, $jsonFlags) ?: '{}';
        $pieJson = json_encode($pieConfig, $jsonFlags) ?: '{}';
        $periodLabel = self::chartPeriodLabel($range);
        $scopeDescription = $scopeTitle === 'Gesamtübersicht' ? 'in der gefilterten Gesamtübersicht' : 'für '.$scopeTitle;

        echo '<div class="wc-revenue-chart-grid uk-margin-top">';
        echo '<section class="wc-card wc-chart-card" aria-labelledby="revenue-overview-line-title"><div class="wc-chart-card__header"><div><h4 id="revenue-overview-line-title">Umsatz und Deckungsbeitrag · '.\e($periodLabel).'</h4><p>'.\e($chartGranularityLabel).' Entwicklung '.\e($scopeDescription).'.</p></div></div>';
        if ($bookingCount > 0 && $byMonth) {
            echo '<div class="wc-chart-host" data-wc-chart="line" data-chart-config="revenueOverviewLineChart"></div><script type="application/json" id="revenueOverviewLineChart">'.$lineJson.'</script>';
        } else {
            echo '<div class="wc-chart-empty">Für '.\e($periodLabel).' sind keine Monatswerte vorhanden.</div>';
        }
        echo '</section>';

        echo '<section class="wc-card wc-chart-card" aria-labelledby="revenue-overview-team-title"><div class="wc-chart-card__header"><div><h4 id="revenue-overview-team-title">Umsatz nach Teams · '.\e($periodLabel).'</h4><p>Anteil der Teams am positiven Nettoumsatz '.\e($scopeDescription).'.</p></div></div>';
        if ($pieItems) {
            echo '<div class="wc-chart-host" data-wc-chart="pie" data-chart-config="revenueOverviewTeamChart"></div><script type="application/json" id="revenueOverviewTeamChart">'.$pieJson.'</script>';
            if ($nonPositiveTeams) {
                $shown = array_slice($nonPositiveTeams, 0, 8);
                $suffix = count($nonPositiveTeams) > count($shown) ? ' und '.(count($nonPositiveTeams) - count($shown)).' weitere' : '';
                echo '<div class="wc-chart-note">Nicht im Anteilsdiagramm, weil kein positiver Nettoumsatz vorhanden ist: '.\e(implode(', ', $shown).$suffix).'.</div>';
            }
        } else {
            echo '<div class="wc-chart-empty">Für '.\e($periodLabel).' sind keine positiven Teamumsätze vorhanden.</div>';
        }
        echo '</section></div><script src="/assets/admin/revenue-charts.js?v=1385" defer></script>';
    }

    public static function chartPeriodLabel(array $range): string
    {
        $preset = (string)($range['preset'] ?? 'custom');
        $from = new \DateTimeImmutable((string)($range['from'] ?? 'now'));
        $to = new \DateTimeImmutable((string)($range['to'] ?? 'now'));
        if ($preset === 'year') { return (string)($range['year'] ?? $from->format('Y')); }
        if ($preset === 'month') {
            $months = [1=>'Jänner',2=>'Februar',3=>'März',4=>'April',5=>'Mai',6=>'Juni',7=>'Juli',8=>'August',9=>'September',10=>'Oktober',11=>'November',12=>'Dezember'];
            return $months[(int)($range['month'] ?? $from->format('n'))].' '.(string)($range['year'] ?? $from->format('Y'));
        }
        if ($preset === 'quarter') {
            return 'Q'.(int)($range['quarter'] ?? (int)ceil((int)$from->format('n') / 3)).' '.(string)($range['year'] ?? $from->format('Y'));
        }
        if ($preset === 'week') {
            return 'KW '.str_pad((string)(int)($range['week'] ?? $from->format('W')), 2, '0', STR_PAD_LEFT).' · '.(string)($range['year'] ?? $from->format('o'));
        }
        return $from->format('d.m.Y').'–'.$to->format('d.m.Y');
    }

    public static function summaryTable(string $title,array $rows,callable $label,string $type=''): string
    {
        return self::view('revenue/summary-table', [
            'title' => $title,
            'rows' => $rows,
            'label' => $label,
            'type' => $type,
            'moneyFormatter' => static fn(float $value): string => self::money($value),
            'percentFormatter' => static fn(mixed $value): string => self::percent($value),
        ]);
    }

    public static function view(string $view, array $data = []): string{static $renderer=null;$renderer ??= new ViewRenderer();return $renderer->render($view,$data);}

    public static function kpi(string $label,string $value,string $meta,string $icon): void{echo self::view('revenue/kpi-card',['label'=>$label,'value'=>$value,'meta'=>$meta,'icon'=>$icon]);}

    public static function select(string $name,string $label,array $options,string $value): string{$html='<div class="wc-field"><label class="wc-field__label" for="rev-'.\e($name).'">'.\e($label).'</label><select class="wc-select" id="rev-'.\e($name).'" name="'.\e($name).'">';foreach($options as $v=>$l)$html.='<option value="'.\e((string)$v).'"'.((string)$v===(string)$value?' selected':'').'>'.\e((string)$l).'</option>';return $html.'</select></div>';}

    public static function input(string $name,string $label,string $value,string $type='text',string $placeholder='',bool $required=false): string{return '<div class="wc-field"><label class="wc-field__label" for="rev-'.\e($name).'">'.\e($label).($required?' *':'').'</label><input class="wc-input" id="rev-'.\e($name).'" name="'.\e($name).'" type="'.\e($type).'" value="'.\e($value).'" placeholder="'.\e($placeholder).'"'.($required?' required':'').'></div>';}

    public static function pagination(int $total,int $page,int $perPage,array $query): string{$pages=max(1,(int)ceil($total/$perPage));$html='<div class="wc-pagination"><div class="wc-pagination__meta">'.($total?((($page-1)*$perPage)+1):0).'–'.min($total,$page*$perPage).' von '.$total.'</div><nav class="wc-pagination__links">';for($i=max(1,$page-2);$i<=min($pages,$page+2);$i++){$q=$query;$q['page']=$i;$q['per_page']=$perPage;$html.=$i===$page?'<span class="wc-pagination__link is-active">'.$i.'</span>':'<a class="wc-pagination__link" href="?'.\e(http_build_query($q)).'">'.$i.'</a>'; }return $html.'</nav></div>';}

    public static function bookingsUrl(array $filters): string{$q=['period'=>(($filters['granularity']??'')==='week'?'week':'custom'),'from'=>$filters['from']??'','to'=>$filters['to']??'','source'=>$filters['source']??''];if(!empty($filters['customer_id']))$q['customer_id']=$filters['customer_id'];if(!empty($filters['group_customer_id']))$q['group_customer_id']=$filters['group_customer_id'];return '/system/revenue/bookings?'.http_build_query($q);}

    public static function money(float $value): string{return number_format($value,2,',','.').' €';}

    public static function percent(mixed $value): string{return $value===null||$value===''?'—':number_format((float)$value,2,',','.').' %';}

    public static function flags(string $json): array{$v=json_decode($json,true);return is_array($v)?array_values(array_filter(array_map('strval',$v))):[];}

    public static function flagLabel(string $flag): string{return ['margin_mismatch'=>'DB weicht von Umsatz − Kosten ab','margin_percent_mismatch'=>'Importierter DB-%-Wert weicht ab','future_period'=>'Zukünftige Periode','negative_margin'=>'Negativer Deckungsbeitrag','negative_revenue'=>'Negativer Umsatz','missing_customer_number'=>'Shipping.net-Kundennummer fehlt','ambiguous_customer_number_mapping'=>'SN-Kundennummer ist mehrfach hinterlegt','informational_address_number_mismatch'=>'Informative SN-Adressnummer weicht ab','ambiguous_address_mapping'=>'Adressnummer ist mehrfach hinterlegt','customer_number_mismatch'=>'Kundennummer der Buchung weicht von der hinterlegten Kundennummer ab','customer_number_mapping_available'=>'Kundennummer ist bereits hinterlegt; Adressnummer muss noch zugeordnet werden'][$flag]??$flag;}

    public static function prettyJson(string $json): string{$d=json_decode($json,true);return is_array($d)?(json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?:$json):$json;}

    public static function notFound(?array $user): bool{Layout::pageStart('Nicht gefunden','Die angeforderte Umsatzseite existiert nicht.',$user,'Controlling');echo Ui::emptyState('Seite nicht gefunden','','warning');Layout::pageEnd();return true;}

}
