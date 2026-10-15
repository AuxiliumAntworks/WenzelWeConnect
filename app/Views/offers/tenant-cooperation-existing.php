<?php
declare(strict_types=1);
            page_back_action($backUrl, 'Zurück zum Angebot');
            page_start('Kooperationsvereinbarung bereits vorhanden', 'Aus einem Angebot kann nur eine Kooperationsvereinbarung entstehen.');
            echo '<div class="uk-alert-primary" uk-alert><strong>Für dieses Angebot wurde bereits eine Kooperationsvereinbarung erstellt.</strong><br>Bitte die vorhandene Vereinbarung '.e((string)$existingAgreement['agreement_number']).' verwenden.</div>';
            echo '<p class="w-actions"><a class="uk-button w-primary" href="/system/offers/cooperation-pdf?number='.rawurlencode((string)$existingAgreement['agreement_number']).'&v='.time().'" target="_blank" rel="noopener noreferrer"><span uk-icon="file-pdf"></span> PDF öffnen</a></p>';
            page_end();
