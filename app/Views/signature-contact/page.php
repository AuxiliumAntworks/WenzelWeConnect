<?php
/** @var ?array $contact @var ?array $portrait @var string $message @var string $detail */
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$basePath = $basePath ?? '';
$name = (string)($contact['name'] ?? '');
$initials = '';
foreach (array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2) as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1));
}
$download = $contact ? $basePath.'/index.php?contact='.rawurlencode((string)$contact['email']).'&download=1' : '';
$downloadFilename = $contact ? \App\Services\ContactVCardService::filename($contact) : '';
$address = $contact ? implode("\n", array_filter([
    $contact['street'] ?? '', trim(($contact['zip'] ?? '').' '.($contact['city'] ?? '')), $contact['country'] ?? '',
])) : '';
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="color-scheme" content="light">
    <title><?= $e($contact ? $name.' · Wenzel Logistics' : 'Kontakt · Wenzel Logistics') ?></title>
    <link rel="stylesheet" href="<?= $e($basePath) ?>/contact.css?v=20260916-fields">
</head>
<body>
<div class="shell">
    <header class="masthead">
        <a class="brand" href="<?= $e($basePath) ?>/" aria-label="Wenzel Logistics – Startseite"><img src="<?= $e($basePath) ?>/logo.svg" alt="Wenzel Logistics" width="300" height="78"></a>
        <span class="masthead-label">PERSÖNLICH. VERBUNDEN.</span>
    </header>
    <main>
    <?php if ($contact): ?>
        <article class="contact-card" aria-labelledby="contact-name">
            <section class="identity">
                <div class="eyebrow"><span></span> IHR KONTAKT BEI WENZEL</div>
                <div class="portrait-frame">
                    <?php if ($portrait): ?>
                        <img class="portrait" src="<?= $e('data:'.$portrait['mime'].';base64,'.base64_encode($portrait['bytes'])) ?>" alt="Portrait von <?= $e($name) ?>" width="360" height="400">
                    <?php else: ?>
                        <div class="initials" aria-hidden="true"><?= $e($initials) ?></div>
                    <?php endif; ?>
                </div>
                <div class="identity-copy">
                    <h1 id="contact-name"><?= $e($name) ?></h1>
                    <?php if (!empty($contact['function_title']) || !empty($contact['role_title'])): ?>
                        <p class="position"><?= $e($contact['function_title'] ?: ($contact['role_title'] ?? '')) ?></p>
                    <?php endif; ?>
                    <p class="company"><?= $e($contact['company_name']) ?></p>
                    <a class="quick-save" href="<?= $e($download) ?>" download="<?= $e($downloadFilename) ?>">Kontakt speichern <span aria-hidden="true">↓</span></a>
                </div>
            </section>
            <section class="details" aria-labelledby="details-title">
                <div class="details-heading"><span class="eyebrow">DIREKT IN VERBINDUNG</span><span class="card-number" aria-hidden="true">↗</span></div>
                <h2 id="details-title">Schön, in Kontakt<br>zu bleiben.</h2>
                <dl class="contact-fields">
                    <?php foreach (['email'=>'E-Mail','phone'=>'Telefon','mobile'=>'Mobil'] as $key=>$label): ?>
                        <?php if (trim((string)($contact[$key] ?? '')) !== ''):
                            $href = $key === 'email' ? 'mailto:'.$contact[$key] : 'tel:'.preg_replace('/[^0-9+]/', '', (string)$contact[$key]); ?>
                            <div class="contact-field"><dt><?= $e($label) ?></dt><dd><a href="<?= $e($href) ?>"><?= $e($contact[$key]) ?><span aria-hidden="true">↗</span></a></dd></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </dl>
                <dl class="profile-fields">
                    <?php foreach (['salutation'=>'Anrede','first_name'=>'Vorname','last_name'=>'Nachname',
                        'function_title'=>'Funktion','role_title'=>'Position','company_name'=>'Unternehmen'] as $key=>$label): ?>
                        <?php if (trim((string)($contact[$key] ?? '')) !== ''): ?>
                            <div class="field-<?= $e($key) ?>"><dt><?= $e($label) ?></dt><dd><?= $e($contact[$key]) ?></dd></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($address !== ''): ?><div class="field-address"><dt title="Firmenadresse der Zentrale">Adresse</dt><dd class="address"><?= $e($address) ?></dd></div><?php endif; ?>
                    <?php if (!empty($contact['website'])): ?><div class="field-website"><dt>Webseite</dt><dd><a href="<?= $e($contact['website']) ?>" rel="noreferrer"><?= $e($contact['website']) ?> ↗</a></dd></div><?php endif; ?>
                </dl>
                <div class="download-area">
                    <a class="download" href="<?= $e($download) ?>" download="<?= $e($downloadFilename) ?>"><span>Kontakt speichern</span><span aria-hidden="true">↓</span></a>
                    <p>vCard herunterladen · Apple Kontakte &amp; Outlook</p>
                    <details class="import-help"><summary>Wie importiere ich den Kontakt?</summary><p>Die heruntergeladene .vcf-Datei in Apple Kontakte oder Outlook öffnen und den Kontakt speichern. Die verfügbaren Importmöglichkeiten hängen von Ihrer Outlook-Version ab.</p></details>
                </div>
            </section>
        </article>
    <?php else: ?>
        <section class="empty-card" aria-labelledby="empty-title">
            <div class="eyebrow"><span></span> WENZEL KONTAKTE</div>
            <div class="empty-symbol" aria-hidden="true">↗</div>
            <h1 id="empty-title"><?= $e($message) ?></h1>
            <p><?= $e($detail) ?></p>
            <div class="empty-note">Ihr direkter Draht zu Wenzel Logistics.</div>
        </section>
    <?php endif; ?>
    </main>
    <footer><span>WENZEL LOGISTICS</span><span>Menschen verbinden. Wege schaffen.</span></footer>
</div>
</body>
</html>
