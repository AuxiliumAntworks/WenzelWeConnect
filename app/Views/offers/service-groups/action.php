<?php
use App\Services\OfferServiceGroupPolicy as Policy;
$serviceGroupInput = $serviceGroupInput ?? [];
$groupChoiceIds = array_column($groups, 'id');
if ($action === 'assign' && $block) {
    $allowedChoiceKinds = Policy::kinds($catalog[(int)$block['block_id']] ?? $block);
    $groupChoiceIds = array_column(array_filter($groups, static fn(array $g): bool => Policy::isLegacyGroup($g) || !$allowedChoiceKinds || in_array($g['service_group_kind'], $allowedChoiceKinds, true)), 'id');
}
$missingChoice = [\App\Views\OfferServiceGroupForms::class, 'unavailableOption'];
page_back_action($serviceGroupReturnUrl ?? ('/system/offers/show?id='.$offerId.'#offer-blocks'),'Zurück zum Angebot');
page_start('Leistungsgruppen','Angebot '.(trim((string)($offer['offer_number'] ?? '')) ?: 'ohne Angebotsnummer'));
?>
<?php if($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post" action="/system/offers/service-groups" class="wc-section">
    <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= $offerId ?>"><input type="hidden" name="revision" value="<?= e($revision) ?>">
    <?php if(isset($serviceGroupContext)): ?>
    <input type="hidden" name="tenant_context" value="<?= e($serviceGroupContext['context']) ?>"><input type="hidden" name="tenant_signature" value="<?= e($serviceGroupContext['signature']) ?>">
    <?php endif ?>
    <?php if(!empty($serviceGroupDraft)): ?><input type="hidden" name="group_draft" value="<?= e($serviceGroupDraft) ?>"><?php endif ?>
    <input type="hidden" name="action" value="<?= e($action) ?>">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e(match($action){'delete'=>'Leistungsgruppe löschen','assign'=>'Gruppe zuordnen','move_group'=>'Leistungsgruppe verschieben',default=>'Leistungsgruppe hinzufügen'}) ?></h2></div></div>
    <div class="wc-section__body">
    <?php if($action==='delete'): ?>
        <input type="hidden" name="group_id" value="<?= $id ?>">
        <p>Diese Gruppe und die folgenden Bausteine werden aus diesem Angebot entfernt. Zugehörige Bedingungen am Angebotsende sind eingeschlossen. Die Entfernung kann in der Angebotsübersicht rückgängig gemacht werden.</p>
        <ul><?php foreach($affected as $r): ?><li><?= e($r['title']?:$r['block_code']) ?><?= !empty($r['service_group_terms'])?' · Bedingungen am Angebotsende':'' ?></li><?php endforeach ?></ul>
        <button type="submit" class="uk-button uk-button-danger" <?= !$affected?'disabled':'' ?>>Gruppe und <?= max(0,count($affected)-1) ?> Bausteine löschen</button>
    <?php elseif($action==='assign' && $block): ?>
        <input type="hidden" name="block_id" value="<?= $blockId ?>">
        <p><strong><?= e($block['title']?:$block['block_code']) ?></strong></p>
        <div class="uk-grid-small" uk-grid>
          <div class="uk-width-1-2@m"><label for="group-target">Leistungsgruppe</label><select class="uk-select" id="group-target" name="group_id" required>
            <option value="">Bitte wählen</option><?= $missingChoice($serviceGroupInput['group_id']??null, ['',...$groupChoiceIds]) ?><?php foreach($groups as $g): $allowed=Policy::kinds($catalog[(int)$block['block_id']]??$block); if(!Policy::isLegacyGroup($g)&&$allowed&&!in_array($g['service_group_kind'],$allowed,true))continue; ?><option value="<?= (int)$g['id'] ?>" <?= (int)($serviceGroupInput['group_id']??$block['service_group_id']??0)===(int)$g['id']?'selected':'' ?>><?= e($g['title']) ?></option><?php endforeach ?>
          </select></div>
          <div class="uk-width-1-2@m"><label for="block-before">Einfügen vor</label><select class="uk-select" id="block-before" name="before_id"><option value="0">Am Ende der Gruppe</option>
            <?php $movingTerms=(int)($block['service_group_id']??0)>0?!empty($block['service_group_terms']):Policy::terms($catalog[(int)$block['block_id']]??$block);
            $choiceGroup = (string)($serviceGroupInput['group_id'] ?? $block['service_group_id'] ?? '');
            $beforeChoiceIds = array_column(array_filter($rows, static fn(array $r): bool => (int)$r['is_enabled'] === 1 && (int)$r['id'] !== $blockId && (string)($r['service_group_id'] ?? '') === $choiceGroup && !empty($r['service_group_terms']) === $movingTerms), 'id');
            echo $missingChoice($serviceGroupInput['before_id']??null, ['0',...$beforeChoiceIds], $choiceGroup);
            foreach(\App\Services\OfferServiceGroupLayout::ordered($rows) as $r): if((int)$r['is_enabled']!==1||(int)$r['id']===$blockId||(int)($r['service_group_id']??0)===0||!empty($r['service_group_terms'])!==$movingTerms)continue; ?>
              <option value="<?= (int)$r['id'] ?>" data-before-group="<?= (int)$r['service_group_id'] ?>"<?= isset($serviceGroupInput['before_id']) && $serviceGroupInput['before_id']===(string)$r['id'] && (string)$r['service_group_id']===$choiceGroup?' selected':'' ?>><?= e($r['title']) ?></option>
            <?php endforeach ?></select></div>
        </div>
        <button class="uk-button w-primary uk-margin-top" type="submit">Zuordnung speichern</button>
    <?php elseif($action==='move_group'): ?>
        <input type="hidden" name="group_id" value="<?= $id ?>">
        <label for="group-before">Einfügen vor</label><select class="uk-select" id="group-before" name="before_id"><option value="0">Am Ende der Leistungsgruppen</option><?= $missingChoice($serviceGroupInput['before_id']??null, ['0',...array_filter($groupChoiceIds,static fn($choiceId): bool => (int)$choiceId !== $id)]) ?><?php foreach($groups as $g): if((int)$g['id']===$id)continue; ?><option value="<?= (int)$g['id'] ?>"<?= isset($serviceGroupInput['before_id']) && $serviceGroupInput['before_id']===(string)$g['id']?' selected':'' ?>><?= e($g['title']) ?></option><?php endforeach ?></select>
        <button class="uk-button w-primary uk-margin-top" type="submit">Gruppe verschieben</button>
    <?php else: ?>
        <div class="uk-grid-small" uk-grid>
          <div class="uk-width-1-2@m"><label for="service-kind">Leistung</label><select class="uk-select" id="service-kind" name="kind"><?= $missingChoice($serviceGroupInput['kind']??null, array_keys(Policy::KINDS)) ?><?php foreach(Policy::KINDS as $k=>$label): ?><option value="<?= e($k) ?>"<?= ($serviceGroupInput['kind']??null)===$k?' selected':'' ?>><?= e($label) ?></option><?php endforeach ?></select></div>
          <div class="uk-width-1-2@m"><label for="service-title">Bezeichnung im Angebot</label><input class="uk-input" id="service-title" name="title" maxlength="190" placeholder="Leer: Bezeichnung der Leistung"<?= isset($serviceGroupInput['title'])?' value="'.e($serviceGroupInput['title']).'"':'' ?>></div>
          <?php if($legacyGroups || (isset($serviceGroupInput['existing_group_id']) && $serviceGroupInput['existing_group_id']!=='0')): ?><div class="uk-width-1-2@m"><label for="existing-group">Vorhandene Logistikgruppe übernehmen</label><select class="uk-select" id="existing-group" name="existing_group_id"><option value="0">Neue Gruppe anlegen</option><?= $missingChoice($serviceGroupInput['existing_group_id']??null, ['0',...array_column($legacyGroups,'id')]) ?><?php foreach($legacyGroups as $g): ?><option value="<?= (int)$g['id'] ?>"<?= isset($serviceGroupInput['existing_group_id']) && $serviceGroupInput['existing_group_id']===(string)$g['id']?' selected':'' ?>><?= e(($g['display_number']??'').' '.$g['title']) ?></option><?php endforeach ?></select><p class="w-small w-muted">Bereits fest zugeordnete Unterpunkte werden beibehalten. Weitere Bausteine können anschließend zugeordnet werden.</p></div><?php endif ?>
        </div>
        <button class="uk-button w-primary uk-margin-top" type="submit">Leistungsgruppe speichern</button>
    <?php endif ?>
    </div>
</form>
<script src="/assets/admin/offer-service-groups.js?v=<?= hash_file('sha256',dirname(__DIR__,4).'/public/assets/admin/offer-service-groups.js') ?>" defer></script>
<?php page_end(); ?>
