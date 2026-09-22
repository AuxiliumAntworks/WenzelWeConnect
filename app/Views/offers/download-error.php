<?php
declare(strict_types=1);
            page_start('PDF-Download fehlgeschlagen', 'Das Angebot konnte nicht als PDF heruntergeladen werden.');
            echo '<div class="uk-alert-danger" uk-alert><strong>PDF-Download fehlgeschlagen.</strong><br>'.e($message).'</div>';
            echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$id.'">Zurück zum Angebot</a></p>';
            page_end();
