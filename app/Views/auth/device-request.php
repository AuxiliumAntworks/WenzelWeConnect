<?php
use App\Admin\Ui;
page_back_action('/system/login/', 'Zurück zum Login');
page_start('Gerätefreigabe beantragen', 'Neue Geräte benötigen die ausdrückliche Freigabe eines Sysadmins.');
if (!empty($error)) {
    echo '<div class="uk-alert-danger" role="alert">'.e($error).'</div>';
} else {
    if (isset($_GET['requested'])) { echo '<div class="uk-alert-success" role="status">Der Antrag wurde gespeichert. Das Gerät ist bis zur Sysadmin-Freigabe noch nicht für die Anmeldung freigegeben.</div>'; }
    ?>
    <section class="wc-section uk-margin-bottom">
        <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title uk-text-break">Dieses Gerät</h2></div></div>
        <div class="wc-section__body">
            <form id="device-request-form" action="/system/device-requests/new" method="post">
                <?= csrf_field() ?>
                <div class="wc-form-grid">
                    <div class="wc-field"><span class="wc-field__label">Benutzerkonto</span><div class="wc-field__value"><?= e((string)$user['name']) ?><br><?= e((string)$user['email']) ?></div></div>
                    <div class="wc-field"><label class="wc-field__label" for="device-request-label">Gerätebezeichnung</label><input class="wc-input uk-input" id="device-request-label" name="label" required maxlength="150" autocomplete="off" placeholder="z. B. Büro-Notebook"></div>
                </div>
                <p class="w-muted">Die Bestätigung mit Geräte-PIN, Fingerabdruck oder Face ID bindet den Antrag an diesen Geräteschlüssel. Der Antrag ist sieben Tage gültig.</p>
                <div id="device-pairing-error" class="uk-alert-danger" role="alert" hidden></div>
                <button class="wc-button wc-button--primary" type="submit">Gerät bestätigen und Freigabe beantragen</button>
            </form>
        </div>
    </section>
    <?php if ($requests): ?>
    <section class="wc-section uk-margin-bottom">
        <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title uk-text-break">Meine letzten Geräteanträge</h2></div></div>
        <div class="wc-section__body">
            <ul class="uk-list uk-list-divider">
            <?php foreach ($requests as $request):
                $status = $request['status'];
                if ($status === 'pending' && strtotime($request['expires_at']) <= time()) { $status = 'expired'; }
                $labels=['pending'=>'Wartet auf Sysadmin-Freigabe','approved'=>'Freigegeben','rejected'=>'Abgelehnt','expired'=>'Abgelaufen'];
            ?>
                <li><strong class="uk-text-break"><?= e($request['device_label']) ?></strong> · <?= e($labels[$status] ?? $status) ?><br><span class="w-muted">Antrag #<?= (int)$request['id'] ?> · <?= e($request['created_at']) ?></span></li>
            <?php endforeach ?>
            </ul>
        </div>
    </section>
    <?php endif;
    $assetRoot = dirname(__DIR__,3).'/public/assets/admin/';
    echo '<script src="/assets/admin/webauthn.js?v='.substr(hash_file('sha256',$assetRoot.'webauthn.js'),0,16).'"></script>';
    echo '<script src="/assets/admin/device-registration-request.js?v='.substr(hash_file('sha256',$assetRoot.'device-registration-request.js'),0,16).'"></script>';
}
page_end();
