<?php declare(strict_types=1);
use App\Services\EuropeanHolidaySourceSettings;
use App\Services\EuropeanHolidayVerificationService;
$sourceErrors = $sourceErrors ?? [];
?>
<input type="hidden" name="holiday_sources_present" value="1">
<details class="wc-accordion uk-margin" data-holiday-sources<?= $sourceErrors ? ' open' : '' ?>>
    <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="link" aria-hidden="true"></span><span class="wc-accordion__title">Amtliche Quellen je Land</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
    <div class="wc-accordion__body">
        <p><strong>Fester Gegenprüfungsanbieter:</strong> <a href="https://date.nager.at/" target="_blank" rel="noopener noreferrer">Nager.Date</a></p>
        <p class="w-small w-muted">Ein Import benötigt einen abgerufenen amtlichen Beleg und einen übereinstimmenden nationalen Feiertag bei Nager.Date. Pro Land sind bis zu acht HTTPS-Quellen innerhalb der freigegebenen amtlichen Domains möglich. Ein Quellenpfad umfasst auch seine Unterseiten. Ohne Quelle wird für das Land nichts importiert.</p>
        <?php foreach (\App\Services\EuropeanHolidayService::countryNames() as $country=>$countryName):
            $urls = EuropeanHolidaySourceSettings::country($profile, $country);
            $hosts = EuropeanHolidayVerificationService::domains($country);
        ?>
        <details class="wc-accordion uk-margin" data-holiday-country="<?= e($country) ?>"<?= !empty($sourceErrors[$country]) ? ' open' : '' ?>>
            <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="world" aria-hidden="true"></span><span class="wc-accordion__title"><?= e($countryName) ?> (<?= e($country) ?>)</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
            <div class="wc-accordion__body">
                <p class="wc-field__help" id="holiday-hosts-<?= e($country) ?>">Freigegebene Domains: <?= e(implode(', ', $hosts)) ?></p>
                <div class="wc-form-grid">
                <?php for ($index=0; $index<EuropeanHolidaySourceSettings::LIMIT; $index++):
                    $fieldId = 'holiday-source-'.$country.'-'.$index;
                    $fieldError = $sourceErrors[$country][$index] ?? '';
                ?>
                    <div class="wc-field">
                        <label class="wc-field__label" for="<?= e($fieldId) ?>">Quelle <?= $index+1 ?></label>
                        <input class="wc-input" type="url" id="<?= e($fieldId) ?>" name="recognitions[european_holidays][official_sources][<?= e($country) ?>][]" value="<?= e($urls[$index] ?? '') ?>" maxlength="2000" data-holiday-source data-official-hosts="<?= e(json_encode($hosts)) ?>" aria-describedby="holiday-hosts-<?= e($country) ?> <?= e($fieldId) ?>-error"<?= $fieldError !== '' ? ' aria-invalid="true"' : '' ?>>
                        <span class="wc-field__error" id="<?= e($fieldId) ?>-error"<?= $fieldError === '' ? ' hidden' : '' ?>><?= e($fieldError) ?></span>
                    </div>
                <?php endfor; ?>
                </div>
            </div>
        </details>
        <?php endforeach; ?>
    </div>
</details>
