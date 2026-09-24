<?php $view = new \App\Views\ViewRenderer(); ?>
<link rel="stylesheet" href="/assets/admin/offer-tours.css?v=3">
<div class="uk-width-1-1"><section class="uk-card uk-card-default uk-card-body w-card w-spot-transport-card" id="offerTours">
    <div class="w-actionbar uk-margin-remove"><div><div class="w-small w-muted">Frachtkosten · Transportart</div><h3 class="w-section-title uk-margin-remove">Tour</h3></div><button class="uk-button uk-button-default" type="button" data-add-tour><span uk-icon="plus"></span> Tour hinzufügen</button></div>
    <input type="hidden" name="spot_tours_marker" value="1">
    <div data-tours class="uk-margin-small-top">
        <?php foreach (\App\Services\OfferFreightTourService::normalize($blockData['spot_tours'] ?? []) as $tourIndex => $tour): ?>
        <?= $view->render('offers/spot/tour', compact('tourIndex','tour','countryOptions')) ?>
        <?php endforeach; ?>
    </div>
    <div class="w-empty" data-tours-empty>Noch keine Tour vorhanden. Über „Tour hinzufügen“ wird die erste Tour angelegt.</div>
    <template data-tour-template><?= $view->render('offers/spot/tour', ['tourIndex'=>'__TOUR__','tour'=>[],'countryOptions'=>$countryOptions]) ?></template>
    <template data-stop-template><?= $view->render('offers/spot/tour-stop', ['base'=>'spot_tours[__TOUR__][__SIDE__][__STOP__]','countryOptions'=>$countryOptions]) ?></template>
</section></div>
<script src="/assets/admin/offer-tours.js?v=3" defer></script>
