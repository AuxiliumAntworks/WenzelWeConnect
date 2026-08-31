<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\PublicRequestTransitTimeService;
use App\Services\TrustedNetworkService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    require_login();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit('Methode nicht erlaubt.'); }
    csrf_check();
    $pdo = Database::pdo();
    $returnPath = trim((string)($_POST['return_path'] ?? '/admin'));
    if (!str_starts_with($returnPath, '/admin') || str_contains($returnPath, "\r") || str_contains($returnPath, "\n")) { $returnPath = '/admin'; }
    $returnFragment = '';
    if (($fragmentPos = strpos($returnPath, '#')) !== false) {
        $returnFragment = substr($returnPath, $fragmentPos);
        $returnPath = substr($returnPath, 0, $fragmentPos);
    }
    try {
        if (!db_table_exists($pdo, 'improvement_suggestions')) {
            throw new RuntimeException('Migration 215_improvement_suggestions.sql wurde noch nicht ausgeführt.');
        }
        $hasReferrerColumns = db_column_exists('improvement_suggestions', 'referrer_url')
            && db_column_exists('improvement_suggestions', 'referrer_path');
        $category = trim((string)($_POST['category'] ?? 'improvement'));
        if (!in_array($category, ['improvement','bug','usability','other'], true)) { $category = 'improvement'; }
        $subject = trim((string)preg_replace('/[\r\n]+/', ' ', (string)($_POST['subject'] ?? '')));
        // New forms submit a dedicated field name. The mirror and the former
        // generic name remain as fallbacks for already opened browser tabs.
        $suggestionDescription = trim((string)($_POST['suggestion_description'] ?? ''));
        $descriptionPayload = trim((string)($_POST['description_payload'] ?? ''));
        $description = $suggestionDescription !== ''
            ? $suggestionDescription
            : ($descriptionPayload !== '' ? $descriptionPayload : trim((string)($_POST['description'] ?? '')));
        $pageUrl = trim((string)($_POST['page_url'] ?? ($_SERVER['HTTP_REFERER'] ?? '')));
        $pagePath = trim((string)($_POST['page_path'] ?? ''));
        $referrerUrl = improvement_suggestion_safe_referrer_url((string)($_POST['referrer_url'] ?? ''));
        $referrerPath = $referrerUrl !== '' ? (string)(parse_url($referrerUrl, PHP_URL_PATH) ?? '') : '';
        if ($subject === '' || mb_strlen($subject, 'UTF-8') < 3) { throw new InvalidArgumentException('Bitte einen aussagekräftigen Titel eingeben.'); }
        if ($description === '') { throw new InvalidArgumentException('Bitte den Verbesserungsvorschlag beschreiben.'); }
        $pageUrl = improvement_suggestion_safe_page_url($pageUrl);
        if ($pageUrl === '') { throw new InvalidArgumentException('Die aufrufende WeConnect-Seite konnte nicht sicher ermittelt werden.'); }
        $subject = mb_substr($subject, 0, 190, 'UTF-8');
        $description = mb_substr($description, 0, 10000, 'UTF-8');
        $pageUrl = mb_substr($pageUrl, 0, 2000, 'UTF-8');
        $pagePath = mb_substr($pagePath, 0, 1000, 'UTF-8');
        $referrerUrl = $referrerUrl !== '' ? mb_substr($referrerUrl, 0, 2000, 'UTF-8') : '';
        $referrerPath = $referrerPath !== '' ? mb_substr($referrerPath, 0, 1000, 'UTF-8') : '';

        $metadataRaw = trim((string)($_POST['client_metadata'] ?? ''));
        $metadataDecoded = json_decode($metadataRaw, true);
        $metadataAllowed = [];
        if (is_array($metadataDecoded)) {
            foreach (['title','referrer','viewport_width','viewport_height','screen_width','screen_height','pixel_ratio','language','platform','screenshot_mode','captured_at'] as $key) {
                if (isset($metadataDecoded[$key]) && is_scalar($metadataDecoded[$key])) {
                    $metadataAllowed[$key] = mb_substr((string)$metadataDecoded[$key], 0, 500, 'UTF-8');
                }
            }
        }

        $screenshotPath = null;
        $screenshotMime = null;
        $screenshotSize = null;
        $screenshotHash = null;
        $absoluteScreenshot = null;
        $screenshotWarning = '';
        $upload = $_FILES['screenshot'] ?? null;
        if (is_array($upload) && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $uploadError = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($uploadError !== UPLOAD_ERR_OK) { throw new RuntimeException('Der Screenshot konnte nicht hochgeladen werden. Fehlercode '.$uploadError.'.'); }
                $tmpName = (string)($upload['tmp_name'] ?? '');
                $uploadSize = (int)($upload['size'] ?? 0);
                if ($tmpName === '' || !is_uploaded_file($tmpName)) { throw new RuntimeException('Der Screenshot-Upload ist ungültig.'); }
                if ($uploadSize <= 0 || $uploadSize > 10 * 1024 * 1024) { throw new RuntimeException('Der Screenshot darf maximal 10 MB groß sein.'); }
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $detectedMime = (string)$finfo->file($tmpName);
                $extensions = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
                if (!isset($extensions[$detectedMime]) || @getimagesize($tmpName) === false) { throw new RuntimeException('Erlaubt sind ausschließlich gültige PNG-, JPEG- oder WebP-Screenshots.'); }
                $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna'));
                $storageDir = dirname(__DIR__, 3).'/storage/improvement_suggestions/'.$now->format('Y/m');
                if (!is_dir($storageDir) && !@mkdir($storageDir, 0750, true) && !is_dir($storageDir)) { throw new RuntimeException('Screenshot-Verzeichnis konnte nicht erstellt werden.'); }
                $storedName = 'suggestion-'.bin2hex(random_bytes(16)).'.'.$extensions[$detectedMime];
                $absoluteScreenshot = $storageDir.'/'.$storedName;
                if (!move_uploaded_file($tmpName, $absoluteScreenshot)) { throw new RuntimeException('Screenshot konnte nicht gespeichert werden.'); }
                @chmod($absoluteScreenshot, 0640);
                $screenshotPath = 'storage/improvement_suggestions/'.$now->format('Y/m').'/'.$storedName;
                $screenshotMime = $detectedMime;
                $screenshotSize = filesize($absoluteScreenshot) ?: $uploadSize;
                $screenshotHash = hash_file('sha256', $absoluteScreenshot) ?: null;
            } catch (Throwable $screenshotError) {
                if ($absoluteScreenshot && is_file($absoluteScreenshot)) { @unlink($absoluteScreenshot); }
                $absoluteScreenshot = null;
                $screenshotPath = null;
                $screenshotMime = null;
                $screenshotSize = null;
                $screenshotHash = null;
                $screenshotWarning = mb_substr($screenshotError->getMessage(), 0, 500, 'UTF-8');
                $metadataAllowed['screenshot_error'] = $screenshotWarning;
                error_log('Improvement suggestion screenshot skipped: '.$screenshotWarning);
            }
        }

        $user = Auth::user() ?: [];
        try {
            $insertSuggestion = static function(PDO $db) use ($user, $category, $subject, $description, $pageUrl, $pagePath, $referrerUrl, $referrerPath, $hasReferrerColumns, $screenshotPath, $screenshotMime, $screenshotSize, $screenshotHash, $metadataAllowed): int {
                $columns = [
                    'user_id','user_name','user_email','category','subject','description','page_url','page_path',
                    'screenshot_path','screenshot_mime','screenshot_size','screenshot_sha256','client_ip','user_agent',
                    'client_metadata_json','status','created_at','updated_at',
                ];
                $values = [
                    ':user_id',':user_name',':user_email',':category',':subject',':description',':page_url',':page_path',
                    ':screenshot_path',':screenshot_mime',':screenshot_size',':screenshot_sha256',':client_ip',':user_agent',
                    ':client_metadata_json','"new"','NOW()','NOW()',
                ];
                if ($hasReferrerColumns) {
                    array_splice($columns, 8, 0, ['referrer_url','referrer_path']);
                    array_splice($values, 8, 0, [':referrer_url',':referrer_path']);
                }
                $stmt = $db->prepare('INSERT INTO improvement_suggestions ('.implode(',', $columns).') VALUES ('.implode(',', $values).')');
                $params = [
                    ':user_id'=>(int)(current_user_id() ?: 0) ?: null,
                    ':user_name'=>mb_substr(trim((string)($user['name'] ?? $user['username'] ?? '')), 0, 190, 'UTF-8') ?: null,
                    ':user_email'=>mb_substr(trim((string)($user['email'] ?? '')), 0, 190, 'UTF-8') ?: null,
                    ':category'=>$category,
                    ':subject'=>$subject,
                    ':description'=>$description,
                    ':page_url'=>$pageUrl,
                    ':page_path'=>$pagePath !== '' ? $pagePath : null,
                    ':screenshot_path'=>$screenshotPath,
                    ':screenshot_mime'=>$screenshotMime,
                    ':screenshot_size'=>$screenshotSize,
                    ':screenshot_sha256'=>$screenshotHash,
                    ':client_ip'=>TrustedNetworkService::resolveClientIp($_SERVER) ?: null,
                    ':user_agent'=>mb_substr(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 1000, 'UTF-8') ?: null,
                    ':client_metadata_json'=>$metadataAllowed ? json_encode($metadataAllowed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                ];
                if ($hasReferrerColumns) {
                    $params[':referrer_url'] = $referrerUrl !== '' ? $referrerUrl : null;
                    $params[':referrer_path'] = $referrerPath !== '' ? $referrerPath : null;
                }
                $stmt->execute($params);
                return (int)$db->lastInsertId();
            };
            $suggestionId = method_exists($pdo, 'withoutAudit')
                ? (int)$pdo->withoutAudit($insertSuggestion)
                : (int)$insertSuggestion($pdo);
            if ($suggestionId <= 0) { throw new RuntimeException('Die ID des gespeicherten Verbesserungsvorschlags konnte nicht ermittelt werden.'); }
            $verifySuggestion = $pdo->prepare('SELECT id FROM improvement_suggestions WHERE id=:id LIMIT 1');
            $verifySuggestion->execute([':id'=>$suggestionId]);
            if ((int)$verifySuggestion->fetchColumn() !== $suggestionId) { throw new RuntimeException('Der gespeicherte Verbesserungsvorschlag konnte nicht bestätigt werden.'); }
        } catch (Throwable $e) {
            if ($absoluteScreenshot && is_file($absoluteScreenshot)) { @unlink($absoluteScreenshot); }
            throw $e;
        }
        Audit::log('improvement_suggestion.created', current_user_id(), 'improvement_suggestion', (string)$suggestionId, [
            'category'=>$category,
            'page_url'=>$pageUrl,
            'referrer_url'=>$referrerUrl,
            'has_screenshot'=>$screenshotPath !== null,
        ]);
        $notification = ['sent'=>false, 'recipients'=>[], 'error'=>'Benachrichtigung konnte nicht ausgeführt werden.'];
        try {
            $notification = improvement_suggestion_notify_sysadmins($pdo, [
                'id'=>$suggestionId,
                'user_name'=>trim((string)($user['name'] ?? $user['username'] ?? '')),
                'user_email'=>trim((string)($user['email'] ?? '')),
                'category'=>$category,
                'subject'=>$subject,
                'description'=>$description,
                'page_url'=>$pageUrl,
                'referrer_url'=>$referrerUrl,
                'screenshot_path'=>$screenshotPath,
            ]);
        } catch (Throwable $notificationError) {
            error_log('Improvement suggestion notification processing failed for #'.$suggestionId.': '.$notificationError->getMessage());
            $notification['error'] = mb_substr($notificationError->getMessage(), 0, 4000, 'UTF-8');
        }
        $confirmation = ['sent'=>false, 'recipient'=>trim((string)($user['email'] ?? '')), 'error'=>'Eingangsbestätigung konnte nicht ausgeführt werden.'];
        try {
            $confirmation = improvement_suggestion_notify_submitter($pdo, [
                'id'=>$suggestionId,
                'user_name'=>trim((string)($user['name'] ?? $user['username'] ?? '')),
                'user_email'=>trim((string)($user['email'] ?? '')),
                'category'=>$category,
                'subject'=>$subject,
                'description'=>$description,
            ]);
        } catch (Throwable $confirmationError) {
            error_log('Improvement suggestion confirmation processing failed for #'.$suggestionId.': '.$confirmationError->getMessage());
            $confirmation['error'] = mb_substr($confirmationError->getMessage(), 0, 4000, 'UTF-8');
        }
        $separator = str_contains($returnPath, '?') ? '&' : '?';
        redirect($returnPath.$separator.'improvement_saved=1'.(!$notification['sent'] ? '&improvement_mail_failed=1' : '').(!$confirmation['sent'] ? '&improvement_confirmation_failed=1' : '').($screenshotWarning !== '' ? '&improvement_screenshot_failed=1' : '').$returnFragment);
    } catch (Throwable $e) {
        $errorReference = 'IV-'.date('Ymd-His').'-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $requestDiagnostics = [
            'post_keys'=>array_values(array_map('strval', array_keys($_POST))),
            'subject_length'=>mb_strlen((string)($_POST['subject'] ?? ''), 'UTF-8'),
            'suggestion_description_length'=>mb_strlen((string)($_POST['suggestion_description'] ?? ''), 'UTF-8'),
            'description_payload_length'=>mb_strlen((string)($_POST['description_payload'] ?? ''), 'UTF-8'),
            'legacy_description_length'=>mb_strlen((string)($_POST['description'] ?? ''), 'UTF-8'),
            'content_length'=>(int)($_SERVER['CONTENT_LENGTH'] ?? 0),
            'screenshot_upload_error'=>(int)($_FILES['screenshot']['error'] ?? UPLOAD_ERR_NO_FILE),
        ];
        error_log('Improvement suggestion save failed ['.$errorReference.']: '.$e->getMessage().' | request='.json_encode($requestDiagnostics, JSON_UNESCAPED_SLASHES));
        page_start('Verbesserungsvorschlag konnte nicht gespeichert werden','Bitte Eingaben und Systemvoraussetzungen prüfen.');
        echo '<div class="uk-alert-danger" uk-alert><strong>'.e($e->getMessage()).'</strong><div class="w-small uk-margin-small-top">Fehlerreferenz: <code>'.e($errorReference).'</code></div><div class="w-small uk-margin-small-top">Übertragung: Titel '.(int)$requestDiagnostics['subject_length'].' Zeichen · Beschreibung '.(int)$requestDiagnostics['suggestion_description_length'].'/'.(int)$requestDiagnostics['description_payload_length'].'/'.(int)$requestDiagnostics['legacy_description_length'].' Zeichen · Request '.(int)$requestDiagnostics['content_length'].' Byte</div></div><p><a class="uk-button uk-button-default" href="'.e($returnPath.$returnFragment).'">Zurück zur vorherigen Seite</a></p>';
        page_end(); exit;
    }

};
