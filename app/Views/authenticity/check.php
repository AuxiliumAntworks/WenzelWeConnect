<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive,nosnippet">
    <meta name="referrer" content="no-referrer">
    <title>E-Mail und Datei prüfen · WeConnect</title>
    <link rel="stylesheet" href="<?= e($asset('/vendor/uikit/uikit.min.css')) ?>">
    <link rel="stylesheet" href="<?= e($asset('/assets/design-system/wc-design-system.css')) ?>">
    <script src="<?= e($asset('/assets/public/authenticity.js')) ?>" defer></script>
</head>
<body class="wc-design-system">
<main class="uk-container uk-section wc-stack wc-stack--vertical uk-text-break" data-authenticity data-csrf="<?= e($csrf) ?>" data-worker="<?= e($asset('/assets/public/authenticity-hash.js')) ?>">
    <header>
        <p class="wc-kicker">WeConnect · Echtheitsprüfung</p>
        <h1>E-Mail und Datei prüfen</h1>
        <p>Prüfen Sie einen Mailversand oder vergleichen Sie Ihre Datei mit einem in WeConnect hinterlegten Nachweis.</p>
    </header>
    <div class="wc-form-grid">
        <section class="wc-section uk-display-block" aria-labelledby="mail-heading">
            <div class="wc-section__header"><h2 class="wc-section__title" id="mail-heading">E-Mail prüfen</h2></div>
            <div class="wc-section__body">
                <form data-check-mail class="wc-stack wc-stack--vertical">
                    <div class="wc-field">
                        <label class="wc-field__label" for="check-code">Prüfcode aus der E-Mail</label>
                        <input class="wc-input" id="check-code" type="text" maxlength="80" required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX" aria-describedby="code-help">
                        <p class="wc-field__help" id="code-help">Der Code steht am Ende der Nachricht. Bindestriche und Leerzeichen können mitkopiert werden.</p>
                    </div>
                    <button type="submit" class="wc-button wc-button--primary">E-Mail prüfen</button>
                </form>
                <div data-mail-result class="uk-margin-top uk-text-break" role="status" aria-live="polite" tabindex="-1" hidden></div>
            </div>
        </section>
        <section class="wc-section uk-display-block" aria-labelledby="file-heading">
            <div class="wc-section__header"><h2 class="wc-section__title" id="file-heading">Datei prüfen</h2></div>
            <div class="wc-section__body">
                <form data-check-file class="wc-stack wc-stack--vertical">
                    <div class="wc-field">
                        <label class="wc-field__label" for="check-file">Datei auf Ihrem Gerät</label>
                        <input class="wc-input" id="check-file" type="file" required aria-describedby="file-help">
                        <p class="wc-field__help" id="file-help">Zum Beispiel Angebots-PDF oder Ausschreibungs-ZIP. Die Datei bleibt auf Ihrem Gerät. Übermittelt wird nur ihr SHA-256-Fingerabdruck.</p>
                    </div>
                    <button type="submit" class="wc-button wc-button--primary">Datei prüfen</button>
                </form>
                <div data-file-result class="uk-margin-top uk-text-break" role="status" aria-live="polite" tabindex="-1" hidden></div>
            </div>
        </section>
    </div>
    <section class="wc-alert wc-alert--info" aria-labelledby="check-explanation">
        <span aria-hidden="true">i</span><div><h2 class="wc-alert__title uk-h4" id="check-explanation">Was bestätigt die Prüfung?</h2>
        <p>Ein Mailcode bestätigt einen protokollierten Versand. Vergleichen Sie das angezeigte Unternehmen, Versanddatum, den Betreff und Absender mit Ihrer Nachricht. Ein Code kann kopiert werden und bestätigt deshalb nicht den vollständigen Mailinhalt.</p>
        <p>Ein Dateitreffer bestätigt, dass genau dieser Dateiinhalt von dem angezeigten Unternehmen über WeConnect bereitgestellt wurde. Das bestätigt weder die Urheberschaft noch die aktuelle Gültigkeit eines Angebots.</p>
        <p>Kein Treffer ist kein Beweis für eine Fälschung: Ältere, noch nicht erfasste oder nachträglich veränderte Dateien können nicht bestätigt werden. Fragen Sie im Zweifel über einen Ihnen bereits bekannten Kontakt nach.</p></div>
    </section>
    <noscript><p class="wc-alert wc-alert--warning">Für diese Prüfung muss JavaScript aktiviert sein. Die Datei wird dabei ausschließlich auf Ihrem Gerät gelesen.</p></noscript>
</main>
</body>
</html>
