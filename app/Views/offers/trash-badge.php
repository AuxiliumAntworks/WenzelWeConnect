<?php

echo '<span class="uk-label w-badge-inactive"><span uk-icon="trash"></span> Papierkorb</span>';
echo '<div class="w-small w-muted">Ausgeblendet: '.e($hiddenAt);
if ($hiddenBy !== '') { echo ' · '.e($hiddenBy); }
echo '</div>';
if ($reason !== '') { echo '<div class="w-small">'.e($reason).'</div>'; }
