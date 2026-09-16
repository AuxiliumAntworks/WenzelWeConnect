<?php
namespace App\Views;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Services\RevenueReportingService;

final class RevenueRenderer
{
    public static function moduleNav(string $active): void
    {
        self::flash();$items=['overview'=>['Übersicht','/admin/revenue','database'],'bookings'=>['Buchungen','/admin/revenue/bookings','list'],'mappings'=>['Zuordnungen','/admin/revenue/mappings','link'],'check'=>['Prüfung Datei','/admin/revenue/check-file','search']];echo '<nav class="wc-revenue-nav" aria-label="Umsatzmodul">';foreach($items as $key=>[$label,$href,$icon]){if($key==='mappings'&&!Auth::can('revenue.manage'))continue;echo '<a class="'.($active===$key?'is-active':'').'" href="'.$href.'"><span uk-icon="'.$icon.'"></span><span>'.$label.'</span></a>';}echo '</nav>';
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
        echo '<div class="wc-field"><label class="wc-field__label">Unternehmen / Konzern</label><div class="wc-live-select"><input class="wc-input" id="revenueCustomerSearch" type="search" autocomplete="off" placeholder="Unternehmen suchen" value="'.\e($display).'"><input type="hidden" name="customer_id" id="revenueCustomerId" value="'.($customerId ?: $groupCustomerId).'"><div id="revenueCustomerResults" class="wc-live-select__results"></div></div></div>';
        echo self::select('scope','Auswertungsebene',['company'=>'Unternehmen','group'=>'Konzern'],($groupCustomerId>0?'group':'company'));
        echo '</div><input type="hidden" name="group_customer_id" id="revenueGroupCustomerId" value="'.$groupCustomerId.'"><div class="wc-revenue-filter__actions"><button class="wc-button wc-button--primary"><span uk-icon="search"></span><span>Auswerten</span></button><a class="wc-button wc-button--ghost" href="/admin/revenue">Zurücksetzen</a></div></form>';
        echo self::periodFilterScript().self::customerSearchScript($customerId?:$groupCustomerId,0,true);
    }

    public static function periodFilterScript(): string
    {
        return '<script>(function(){const form=document.querySelector("form[data-revenue-period-form]");if(!form)return;const period=form.querySelector("select[name=period]"),year=form.querySelector("select[name=year]"),week=form.querySelector("select[name=week]");if(!period)return;const fields={year:form.querySelector("[data-revenue-period-field=year]"),quarter:form.querySelector("[data-revenue-period-field=quarter]"),month:form.querySelector("[data-revenue-period-field=month]"),week:form.querySelector("[data-revenue-period-field=week]"),custom:Array.from(form.querySelectorAll("[data-revenue-period-field=custom]"))};function setVisible(field,visible){if(!field)return;field.hidden=!visible;field.querySelectorAll("input,select").forEach(control=>{control.disabled=!visible;});}function isoWeeksInYear(value){const y=Number(value);if(!Number.isInteger(y))return 52;const date=new Date(Date.UTC(y,11,28));const day=date.getUTCDay()||7;date.setUTCDate(date.getUTCDate()+4-day);const yearStart=new Date(Date.UTC(date.getUTCFullYear(),0,1));return Math.ceil((((date-yearStart)/86400000)+1)/7);}function syncWeeks(){if(!year||!week)return;const current=Math.max(1,Number(week.value)||1),max=isoWeeksInYear(year.value);week.innerHTML="";for(let value=1;value<=max;value++){const option=document.createElement("option");option.value=String(value);option.textContent="KW "+String(value).padStart(2,"0");if(value===Math.min(current,max))option.selected=true;week.appendChild(option);}}function sync(){const mode=period.value;setVisible(fields.year,["week","month","quarter","year"].includes(mode));setVisible(fields.quarter,mode==="quarter");setVisible(fields.month,mode==="month");setVisible(fields.week,mode==="week");fields.custom.forEach(field=>setVisible(field,mode==="custom"));if(mode==="week")syncWeeks();}period.addEventListener("change",sync);if(year)year.addEventListener("change",()=>{if(period.value==="week")syncWeeks();});sync();})();</script>';
    }

    public static function customerSearchScript(int $selectedCustomerId=0,int $selectedAddressId=0,bool $withScope=false): string
    {
        return '<script>(function(){const search=document.getElementById("revenueCustomerSearch"),id=document.getElementById("revenueCustomerId"),box=document.getElementById("revenueCustomerResults"),address=document.getElementById("revenueAddressId"),group=document.getElementById("revenueGroupCustomerId"),scope=document.querySelector("select[name=scope]");if(!search||!id||!box)return;let timer=null;function esc(v){return String(v||"").replace(/[&<>\"]/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[c]));}function loadAddresses(cid,selected){if(!address)return;fetch("/admin/revenue/customer-addresses?customer_id="+encodeURIComponent(cid),{credentials:"same-origin"}).then(r=>r.json()).then(rows=>{address.innerHTML="";rows.forEach(r=>{const o=document.createElement("option");o.value=r.id;o.textContent=r.label;if(String(r.id)===String(selected))o.selected=true;address.appendChild(o);});});}search.addEventListener("input",()=>{id.value="";if(group)group.value="";clearTimeout(timer);const q=search.value.trim();if(q.length<2){box.innerHTML="";box.classList.remove("is-open");return;}timer=setTimeout(()=>fetch("/admin/revenue/customer-search?q="+encodeURIComponent(q),{credentials:"same-origin"}).then(r=>r.json()).then(rows=>{box.innerHTML=rows.map(r=>`<button type="button" data-id="${r.id}" data-name="${esc(r.name)}"><strong>${esc(r.name)}</strong><span>${esc(r.main_customer_number)} · ${esc(r.zip)} ${esc(r.city)}</span></button>`).join("");box.classList.toggle("is-open",rows.length>0);}),220);});box.addEventListener("click",e=>{const b=e.target.closest("button[data-id]");if(!b)return;id.value=b.dataset.id;search.value=b.dataset.name;box.classList.remove("is-open");if(group)group.value=(scope&&scope.value==="group")?b.dataset.id:"";loadAddresses(b.dataset.id,'.(int)$selectedAddressId.');});if(scope&&group){scope.addEventListener("change",()=>{group.value=scope.value==="group"?id.value:"";});}if('.(int)$selectedCustomerId.'>0)loadAddresses('.(int)$selectedCustomerId.','.(int)$selectedAddressId.');document.addEventListener("click",e=>{if(!box.contains(e.target)&&e.target!==search)box.classList.remove("is-open");});})();</script>';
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

    public static function bookingsUrl(array $filters): string{$q=['period'=>(($filters['granularity']??'')==='week'?'week':'custom'),'from'=>$filters['from']??'','to'=>$filters['to']??'','source'=>$filters['source']??''];if(!empty($filters['customer_id']))$q['customer_id']=$filters['customer_id'];if(!empty($filters['group_customer_id']))$q['group_customer_id']=$filters['group_customer_id'];return '/admin/revenue/bookings?'.http_build_query($q);}

    public static function money(float $value): string{return number_format($value,2,',','.').' €';}

    public static function percent(mixed $value): string{return $value===null||$value===''?'—':number_format((float)$value,2,',','.').' %';}

    public static function flags(string $json): array{$v=json_decode($json,true);return is_array($v)?array_values(array_filter(array_map('strval',$v))):[];}

    public static function flagLabel(string $flag): string{return ['margin_mismatch'=>'DB weicht von Umsatz − Kosten ab','margin_percent_mismatch'=>'Importierter DB-%-Wert weicht ab','future_period'=>'Zukünftige Periode','negative_margin'=>'Negativer Deckungsbeitrag','negative_revenue'=>'Negativer Umsatz','missing_customer_number'=>'Shipping.net-Kundennummer fehlt','ambiguous_customer_number_mapping'=>'SN-Kundennummer ist mehrfach hinterlegt','informational_address_number_mismatch'=>'Informative SN-Adressnummer weicht ab','ambiguous_address_mapping'=>'Adressnummer ist mehrfach hinterlegt','customer_number_mismatch'=>'Kundennummer der Buchung weicht von der hinterlegten Kundennummer ab','customer_number_mapping_available'=>'Kundennummer ist bereits hinterlegt; Adressnummer muss noch zugeordnet werden'][$flag]??$flag;}

    public static function prettyJson(string $json): string{$d=json_decode($json,true);return is_array($d)?(json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?:$json):$json;}

    public static function notFound(?array $user): bool{Layout::pageStart('Nicht gefunden','Die angeforderte Umsatzseite existiert nicht.',$user,'Controlling');echo Ui::emptyState('Seite nicht gefunden','','warning');Layout::pageEnd();return true;}

}
