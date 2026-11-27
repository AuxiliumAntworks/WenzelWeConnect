<?php
declare(strict_types=1);
use App\Admin\Layout;
use App\Admin\Ui;
use App\Views\BudgetRenderer as B;

// Rücksprung „Zurück zu den Einstellungen“ kommt zentral aus SettingsNavigation::backButton().
Layout::pageStart('Budgetplanung','Verständigungen, Erinnerungen, Planungsjahre und Budget-Abteilungen pflegen.',$user,'Einstellungen');
foreach ($flash as $type=>$text) Ui::toast((string)$text,(string)$type);
echo B::assetTags();

$form=(string)$state['form'];$errors=$state['errors'];$input=$state['input'];
$value=static fn(string $name,string $current,string $formName)=>$form===$formName && array_key_exists($name,$input)?(string)$input[$name]:$current;
$err=static fn(string $name,string $formName): string=>$form===$formName?(string)($errors[$name]??''):'';
$invalid=static fn(string $id,string $message): string=>$message!==''?' aria-invalid="true" aria-describedby="'.e($id).'-err"':'';
$errorText=static fn(string $id,string $message): string=>$message!==''?'<span class="wc-field__error" id="'.e($id).'-err">'.e($message).'</span>':'<span class="wc-field__help"></span>';
if ($state['message']!=='') echo Ui::alert((string)$state['message'],'danger');
?>
<section class="wc-section wc-budget-section" id="budget-notifications">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="mail"></span><div class="wc-section__heading"><h2 class="wc-section__title">Verständigungen und Erinnerungen</h2><p class="wc-section__subtitle">Abschluss-Mails gehen an die Verständigungsadresse, Erinnerungen an die zugeordneten Bearbeiter (Kopie an die Verständigungsadresse). Versand über das Systempostfach des Mandanten.</p></div></div>
    <form method="post" action="/system/settings/budget" class="wc-section__body" data-budget-validate novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="save_settings"><input type="hidden" name="revision" value="<?= (int)$settings['revision'] ?>">
        <div class="wc-form-grid">
            <?php $m=$err('notify_email','save_settings'); ?>
            <div class="wc-field"><label class="wc-field__label" for="budgetNotifyEmail">Verständigungsadresse</label><input class="wc-input" type="email" id="budgetNotifyEmail" name="notify_email" maxlength="190" value="<?= e($value('notify_email',(string)$settings['notify_email'],'save_settings')) ?>"<?= $invalid('budgetNotifyEmail',$m) ?>><?= $errorText('budgetNotifyEmail',$m) ?></div>
            <?php $m=$err('reminder_days','save_settings'); ?>
            <div class="wc-field"><label class="wc-field__label" for="budgetReminderDays">Erinnerung … Tage vor dem Abgabetermin</label><input class="wc-input" id="budgetReminderDays" name="reminder_days" maxlength="100" placeholder="z. B. 14, 7, 1" value="<?= e($value('reminder_days',implode(', ',$settings['reminder_day_list']),'save_settings')) ?>"<?= $invalid('budgetReminderDays',$m) ?>><?= $m!==''?$errorText('budgetReminderDays',$m):'<span class="wc-field__help">Mehrere Tage durch Komma trennen. Leer = keine Erinnerung vorher.</span>' ?></div>
            <div class="wc-field wc-form-grid__full"><span class="wc-field__label">Nach Fristablauf</span><label class="wc-budget-check"><input class="uk-checkbox" type="checkbox" name="remind_after_deadline" value="1"<?= ($form==='save_settings'?!empty($input['remind_after_deadline']):(int)$settings['remind_after_deadline']===1)?' checked':'' ?>> Täglich erinnern, bis die Abteilung final abgeschlossen hat</label><span class="wc-field__help"></span></div>
        </div>
        <div class="wc-actions"><?= Ui::button('Speichern','', 'primary','check',['type'=>'submit']) ?></div>
    </form>
</section>

<section class="wc-section wc-budget-section" id="budget-years">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="calendar"></span><div class="wc-section__heading"><h2 class="wc-section__title">Planungsjahre</h2><p class="wc-section__subtitle">Budgets können nur für angelegte Planungsjahre erfasst werden. Der Abgabetermin steuert die Erinnerungen.</p></div></div>
    <div class="wc-section__body wc-budget-stack">
        <?php if ($years): ?>
        <div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto">
            <thead><tr><th scope="col">Planjahr</th><th scope="col">Abgabetermin</th><th scope="col"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
            <tbody>
            <?php foreach ($years as $y): $fid='budgetYear'.$y['year']; $rowForm=$form==='save_year' && (int)($input['year']??0)===$y['year']; $m=$rowForm?(string)($errors['deadline']??''):''; ?>
                <tr id="budget-year-<?= (int)$y['year'] ?>">
                    <td data-label="Planjahr"><strong><?= (int)$y['year'] ?></strong></td>
                    <td data-label="Abgabetermin"><form method="post" action="/system/settings/budget" id="<?= e($fid) ?>Form"><?= csrf_field() ?><input type="hidden" name="action" value="save_year"><input type="hidden" name="year" value="<?= (int)$y['year'] ?>"></form>
                        <input class="wc-input wc-budget-date" form="<?= e($fid) ?>Form" type="date" id="<?= e($fid) ?>Deadline" name="deadline" value="<?= e($rowForm?(string)($input['deadline']??''):(string)($y['deadline']??'')) ?>" aria-label="Abgabetermin <?= (int)$y['year'] ?>"<?= $invalid($fid.'Deadline',$m) ?>><?= $m!==''?$errorText($fid.'Deadline',$m):'' ?></td>
                    <td data-label="Aktion"><?= Ui::button('Termin speichern','', 'secondary','check',['type'=>'submit','form'=>$fid.'Form']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php $newForm=$form==='save_year' && !isset($years[(int)($input['year']??0)]); ?>
        <form method="post" action="/system/settings/budget" data-budget-validate novalidate>
            <?= csrf_field() ?><input type="hidden" name="action" value="save_year">
            <div class="wc-form-grid">
                <?php $m=$newForm?(string)($errors['year']??''):''; ?>
                <div class="wc-field"><label class="wc-field__label" for="budgetNewYear">Neues Planjahr</label><input class="wc-input" type="number" id="budgetNewYear" name="year" min="2000" max="2100" required value="<?= e($newForm?(string)($input['year']??''):(string)max((int)date('Y')+1,$years?max(array_keys($years))+1:0)) ?>"<?= $invalid('budgetNewYear',$m) ?>><?= $errorText('budgetNewYear',$m) ?></div>
                <?php $m=$newForm?(string)($errors['deadline']??''):''; ?>
                <div class="wc-field"><label class="wc-field__label" for="budgetNewDeadline">Abgabetermin</label><input class="wc-input" type="date" id="budgetNewDeadline" name="deadline" value="<?= e($newForm?(string)($input['deadline']??''):'') ?>"<?= $invalid('budgetNewDeadline',$m) ?>><?= $errorText('budgetNewDeadline',$m) ?></div>
            </div>
            <div class="wc-actions"><?= Ui::button('Planjahr anlegen','', 'secondary','plus',['type'=>'submit']) ?></div>
        </form>
    </div>
</section>

<section class="wc-section wc-budget-section" id="budget-departments">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="users"></span><div class="wc-section__heading"><h2 class="wc-section__title">Budget-Abteilungen</h2><p class="wc-section__subtitle">Eigene Budgetbereiche, unabhängig von den WeConnect-Abteilungen. Zugeordnete Bearbeiter erfassen und schließen das Budget ihrer Abteilung ab.</p></div></div>
    <div class="wc-section__body wc-budget-stack">
        <div class="wc-actions"><?= Ui::button('Budget-Abteilung anlegen','/system/settings/budget?new=1#budget-department-editor','secondary','plus') ?></div>
        <?php if ($departments): ?>
        <div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto wc-budget-tree">
            <thead><tr><th scope="col">Budget-Abteilung</th><th scope="col">Abteilungs-/Bereichsleitung</th><th scope="col">KST</th><th scope="col">Bearbeiter</th><th scope="col">Status</th><th scope="col"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
            <tbody>
            <?php // Nutzerauftrag 25.11.2026: Sub-Abteilungen wie in der Budgetübersicht eingerückt direkt unter ihrer Summe.
            foreach (($departmentList??$departments) as $d): $isSum=($d['kind']??'entry')==='sum'; $isSub=(int)($d['depth']??0)===1; $parentRow=$isSub?null:($departments[(int)($d['parent_id']??0)]??null); ?>
                <tr id="budget-department-<?= (int)$d['id'] ?>"<?= $isSum?' class="is-sum-department"':($isSub?' class="is-sub-department"':'') ?>>
                    <td data-label="Budget-Abteilung"><strong><?= e($d['number']) ?></strong> <?= e($d['name']) ?><?php if ($isSum): ?> <?= Ui::badge('Summe','info','album') ?><?php elseif ($parentRow!==null): ?><div class="w-small w-muted">Gehört zu <?= e($parentRow['number'].' '.$parentRow['name']) ?></div><?php endif; ?></td>
                    <td data-label="Abteilungs-/Bereichsleitung"><?= e($d['manager_name']!==''?$d['manager_name']:'–') ?></td>
                    <td data-label="KST"><?= e($d['cost_center']!==''?$d['cost_center']:'–') ?></td>
                    <td data-label="Bearbeiter"><?php if (!$d['users']): ?><span class="w-muted">Keine Bearbeiter – Erinnerungen nur an die Verständigungsadresse</span><?php endif; ?><?php foreach ($d['users'] as $u): ?><div><?= e($u['name']) ?><?= $u['status']!=='active'?' <span class="w-small w-muted">(inaktiv)</span>':'' ?></div><?php endforeach; ?></td>
                    <td data-label="Status"><?= (int)$d['is_active']===1?Ui::badge('Aktiv','success','check'):Ui::badge('Inaktiv','neutral','ban') ?></td>
                    <td data-label="Aktion"><?= Ui::button('Bearbeiten','/system/settings/budget?edit='.(int)$d['id'].'#budget-department-editor','secondary','pencil',['aria-label'=>'Bearbeiten: '.$d['number'].' '.$d['name']]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php else: ?>
            <?= Ui::emptyState('Noch keine Budget-Abteilungen','Bitte die erste Budget-Abteilung anlegen, z. B. 801 – Strassenverkehre.','users') ?>
        <?php endif; ?>
    </div>
</section>

<?php if (($help??null)!==null): $helpText=trim(html_entity_decode(strip_tags((string)$help['body_html']),ENT_QUOTES|ENT_HTML5,'UTF-8'))!==''||str_contains((string)$help['body_html'],'<img '); ?>
<section class="wc-section wc-budget-section" id="budget-help">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="question"></span><div class="wc-section__heading"><h2 class="wc-section__title">Hilfedokument</h2><p class="wc-section__subtitle">Hilfe zur Budgetplanung mit Text und Bildern. Erscheint über das Fragezeichen auf allen Budgetseiten und im Hilfe-Center für alle mit Zugriff auf die Budgetplanung.</p></div></div>
    <div class="wc-section__body">
        <p class="uk-margin-remove-top"><?= $helpText?'Zuletzt geändert: '.e(date('d.m.Y H:i',strtotime((string)$help['updated_at']))).((string)$help['updated_by_name']!==''?' · '.e((string)$help['updated_by_name']):''):'<span class="w-muted">'.e(\App\Help\BudgetHelpService::EMPTY_TEXT).'</span>' ?></p>
        <div class="wc-actions"><?= Ui::button('Hilfe ansehen','/system/help/article?slug='.rawurlencode(\App\Help\BudgetHelpService::SLUG),'secondary','question') ?><?= Ui::button('Hilfe bearbeiten','/system/controlling/budget/help/edit?from=settings','primary','pencil') ?></div>
    </div>
</section>
<?php endif; ?>

<?php if ($editRequested):
    $d=$edit ?? ['id'=>0,'number'=>'','name'=>'','manager_name'=>'','cost_center'=>'','kind'=>'entry','parent_id'=>null,'sort_order'=>100,'is_active'=>1,'revision'=>0,'users'=>[]];
    // Summen-Abteilungen (Nutzerauftrag 18.11.2026): Art und Zuordnung nur nach Migration 514.
    $kindValue=$form==='save_department'?(($input['kind']??'entry')==='sum'?'sum':'entry'):(($d['kind']??'entry')==='sum'?'sum':'entry');
    $parentValue=$form==='save_department'?(int)($input['parent_id']??0):(int)($d['parent_id']??0);
    $sumOptions=array_filter($departments,static fn(array $row): bool=>($row['kind']??'entry')==='sum' && (int)$row['id']!==(int)$d['id']);
    $fv=static fn(string $name)=>$value($name,(string)$d[$name],'save_department');
    $selected=$form==='save_department'?array_map('intval',is_array($input['user_ids']??null)?$input['user_ids']:[]):array_map(static fn($u)=>(int)$u['id'],$d['users']);
    $selected=array_values(array_filter($selected)) ?: [0];
    $known=array_column($candidates,null,'id');
?>
<section class="wc-section wc-budget-section" id="budget-department-editor">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="pencil"></span><div class="wc-section__heading"><h2 class="wc-section__title"><?= (int)$d['id']>0?'Budget-Abteilung bearbeiten':'Budget-Abteilung anlegen' ?></h2></div></div>
    <form method="post" action="/system/settings/budget" class="wc-section__body" data-budget-validate data-budget-department-form novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="save_department"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><input type="hidden" name="revision" value="<?= (int)($form==='save_department'?($input['revision']??$d['revision']):$d['revision']) ?>">
        <div class="wc-form-grid">
            <?php foreach ([['number','Bereichsnummer','20',true,'z. B. 801'],['name','Bezeichnung','190',true,'z. B. Strassenverkehre Ungarn/Rumänien/Bulgarien'],['manager_name','Abteilungs-/Bereichsleitung','190',false,''],['cost_center','Kostenstelle','20',$kindValue!=='sum','z. B. 2004']] as [$name,$label,$max,$required,$placeholder]): $id='budgetDept'.ucfirst($name); $m=$err($name,'save_department'); ?>
                <div class="wc-field"><label class="wc-field__label" for="<?= e($id) ?>"><?= e($label) ?></label><input class="wc-input" id="<?= e($id) ?>" name="<?= e($name) ?>" maxlength="<?= e($max) ?>"<?= $required?' required':'' ?> placeholder="<?= e($placeholder) ?>" value="<?= e($fv($name)) ?>"<?= $invalid($id,$m) ?><?= $name==='cost_center'?' data-budget-cost-center':'' ?>><?= $name==='cost_center' && $m===''?'<span class="wc-field__help" data-budget-cost-center-help>'.($kindValue==='sum'?'Bei Summen-Abteilungen optional.':'').'</span>':$errorText($id,$m) ?></div>
            <?php endforeach; ?>
            <?php if ($sumsReady): ?>
            <?php $m=$err('kind','save_department'); ?>
            <div class="wc-field"><label class="wc-field__label" for="budgetDeptKind">Art</label><select class="wc-select" id="budgetDeptKind" name="kind" data-budget-kind<?= $invalid('budgetDeptKind',$m) ?>>
                <option value="entry"<?= $kindValue==='entry'?' selected':'' ?>>Erfassung</option><option value="sum"<?= $kindValue==='sum'?' selected':'' ?>>Summe (summiert Sub-Abteilungen)</option>
            </select><?= $m!==''?$errorText('budgetDeptKind',$m):'<span class="wc-field__help">Eine Summen-Abteilung hat keine eigene Erfassung.</span>' ?></div>
            <?php $m=$err('parent_id','save_department'); ?>
            <div class="wc-field"><label class="wc-field__label" for="budgetDeptParent">Gehört zu Summe</label><select class="wc-select" id="budgetDeptParent" name="parent_id" data-budget-parent<?= $kindValue==='sum'?' disabled':'' ?><?= $invalid('budgetDeptParent',$m) ?>>
                <option value="0">Keine</option>
                <?php foreach ($sumOptions as $option): ?><option value="<?= (int)$option['id'] ?>"<?= (int)$option['id']===$parentValue?' selected':'' ?>><?= e($option['number'].' '.$option['name'].((int)$option['is_active']===1?'':' (inaktiv)')) ?></option><?php endforeach; ?>
            </select><?= $m!==''?$errorText('budgetDeptParent',$m):'<span class="wc-field__help">'.($sumOptions?'Optional. Die Werte zählen dann zusätzlich in diese Summe.':'Noch keine Summen-Abteilung angelegt.').'</span>' ?></div>
            <?php endif; ?>
            <div class="wc-field"><label class="wc-field__label" for="budgetDeptSort">Sortierung</label><input class="wc-input" type="number" id="budgetDeptSort" name="sort_order" value="<?= e($fv('sort_order')) ?>"><span class="wc-field__help"></span></div>
            <div class="wc-field"><span class="wc-field__label">Status</span><label class="wc-budget-check"><input class="uk-checkbox" type="checkbox" name="is_active" value="1"<?= ($form==='save_department'?!empty($input['is_active']):(int)$d['is_active']===1)?' checked':'' ?>> aktiv</label><span class="wc-field__help">Inaktive Abteilungen erscheinen nicht in Übersicht, Gesamtsicht und Erinnerungen.</span></div>
            <?php $m=$err('user_ids','save_department'); ?>
            <div class="wc-field wc-form-grid__full">
                <div class="wc-company-picker__label" data-budget-user-heading>Bearbeiter (optional)</div>
                <div class="wc-budget-users-wrap"><div class="wc-budget-users" data-budget-user-choices>
                    <?php foreach ($selected as $index=>$userId): ?>
                    <div class="wc-budget-user-choice"><label class="uk-hidden-visually" for="budgetUser<?= (int)$index ?>">Bearbeiter</label><select class="uk-select" id="budgetUser<?= (int)$index ?>" name="user_ids[]" data-budget-user-select>
                        <option value="">Kein Bearbeiter</option>
                        <?php if ($userId>0 && !isset($known[$userId])): ?><option value="<?= (int)$userId ?>" selected>Benutzer <?= (int)$userId ?> (nicht mehr zuordenbar)</option><?php endif; ?>
                        <?php foreach ($candidates as $c): ?><option value="<?= (int)$c['id'] ?>" data-email="<?= e((string)$c['email']) ?>"<?= (int)$c['id']===$userId?' selected':'' ?>><?= e((string)$c['name']) ?></option><?php endforeach; ?>
                    </select><?= Ui::button('Entfernen','', 'ghost','close',['data-budget-user-remove'=>'','hidden'=>'hidden','aria-label'=>'Bearbeiter entfernen']) ?></div>
                    <?php endforeach; ?>
                </div>
                <div><?= Ui::button('Weiteren Bearbeiter zuordnen','', 'secondary','plus',['data-budget-user-add'=>'','hidden'=>'hidden']) ?></div></div>
                <?= $m!==''?$errorText('budgetUsers',$m):'<span class="wc-field__help">Aktive Benutzer dieses Mandanten. Bearbeiter erfassen und schließen das Budget ihrer Abteilung ab und erhalten die Erinnerungen.</span>' ?>
            </div>
        </div>
        <div class="wc-actions"><?= Ui::button('Schließen','/system/settings/budget#budget-departments','secondary','close') ?><?= Ui::button('Speichern','', 'primary','check',['type'=>'submit']) ?></div>
    </form>
</section>
<?php endif; ?>
<?php Layout::pageEnd(); ?>
