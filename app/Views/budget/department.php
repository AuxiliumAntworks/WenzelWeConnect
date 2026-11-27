<?php
declare(strict_types=1);
use App\Admin\Layout;
use App\Admin\Ui;
use App\Services\{BudgetNotificationService,BudgetPositionCatalog as C};
use App\Views\BudgetRenderer as B;

$title=$department['number'].' – '.$department['name'];
$closed=$plan!==null && $plan['status']==='closed';
$subtitle=array_filter(['Budget '.$year,$department['manager_name']!==''?'Abteilungs-/Bereichsleitung: '.$department['manager_name']:'','KST '.$department['cost_center'],$deadline?'Abgabetermin '.date('d.m.Y',strtotime((string)$deadline)):'']);
page_back_action('/system/controlling/budget?year='.$year,'Zurück zur Übersicht');
Layout::pageStart($title,implode(' · ',$subtitle),$user,'Controlling');
foreach ($flash as $type=>$message) Ui::toast((string)$message,(string)$type);
echo B::assetTags();

$field=static function(string $key,string $part) use ($errors): array {
    $id='bl-'.str_replace(':','-',$key).'-'.$part;
    $error=$errors[$key.':'.preg_replace('/^m/','',$part)]??($errors[$key.':'.$part]??'');
    return [$id,$error];
};
$monthInput=static function(string $key,int $m) use ($lines,$field,$editable): string {
    [$id,$error]=$field($key,'m'.$m);
    $raw=$lines[$key]['raw'][$m]??null;
    $value=$raw??B::money($lines[$key]['months'][$m]);
    if (!$editable) return '<span class="wc-budget-value">'.e($value).'</span>';
    $html='<input class="wc-input wc-budget-input" id="'.e($id).'" name="lines['.e($key).'][m]['.$m.']" value="'.e($value).'" inputmode="decimal" autocomplete="off" data-budget-month="'.$m.'" aria-label="'.e(C::MONTHS[$m-1]).'"'.($error!==''?' aria-invalid="true" aria-describedby="'.e($id).'-err"':'').'>';
    return $html.($error!==''?'<span class="wc-field__error" id="'.e($id).'-err">'.e($error).'</span>':'');
};
// Eine Notiz je Umsatzerlösbereich und eine für Aufwendungen (Nutzerentscheidung 18.11.2026): Editor.js, ohne Variablenauswahl.
$noteField=static function(string $area) use ($notes,$errors,$editable): string {
    $label=C::NOTE_AREAS[$area];$value=(string)($notes[$area]??'');$id='budget-note-'.$area;$error=$errors['note:'.$area]??'';
    if (!$editable) {
        $html=editorjs_html($value);
        return $html===''?'':'<div class="wc-field wc-budget-note-field"><span class="wc-field__label">'.e($label).'</span><div class="wc-budget-note-view">'.$html.'</div></div>';
    }
    return '<div class="wc-field wc-budget-note-field'.($error!==''?' is-invalid':'').'"><label class="wc-field__label" for="'.e($id).'">'.e($label).'</label>'
        .'<textarea class="uk-textarea" id="'.e($id).'" name="notes['.e($area).']" rows="4" data-editorjs="on" data-budget-note="'.e($area).'" placeholder="Notiz eingeben …"'.($error!==''?' aria-invalid="true" aria-describedby="'.e($id).'-err"':'').'>'.e($value).'</textarea>'
        .($error!==''?'<span class="wc-field__error" id="'.e($id).'-err">'.e($error).'</span>':'').'</div>';
};
$row=static function(string $key,string $labelHtml,string $label,string $class='') use ($monthInput,$lines): string {
    $html='<tr class="'.e($class).'" data-budget-line="'.e($key).'"><th scope="row" data-label="Position">'.$labelHtml.'</th>';
    for ($m=1;$m<=12;$m++) $html.='<td class="wc-budget-num" data-label="'.e(C::MONTHS[$m-1]).'">'.$monthInput($key,$m).'</td>';
    $sum=array_sum(array_map('floatval',array_filter($lines[$key]['months'],static fn($v)=>$v!==null)));
    $html.='<td class="wc-budget-num wc-budget-year" data-label="Gesamt" data-budget-line-total>'.e(B::money($sum)).'</td>';
    return $html.'</tr>';
};
$head=static function(string $first): string {
    $html='<thead><tr><th scope="col">'.e($first).'</th>';
    foreach (C::MONTHS as $month) $html.='<th scope="col" class="wc-budget-num">'.e($month).'</th>';
    return $html.'<th scope="col" class="wc-budget-num">Gesamt</th></tr></thead>';
};
$sumRow=static function(string $label,string $attribute,array $series): string {
    $html='<tr class="is-sum" '.$attribute.'><th scope="row" data-label="Position">'.e($label).'</th>';
    for ($m=1;$m<=12;$m++) $html.='<td class="wc-budget-num" data-label="'.e(C::MONTHS[$m-1]).'" data-month="'.$m.'">'.e(B::money((float)$series[$m])).'</td>';
    return $html.'<td class="wc-budget-num wc-budget-year" data-label="Gesamt" data-month="year">'.e(B::money((float)$series['year'])).'</td></tr>';
};

if ($message!=='') echo Ui::alert($message,$conflict||$errors?'danger':'warning');
if ($closed) {
    echo Ui::alert('Die Dateneingabe ist final abgeschlossen'.($plan['closed_at']?' ('.date('d.m.Y H:i',strtotime((string)$plan['closed_at'])).')':'').'. Änderungen sind nicht mehr möglich.','success','Final abgeschlossen');
} elseif (!$editable) {
    echo Ui::alert($department['is_active']?'Sie können dieses Budget ansehen, aber nicht bearbeiten.':'Diese Budget-Abteilung ist inaktiv.','info');
} else {
    echo Ui::alert('Umsatzerlöse und Aufwendungen als positive Zahl eingeben; die Aufwendungen werden von den Umsatzerlösen abgezogen. Final abschließen ist möglich, sobald alle Aufwendungen für alle zwölf Monate erfasst sind (0 ist erlaubt).','info');
}
// Excel-Import (Nutzerauftrag 23.11.2026): Vorschau der importierten Werte, gespeichert wird erst mit „Speichern“.
$import=$import??null;
$importKeys=[];
if ($import!==null) {
    echo '<div class="wc-stack wc-stack--vertical wc-budget-import-preview">';
    echo Ui::alert('Die Werte aus „'.$import['filename'].'“ sind unten eingetragen, aber noch nicht gespeichert. Mit „Speichern“ wird die bisherige Erfassung durch diese Werte ersetzt; die Notizen bleiben unverändert. Mit „Import verwerfen“ gilt weiterhin der gespeicherte Stand.','warning','Vorschau Excel-Import – noch nicht gespeichert');
    foreach ($import['hints'] as $hint) echo Ui::alert((string)$hint,'info','Hinweis zur Datei');
    if (is_array($import['differences'])) {
        foreach ($import['differences'] as $d) $importKeys[]=$d['key'];
        echo '<section class="wc-section wc-budget-section" id="budget-import-diff" data-budget-import-diff><div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="file-edit"></span><div class="wc-section__heading"><h2 class="wc-section__title">Abweichungen zur gespeicherten Erfassung</h2><p class="wc-section__subtitle">'
            .e($import['differences']?count($import['differences']).' '.(count($import['differences'])===1?'Zeile weicht':'Zeilen weichen').' ab. Die betroffenen Bereiche sind unten aufgeklappt.':'Die Datei enthält dieselben Werte wie die gespeicherte Erfassung.').'</p></div></div>';
        if ($import['differences']) {
            echo '<div class="wc-section__body"><div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-budget-diff"><thead><tr><th scope="col">Bereich</th><th scope="col">Position</th><th scope="col">Geänderte Monate</th><th scope="col" class="wc-budget-num">Bisher Gesamt</th><th scope="col" class="wc-budget-num">Neu Gesamt</th></tr></thead><tbody>';
            foreach ($import['differences'] as $d) {
                $position=e($d['position']);
                if ($d['old_label']!=='' || $d['new_label']!=='') {
                    $position.=$d['label_changed']
                        ?'<div class="w-small"><span class="w-muted">Bisher '.e($d['old_label']!==''?$d['old_label']:'–').'</span><br>Neu <strong class="wc-text--changed">'.e($d['new_label']!==''?$d['new_label']:'–').'</strong></div>'
                        :'<div class="w-small">'.e($d['new_label']).'</div>';
                }
                $monthNames=count($d['months'])===12?'alle 12 Monate':($d['months']?implode(', ',array_map(static fn(int $m): string=>C::MONTHS[$m-1],$d['months'])):'–');
                $yearChanged=abs($d['old_year']-$d['new_year'])>=0.005;
                echo '<tr><td data-label="Bereich">'.e($d['area']).'</td><td data-label="Position">'.$position.'</td><td data-label="Geänderte Monate">'.e($monthNames).'</td>'
                    .'<td class="wc-budget-num" data-label="Bisher Gesamt">'.e(B::money($d['old_year'])).'</td>'
                    .'<td class="wc-budget-num" data-label="Neu Gesamt">'.($yearChanged?'<strong class="wc-text--changed">'.e(B::money($d['new_year'])).'</strong>':e(B::money($d['new_year']))).'</td></tr>';
            }
            echo '</tbody></table></div></div>';
        }
        echo '</section>';
    }
    echo '</div>';
}
?>
<form method="post" action="/system/controlling/budget/department" class="wc-budget-form" data-budget-form<?= $editable?' data-budget-editable':'' ?> novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="department_id" value="<?= (int)$department['id'] ?>"><input type="hidden" name="year" value="<?= (int)$year ?>"><input type="hidden" name="revision" value="<?= (int)$revision ?>">
    <?php if ($import!==null): ?><input type="hidden" name="import_file" value="<?= e($import['filename']) ?>"><?php endif; ?>
    <?php // Fünf zuklappbare Bereiche (Nutzerentscheidung 18.11.2026): globale wc-accordion, beim Seitenaufruf zugeklappt.
    // Nach einer Rückmeldung mit Feldfehlern öffnen sich die Bereiche, die einen Fehler enthalten.
    $hasError=static function(array $prefixes) use ($errors,$importKeys): bool {
        foreach (array_keys($errors) as $key) foreach ($prefixes as $prefix) if (str_starts_with((string)$key,$prefix)) return true;
        // Excel-Vorschau: Bereiche mit Abweichungen aufklappen.
        foreach ($importKeys as $key) foreach ($prefixes as $prefix) if (str_starts_with($key,$prefix)) return true;
        return false;
    };
    $accordion=static function(string $id,string $icon,string $title,string $subtitle,string $body,string $attributes='',bool $open=false): string {
        return '<details class="wc-accordion wc-budget-accordion" id="'.e($id).'"'.($open?' open':'').$attributes.'><summary class="wc-accordion__summary"><span class="wc-accordion__icon" aria-hidden="true" uk-icon="'.e($icon).'"></span>'
            .'<span class="wc-accordion__heading"><span class="wc-accordion__title" id="'.e($id).'-title">'.e($title).'</span><span class="wc-accordion__subtitle">'.e($subtitle).'</span></span>'
            .'<span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span></summary><div class="wc-accordion__body wc-budget-area">'.$body.'</div></details>';
    }; ?>
    <div class="wc-accordion-list wc-budget-accordions">
    <?php foreach (C::REVENUES as $code=>$position):
        $body='<div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto wc-budget-grid" aria-labelledby="budget-'.e($code).'-title">'.$head('Kunde').'<tbody>';
        for ($slot=1;$slot<=C::CUSTOMER_SLOTS;$slot++) {
            $key=$code.':'.$slot;[$labelId,$labelError]=$field($key,'label');
            $labelHtml=$editable
                ?'<input class="wc-input wc-budget-label-input" id="'.e($labelId).'" name="lines['.e($key).'][label]" value="'.e($lines[$key]['label']).'" maxlength="190" placeholder="Kunde '.$slot.'" aria-label="'.e('Kunde '.$slot.' '.$position['label']).'"'.($labelError!==''?' aria-invalid="true" aria-describedby="'.e($labelId).'-err"':'').'>'.($labelError!==''?'<span class="wc-field__error" id="'.e($labelId).'-err">'.e($labelError).'</span>':'')
                :'<span class="wc-budget-customer">'.e($lines[$key]['label']!==''?$lines[$key]['label']:'Kunde '.$slot).'</span>';
            if (!$editable && $lines[$key]['label']==='' && array_filter($lines[$key]['months'],static fn($v)=>$v!==null)===[]) continue;
            $body.=$row($key,$labelHtml,'Kunde '.$slot.' '.$position['label'],'is-customer');
        }
        $body.=$row($code.':0',e($position['rest']),$position['rest'],'is-rest');
        $body.=$sumRow($position['label'],'data-budget-region="'.e($code).'"',$totals['regions'][$code]).'</tbody></table></div>'.$noteField($code);
        echo $accordion('budget-'.$code,'database',$position['label'],'Top-Kunden, die übrigen Kunden zusammengefasst in „restliche Kunden“.',$body,'',$hasError([$code.':','note:'.$code]));
    endforeach;
    $body='<div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto wc-budget-grid" aria-labelledby="budget-costs-title">'.$head('Position').'<tbody>';
    foreach (C::COSTS as $code=>$position) $body.=$row($code.':0',B::shortLabel($position['short'],$position['label']),$position['label'],'is-cost');
    $body.=$sumRow('Summe Kosten','data-budget-costs',$totals['cost_total']).'</tbody></table></div>'.$noteField('costs');
    $costPrefixes=array_map(static fn(string $code): string=>$code.':',array_keys(C::COSTS));$costPrefixes[]='note:costs';
    echo $accordion('budget-costs','credit-card','Aufwendungen','Als positive Zahl eingeben; sie werden von den Umsatzerlösen abgezogen.',$body,'',$hasError($costPrefixes));
    echo $accordion('budget-result','bolt','Ergebnis','DB 1 = Umsatzerlöse − Aufwendungen, Marge = DB 1 / Umsatzerlöse.',B::resultTable('Budget '.$year.' · '.$title,$totals,'budget-result-table'),' data-budget-result'); ?>
    </div>
    <div class="wc-budget-actions">
        <div class="wc-actions">
            <?php if ($editable): ?>
                <?= Ui::button('Speichern','', 'primary','check',['type'=>'submit','name'=>'action','value'=>'save']) ?>
                <?= Ui::button('Final abschließen','', 'main-action','lock',['type'=>'submit','name'=>'action','value'=>'close','data-budget-close'=>'','title'=>'Speichert die Eingaben und schließt die Dateneingabe endgültig ab']) ?>
                <?php if ($import!==null): ?><?= Ui::button('Import verwerfen',BudgetNotificationService::url((int)$department['id'],(int)$year),'secondary','close',['data-budget-import-discard'=>'']) ?><?php endif; ?>
            <?php endif; ?>
            <?= Ui::button('Export Importdatei','/system/controlling/budget/export?year='.$year.'&department='.(int)$department['id'],'secondary','download') ?>
        </div>
    </div>
</form>
<?php if ($editable): $importError=$errors['import_file']??''; ?>
<section class="wc-section wc-budget-section" id="budget-import">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="upload"></span><div class="wc-section__heading"><h2 class="wc-section__title">Excel-Import</h2><p class="wc-section__subtitle">Budgetvorlage (.xlsx) mit den Blättern „03_Umsatzerlöse“ und „02_DetailBudget“. Sie sehen zuerst eine Vorschau; gespeichert wird erst mit „Speichern“.</p></div></div>
    <form method="post" action="/system/controlling/budget/import" enctype="multipart/form-data" class="wc-section__body" data-budget-validate data-budget-import novalidate>
        <?= csrf_field() ?><input type="hidden" name="department_id" value="<?= (int)$department['id'] ?>"><input type="hidden" name="year" value="<?= (int)$year ?>">
        <div class="wc-form-grid">
            <div class="wc-field"><span class="wc-field__label" id="budgetImportFile-label">Excel-Datei *</span><?= Ui::filePicker('budget_file','budgetImportFile',false,'.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',['required'=>true,'aria-label'=>'Excel-Datei']+($importError!==''?['aria-invalid'=>'true','aria-describedby'=>'budgetImportFile-err']:[])) ?><div class="wc-budget-field-notes" data-budget-field-notes><?= $importError!==''?'<span class="wc-field__error" id="budgetImportFile-err">'.e($importError).'</span>':'' ?><span class="wc-field__help">Aufwendungen stehen in der Vorlage mit Minuszeichen und werden positiv übernommen.</span></div></div>
        </div>
        <div class="wc-actions"><?= Ui::button('Vorschau anzeigen','', 'secondary','upload',['type'=>'submit']) ?></div>
    </form>
</section>
<?php endif; ?>
<?php if ($closed && $access->canManage()): ?>
<section class="wc-section wc-budget-section" id="budget-reopen">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="unlock"></span><div class="wc-section__heading"><h2 class="wc-section__title">Wieder öffnen</h2><p class="wc-section__subtitle">Nur für Verwalter der Budgetplanung. Die zugeordneten Bearbeiter werden per Mail verständigt.</p></div></div>
    <form method="post" action="/system/controlling/budget/reopen" class="wc-section__body" data-budget-reopen>
        <?= csrf_field() ?><input type="hidden" name="department_id" value="<?= (int)$department['id'] ?>"><input type="hidden" name="year" value="<?= (int)$year ?>"><input type="hidden" name="revision" value="<?= (int)$plan['revision'] ?>">
        <div class="wc-form-grid">
            <div class="wc-field wc-form-grid__wide"><label class="wc-field__label" for="budgetReopenReason">Begründung (optional)</label><input class="wc-input" id="budgetReopenReason" name="reason" maxlength="255"><span class="wc-field__help"></span></div>
        </div>
        <div class="wc-actions"><?= Ui::button('Budget wieder öffnen','', 'secondary','unlock',['type'=>'submit']) ?></div>
    </form>
</section>
<?php endif; ?>
<?php if ($events): ?>
<section class="wc-section wc-budget-section">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="history"></span><div class="wc-section__heading"><h2 class="wc-section__title">Protokoll</h2></div></div>
    <div class="wc-section__body"><ul class="wc-budget-events">
        <?php foreach ($events as $event): ?>
            <li><strong><?= e($event['action']==='closed'?'Final abgeschlossen':'Wieder geöffnet') ?></strong> · <?= e(date('d.m.Y H:i',strtotime((string)$event['occurred_at']))) ?> · <?= e((string)($event['actor_name']?:'Unbekannt')) ?><?= $event['reason']!==''?' · '.e($event['reason']):'' ?><?= $event['mail_status']==='failed'?' · '.Ui::badge('Mail nicht versendet','danger','warning'):'' ?></li>
        <?php endforeach; ?>
    </ul></div>
</section>
<?php endif; ?>
<?php Layout::pageEnd(); ?>
