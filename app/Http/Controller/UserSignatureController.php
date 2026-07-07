<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;

final class UserSignatureController extends AbstractController
{
    public function index(): string
    {
        \require_admin();
        $pdo = Database::pdo();
        \wenzel_signature_schema_ensure($pdo);
        $user = Auth::user() ?: [];
        $userId = (int)($user['id'] ?? \current_user_id() ?? 0);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            if ((string)($_POST['action'] ?? '') === 'import_ad') {
                try {
                    $result = \wenzel_m365_profile_read($pdo, $userId);
                    $count = \wenzel_signature_import_m365_profile($pdo, $userId, is_array($result['profile'] ?? null) ? $result['profile'] : [], $userId);
                    Audit::log('signature.user.imported_ad', $userId, 'user', (string)$userId, ['fields' => $count, 'connection_id' => (int)($result['connection']['id'] ?? 0)]);
                    $this->redirect('/admin/signature?ad_loaded='.(int)$count);
                } catch (\Throwable $e) {
                    Audit::log('signature.user.import_ad_failed', $userId, 'user', (string)$userId, ['error' => $e->getMessage()]);
                    $this->redirect('/admin/signature?ad_error='.\urlencode($e->getMessage()));
                }
            }
            \wenzel_signature_save_user_values(
                $pdo,
                $userId,
                is_array($_POST['fields'] ?? null) ? $_POST['fields'] : [],
                is_array($_POST['ad_request'] ?? null) ? $_POST['ad_request'] : [],
                $userId
            );
            Audit::log('signature.user.updated', $userId, 'user', (string)$userId);
            $this->redirect('/admin/signature?saved=1');
        }

        $rules = \wenzel_signature_field_rules();
        $defs = \wenzel_signature_field_definitions();
        $stored = \wenzel_signature_user_values($pdo, $userId);
        $values = \wenzel_signature_effective_values($pdo, $userId);
        $html = \wenzel_signature_render_html($values);
        $plain = \wenzel_signature_render_plain($values);
        $adValues = [];
        $adLoadedAt = '';
        $adError = '';
        try {
            $adResult = \wenzel_m365_profile_read($pdo, $userId);
            $adValues = \wenzel_signature_values_from_m365_profile(is_array($adResult['profile'] ?? null) ? $adResult['profile'] : []);
            $adLoadedAt = (string)($adResult['loaded_at'] ?? '');
        } catch (\Throwable $e) {
            $adError = $e->getMessage();
        }

        ob_start();
        \page_start('Signaturgenerator', 'Persoenliche Signatur fuer WeConnect und Outlook pflegen.');
        \alert_saved();
        if (isset($_GET['ad_loaded'])) {
            echo '<div class="uk-alert-success" uk-alert>Microsoft-/AD-Werte wurden eingelesen. Aktualisierte Felder: '.(int)$_GET['ad_loaded'].'</div>';
        }
        if (isset($_GET['ad_error'])) {
            echo '<div class="uk-alert-warning" uk-alert><strong>AD-Werte konnten nicht eingelesen werden.</strong><br>'.\e((string)$_GET['ad_error']).'<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/admin/leads/mail-accounts"><span uk-icon="mail"></span> Microsoft-Mailkonten prüfen</a></div></div>';
        }
        echo '<div class="w-actionbar"><div><h2 class="w-card-title">Meine Signatur</h2><p class="w-card-subtitle">Das Layout wird zentral in den Einstellungen gepflegt. Bearbeitbare Felder sind hier freigeschaltet.</p></div><div class="w-actions"><form method="post" style="display:inline">'.\csrf_field().'<input type="hidden" name="action" value="import_ad"><button class="uk-button uk-button-default"><span uk-icon="download"></span> Werte aus AD einlesen</button></form><a class="uk-button uk-button-default" href="/admin/leads/mail-accounts"><span uk-icon="mail"></span> Microsoft-Mailkonten</a></div></div>';
        echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-2@l">';
        echo '<form method="post" class="uk-card uk-card-default uk-card-body w-card">'.\csrf_field().'<h3>Persoenliche Werte</h3><div class="uk-grid-small" uk-grid>';
        foreach ($defs as $key => $def) {
            $rule = $rules[$key] ?? [];
            $value = (string)($values[$key] ?? '');
            $editable = !empty($rule['editable']);
            $status = (string)($stored[$key]['ad_status'] ?? 'local');
            echo '<div class="uk-width-1-1"><label>'.\e((string)$def['label']).'</label>';
            if ($editable) {
                echo '<input class="uk-input" name="fields['.\e($key).']" value="'.\e($value).'">';
            } else {
                echo '<input class="uk-input" value="'.\e($value).'" readonly>';
            }
            echo '<div class="w-small w-muted uk-margin-small-top">Quelle: '.\e((string)($rule['source'] ?? $def['source']));
            if (!empty($rule['ad_attribute'])) { echo ' · AD: <code>'.\e((string)$rule['ad_attribute']).'</code>'; }
            echo ' · '.\e(\wenzel_signature_ad_status_label($status)).'</div>';
            if ($editable && !empty($rule['writeback']) && (string)($rule['ad_attribute'] ?? '') !== '') {
                echo '<label class="uk-margin-small-top uk-display-block"><input class="uk-checkbox" type="checkbox" name="ad_request['.\e($key).']" value="1"> Aenderung auch fuer AD/Microsoft 365 vormerken</label>';
            }
            echo '</div>';
        }
        echo '</div><div class="uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Signatur speichern</button></div></form>';
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin"><h3>AD/Microsoft 365 Kontrolle</h3>';
        if ($adError !== '') {
            echo '<div class="uk-alert-warning" uk-alert><strong>Microsoft-Werte koennen aktuell nicht geladen werden.</strong><br>'.\e($adError).'</div>';
        } else {
            echo '<div class="w-small w-muted uk-margin-small-bottom">Live aus Microsoft Graph geladen'.($adLoadedAt !== '' ? ': '.\e($adLoadedAt) : '').'.</div>';
            echo '<table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Feld</th><th>Microsoft 365</th><th>Signatur lokal</th><th>Status</th></tr></thead><tbody>';
            foreach ($defs as $key => $def) {
                $rule = $rules[$key] ?? [];
                if ((string)($rule['source'] ?? $def['source']) !== 'ad' && empty($rule['writeback'])) { continue; }
                $localValue = (string)($values[$key] ?? '');
                $remoteValue = (string)($adValues[$key] ?? '');
                $status = (string)($stored[$key]['ad_status'] ?? 'local');
                echo '<tr><td><strong>'.\e((string)$def['label']).'</strong>';
                if (!empty($rule['ad_attribute'])) { echo '<div class="w-small w-muted"><code>'.\e((string)$rule['ad_attribute']).'</code></div>'; }
                echo '</td><td>'.($remoteValue !== '' ? nl2br(\e($remoteValue)) : '<span class="w-muted">nicht gepflegt / nicht geliefert</span>').'</td>';
                echo '<td>'.($localValue !== '' ? nl2br(\e($localValue)) : '<span class="w-muted">leer</span>').'</td><td>'.\e(\wenzel_signature_ad_status_label($status));
                if ((string)($stored[$key]['ad_error_text'] ?? '') !== '') {
                    echo '<div class="w-small uk-text-danger">'.\e((string)$stored[$key]['ad_error_text']).'</div>';
                }
                echo '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
        echo '</div><div class="uk-width-1-2@l">';
        echo '<div class="uk-card uk-card-default uk-card-body w-card"><h3>Outlook-Vorschau</h3><div style="padding:18px;border:1px solid #dfe5ec;background:#fff;overflow:auto;">'.$html.'</div><div class="uk-margin-top uk-flex uk-flex-wrap uk-flex-middle" style="gap:8px;"><button class="uk-button uk-button-default uk-button-small" type="button" data-copy-target="signatureHtml"><span uk-icon="copy"></span> HTML kopieren</button><button class="uk-button uk-button-default uk-button-small" type="button" data-copy-target="signaturePlain"><span uk-icon="copy"></span> Text kopieren</button></div></div>';
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin"><h3>HTML fuer Outlook</h3><textarea id="signatureHtml" class="uk-textarea" rows="9" readonly>'.\e($html).'</textarea></div>';
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin"><h3>System-Signatur</h3><textarea id="signaturePlain" class="uk-textarea" rows="7" readonly>'.\e($plain).'</textarea><div class="w-small w-muted uk-margin-small-top">Diese Textversion wird beim Speichern auch als bestehende WeConnect-Usersignatur abgelegt.</div></div>';
        echo '</div></div>';
        echo '<script>(function(){document.querySelectorAll("[data-copy-target]").forEach(function(btn){btn.addEventListener("click",function(){var el=document.getElementById(btn.getAttribute("data-copy-target"));if(!el)return;el.select();el.setSelectionRange(0,999999);navigator.clipboard?navigator.clipboard.writeText(el.value):document.execCommand("copy");btn.classList.add("uk-button-primary");setTimeout(function(){btn.classList.remove("uk-button-primary");},900);});});})();</script>';
        \page_end();
        return (string)ob_get_clean();
    }
}
