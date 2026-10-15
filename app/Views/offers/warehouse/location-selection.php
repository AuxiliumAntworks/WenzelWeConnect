<?php
$external=$group==='external';
$title=$external?'Externe Lagerorte':'Interne Lagerorte';
$field=$external?'warehouse_external_locations':'warehouse_locations';
$choices=[];$selected=[];
foreach($selectedRows as $row)$selected[mb_strtolower($row['name'],'UTF-8')]=$row;
foreach($candidates as $row)$choices[mb_strtolower($row['name'],'UTF-8')]=$row;
foreach($selected as $key=>$row)$choices[$key]=$row+($choices[$key]??[]);
?>
<div class="wc-field" data-warehouse-location-picker="<?= e($group) ?>">
  <label for="warehouse-search-<?= e($group) ?>"><?= e($title) ?></label>
  <input class="uk-input" id="warehouse-search-<?= e($group) ?>" type="search" data-location-search placeholder="Lagerorte durchsuchen" autocomplete="off">
  <div>
    <p class="w-small w-muted uk-text-break">Mehrere Lagerorte auswählbar.</p>
    <?php if(!$choices): ?><p class="w-muted">Keine Lagerorte hinterlegt.</p><?php endif; ?>
    <ul class="uk-list uk-list-divider" data-location-choices>
      <?php foreach($choices as $key=>$row): $chosen=isset($selected[$key]);$choiceId='warehouse-'.$group.'-'.substr(hash('sha256',$key),0,12); ?>
      <li data-location-choice>
        <label class="wc-check" for="<?= e($choiceId) ?>"><input id="<?= e($choiceId) ?>" type="checkbox" class="uk-checkbox" name="<?= e($field) ?>[]" value="<?= e($row['name']) ?>" data-location-check <?= $chosen?'checked':'' ?>> <strong class="uk-text-break"><?= e($row['name']) ?></strong></label>
        <div class="w-small w-muted uk-text-break"><?= e($external?($row['address']??''):($row['order_email']??'')) ?></div>
        <?php if(!$external): ?>
        <div class="w-small w-muted uk-text-break">Anzeigename Auftragsmail: <?= e(($row['order_email_name']??'')!==''?$row['order_email_name']:(!empty($row['order_email'])?'Auftragsbuchung '.$row['name']:'–')) ?></div>
        <div data-location-mail-options <?= $chosen?'':'hidden' ?>>
          <?php foreach(['show_order_email'=>['warehouse_email_pdf','Auftragsmail im Lagerbaustein anzeigen'],'show_booking_email'=>['warehouse_email_contact','Auftragsmail im Kontaktbereich anzeigen']] as $flag=>[$name,$label]): ?>
          <div><label class="wc-check"><input type="checkbox" class="uk-checkbox" name="<?= e($name) ?>[]" value="<?= e($row['name']) ?>" <?= ($row[$flag]??true)?'checked':'' ?> <?= $chosen?'':'disabled' ?>> <?= e($label) ?></label></div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <p class="w-muted" data-location-no-results hidden>Keine passenden Lagerorte.</p>
  </div>
</div>
