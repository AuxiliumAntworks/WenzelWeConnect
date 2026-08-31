<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');

foreach ([
    '.w-request-card .w-field-invalid{',
    '.w-field-error-message{',
    '.w-field-error-message:before{',
    '.w-request-step.has-errors{',
    '.w-wizard-error{position:fixed;z-index:13000',
    'padding:8px!important',
    '.w-wizard-error__text{padding:10px 6px',
    'background:rgba(8,10,22,.72)',
    '.w-wizard-error__dialog{',
    '.w-wizard-error__spotlight{',
    'box-shadow:0 0 0 9999px rgba(8,10,22,.76)',
    'id="requestWizardSpotlight"',
    'document.body.appendChild(err)',
    'role="alertdialog" aria-modal="true"',
    'id="requestWizardErrorClose"',
    'aria-label="Hinweis schließen"',
    "err.classList.add('is-visible')",
    "err.addEventListener('click',clearError)",
    "event.key==='Escape'",
    'function markFieldError(el,message)',
    "target.setAttribute('aria-invalid','true')",
    "note.setAttribute('role','alert')",
    'function focusInvalidField(el)',
    'function positionErrorSpotlight(el)',
    "target.closest('.w-kind-choice')||target.closest('.w-final-consent')",
    "target.scrollIntoView({behavior:'smooth',block:'center'})",
    "steps[index].classList.add('has-errors')",
    'Bitte ergänzen Sie die ',
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Optische Pflichtfeld-Rückmeldung fehlt: '.$needle);
    }
}

echo "public request required feedback test passed\n";
