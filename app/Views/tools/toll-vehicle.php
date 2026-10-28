<?php /** Vehicle fields inside each independent route relation. IDs are assigned on cloning. */ ?>
<section class="wc-section uk-margin-top" data-toll-vehicle>
    <div class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Fahrzeugangaben für die Maut</h3></div></div>
    <div class="wc-section__body">
        <div class="wc-form-grid">
            <?php foreach ([
                'axles'=>['Achsen insgesamt','number','Lkw und Anhänger zusammen; auch Liftachsen mitzählen.'],
                'travel_date'=>['Fahrtdatum','date','Datum für die Auswahl des Tarifzeitraums.'],
                'vehicle_weight_t'=>['Technisch zulässige Gesamtmasse Lkw (t)','text','Angabe aus Feld F.1 der Zulassungsbescheinigung; nicht das aktuelle Ladegewicht.'],
                'combination_weight_t'=>['Technisch zulässige Gesamtmasse Kombination (t)','text','Bei Anhänger oder Auflieger: technisch zulässige Gesamtmasse der gesamten Kombination.'],
                'euro_class'=>['Euro-Norm','select','Emissionsklasse laut Fahrzeugunterlagen.'],
                'co2_class'=>['CO₂-Emissionsklasse','select','Klasse laut Mautregistrierung; Euro-Norm und CO₂-Klasse sind unterschiedliche Angaben.'],
            ] as $name=>[$label,$type,$help]): ?>
            <div class="wc-field">
                <label data-vehicle-label="<?= e($name) ?>"><?= e($label) ?></label>
                <?php if($type==='select'): ?>
                <select class="uk-select" data-vehicle-field="<?= e($name) ?>"><option value="">Nicht angegeben</option>
                    <?php foreach(($name==='euro_class'?['0'=>'Euro 0','1'=>'Euro I','2'=>'Euro II','3'=>'Euro III','4'=>'Euro IV','5'=>'Euro V','EEV'=>'EEV','6'=>'Euro VI']:['1'=>'CO₂-Klasse 1','2'=>'CO₂-Klasse 2','3'=>'CO₂-Klasse 3','4'=>'CO₂-Klasse 4','5'=>'CO₂-Klasse 5']) as $value=>$text): ?>
                    <option value="<?= e((string)$value) ?>"><?= e($text) ?></option><?php endforeach ?>
                </select>
                <?php else: ?>
                <input class="uk-input" type="<?= e($type) ?>" data-vehicle-field="<?= e($name) ?>"<?= $type==='number'?' min="2" max="99" step="1"':($type==='text'?' inputmode="decimal" maxlength="7"':'') ?>>
                <?php endif ?>
                <div class="wc-field__help"><p class="wc-field__error uk-margin-remove" data-vehicle-error="<?= e($name) ?>" hidden></p><span data-vehicle-help="<?= e($name) ?>"><?= e($help) ?></span></div>
            </div>
            <?php endforeach ?>
        </div>
        <p class="w-small w-muted uk-margin-small-top uk-margin-remove-bottom">Optional für die Entfernungsberechnung. Die Angaben werden mit der Kundenroute gespeichert. Eine automatische Mautberechnung ist noch nicht verfügbar.</p>
    </div>
</section>
