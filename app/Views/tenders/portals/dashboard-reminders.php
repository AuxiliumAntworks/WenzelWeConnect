<?php $portalReminderQuery = !empty($portalReminderTenant) ? '&amp;tenant='.(int)$portalReminderTenant : ''; ?>
<section class="wc-section uk-margin-bottom">
    <div class="wc-section__header"><h2 class="wc-section__heading">Portal-Logins fällig</h2></div>
    <div class="wc-section__body"><p>Bitte im Portal anmelden und den erfolgreichen Login in WeConnect bestätigen.</p>
        <ul class="uk-list uk-list-divider"><?php foreach ($portalLoginReminders as $reminder): ?><li><a href="/system/tenders/portals?id=<?= (int)$reminder['id'] ?><?= $portalReminderQuery ?>#portal-editor"><?= e($reminder['name']) ?></a> · <?= e($reminder['customer_name']) ?> · fällig seit <?= e(date('d.m.Y',strtotime($reminder['next_login_due']))) ?></li><?php endforeach; ?></ul>
        <a class="wc-button wc-button--secondary" href="/system/tenders/portals?due=1<?= $portalReminderQuery ?>">Alle fälligen Portal-Logins</a>
    </div>
</section>
