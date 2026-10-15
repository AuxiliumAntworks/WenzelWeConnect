<?php declare(strict_types=1);
if (empty($dailyOrderMail) || !($orderMailPdfEnabled??true)) return;
$dailyVisible=!empty($dailyOrderMail['visible']);
$dailySource=$dailyOrderMail['source']??null;
?>
<div class="w-offer-derived-list" data-daily-order-mail-control<?= $dailyVisible?'':' hidden' ?>>
    <input type="hidden" name="offer_daily_order_mail_present" value="1"<?= $dailyVisible?'':' disabled' ?>>
    <input type="hidden" name="offer_daily_order_mail_contact" value="<?= (int)($dailySource['id']??0) ?>"<?= $dailyVisible?'':' disabled' ?>>
    <input type="hidden" name="offer_daily_order_mail_email" value="<?= e($dailySource['email']??'') ?>"<?= $dailyVisible?'':' disabled' ?>>
    <label class="w-offer-derived-item wc-check">
        <input class="uk-checkbox" type="checkbox" name="offer_daily_order_mail" value="1" data-daily-order-mail data-explicit="<?= !empty($dailyOrderMail['explicit'])?'1':'0' ?>"<?= !empty($dailyOrderMail['checked'])?' checked':'' ?><?= $dailyVisible?'':' disabled' ?>>
        <span class="uk-width-expand uk-text-break uk-text-normal">Auftragsmail Tagespreis</span>
    </label>
    <div class="w-small uk-text-break" data-daily-order-mail-source<?= !empty($dailyOrderMail['checked'])?'':' hidden' ?>><?= e($dailySource ? 'Vertrieb · '.$dailySource['email'] : 'Für Vertrieb ist keine gültige Auftragsmail hinterlegt.') ?></div>
</div>
