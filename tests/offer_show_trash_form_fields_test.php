<?php
declare(strict_types=1);
// Nutzerauftrag 25.11.2026: „In den Papierkorb“ auf der Angebotsseite meldete bei Mandanten mit
// freigegebenem Angebotsbereich (z. B. WeCombi) „Nicht unterstützte Formularfelder.“, weil offers/show
// offer_id/return_to sendete, der Mandantenendpunkt aber nur signierte Felder annimmt.
// Prüft den tatsächlichen Papierkorbabschnitt aus app/Views/offers/show.php in beiden Pfaden.

namespace App\Auth { final class TrashPermission { public const OFFERS = 'offers'; public static bool $allowed = true; public static function can(string $p): bool { return self::$allowed; } } }

namespace {
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="t">'; }
function check(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

$root = dirname(__DIR__);
$source = (string)file_get_contents($root.'/app/Views/offers/show.php');
$start = strpos($source, '    $canTrashOffer = ');
$end = strpos($source, "    if (!\$offerBlocksLocked && \$canOfferAction('edit')) {", (int)$start);
check($start !== false && $end !== false, 'Papierkorbabschnitt in show.php nicht gefunden');
$snippet = substr($source, $start, $end - $start);

function renderTrash(string $snippet, array $o, ?array $offerTrashFields, bool $set = true): string {
    $canOfferAction = static fn(string $a): bool => true;
    if ($set) { $vars = ['offerTrashFields' => $offerTrashFields]; extract($vars); }
    ob_start(); eval($snippet); return (string)ob_get_clean();
}
function fieldNames(string $html): array {
    preg_match_all('/name="([^"]+)"/', $html, $m); return $m[1];
}

$signed = ['context' => 'payload', 'signature' => 'sig'];
// Mandantenpfad: nur _csrf/context/signature (Endpunkt-Whitelist), kein offer_id/return_to.
$html = renderTrash($snippet, ['id' => 7, 'hidden_at' => null], $signed);
check(str_contains($html, 'action="/system/offers/hide"'), 'Mandant: Papierkorbformular fehlt');
check(fieldNames($html) === ['_csrf', 'context', 'signature'], 'Mandant: unerwartete Felder '.implode(',', fieldNames($html)));
check(str_contains($html, 'In den Papierkorb') && str_contains($html, 'return confirm('), 'Mandant: Beschriftung/Rückfrage verändert');
$html = renderTrash($snippet, ['id' => 7, 'hidden_at' => '2026-11-25 10:00:00'], $signed);
check(str_contains($html, 'action="/system/offers/restore"') && fieldNames($html) === ['_csrf', 'context', 'signature'], 'Mandant: Wiederherstellen-Felder falsch');
// Mandantenpfad ohne zulässigen Formularbezug: kein Button, der nur in einen Fehler führt.
check(renderTrash($snippet, ['id' => 7, 'hidden_at' => null], []) === '', 'Mandant: Button ohne Formularbezug angezeigt');

// Wenzel-Weg (Variable nicht gesetzt): unverändertes Formular.
$html = renderTrash($snippet, ['id' => 7, 'hidden_at' => null], null, false);
check(fieldNames($html) === ['_csrf', 'offer_id', 'return_to'] && str_contains($html, 'name="offer_id" value="7"') && str_contains($html, 'name="return_to" value="show"'), 'Wenzel: Formular verändert');
$html = renderTrash($snippet, ['id' => 7, 'hidden_at' => '2026-11-25 10:00:00'], null, false);
check(fieldNames($html) === ['_csrf', 'offer_id'] && str_contains($html, 'action="/system/offers/restore"'), 'Wenzel: Wiederherstellen verändert');
App\Auth\TrashPermission::$allowed = false;
check(renderTrash($snippet, ['id' => 7, 'hidden_at' => null], $signed) === '', 'Ohne Löschrecht Button angezeigt');

// Weiterleitung im Mandantenendpunkt wie im Wenzel-Weg.
$controller = (string)file_get_contents($root.'/app/Http/Controller/TenantOfferTrashController.php');
check(str_contains($controller, "if((\$c['return']??null)==='show')") && str_contains($controller, "'/system/offers/trash?tenant='.\$c['tenant'].'&hidden=1'") && str_contains($controller, "'/system/offers/show?id='.\$c['subject'].'&restored=1'"), 'Mandant: Weiterleitung von der Angebotsseite fehlt');

echo "offer show trash form fields test passed\n";
}
