<?php
declare(strict_types=1);
            page_start('Kooperationsvereinbarung bereits vorhanden', 'Aus einem Angebot kann nur eine Kooperationsvereinbarung entstehen.');
            echo '<div class="uk-alert-primary" uk-alert><strong>Für dieses Angebot wurde bereits eine Kooperationsvereinbarung erstellt.</strong><br>Bitte die vorhandene Vereinbarung '.e((string)$existingAgreement['agreement_number']).' verwenden.</div>';
            echo '<p class="w-actions"><a class="uk-button w-primary" href="/system/offers/cooperation-pdf?number='.rawurlencode((string)$existingAgreement['agreement_number']).'&v='.time().'" target="_blank" rel="noopener noreferrer"><span uk-icon="file-pdf"></span> PDF öffnen</a><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$offerId.'"><span uk-icon="arrow-left"></span> Zurück zum Angebot</a></p>';
            page_end();
