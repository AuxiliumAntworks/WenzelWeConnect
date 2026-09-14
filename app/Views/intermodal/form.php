<?php declare(strict_types=1);
$relations=\App\Services\IntermodalQuickEntryService::relations($intermodalData);
?>
<div class="uk-width-1-1" data-intermodal-form>
    <input type="hidden" name="intermodal_form_present" value="1">
    <input type="hidden" name="intermodal_ftl_quick_present" value="1">
    <input type="hidden" id="intermodalFtlType" value="ftl">
    <input type="hidden" id="spotOfferCustomerId" value="<?= (int)$customerId ?>">
    <?= \App\Services\SpotPriceRequestRenderer::ftlFormHtml($relations,true,$terminalOptions) ?>
    <?= \App\Services\SpotPriceRequestRenderer::formScript('intermodalFtlType') ?>
</div>
