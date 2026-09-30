<?php declare(strict_types=1);
$aiAssistantNote=trim((string)($o['ai_assistant_note']??''));
if($aiAssistantNote==='')return;
?>
<details class="wc-accordion uk-margin-bottom" id="offer-ai-analysis">
<summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="file-text"></span><span class="wc-accordion__title">KI-Auswertung der Kundenanfrage</span><span class="wc-accordion__chevron" uk-icon="chevron-down"></span></summary>
<div class="wc-accordion__body"><div style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e($aiAssistantNote) ?></div></div>
</details>
