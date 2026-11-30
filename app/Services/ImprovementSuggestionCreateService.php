<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Audit;
use App\Core\DatabaseSchema;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class ImprovementSuggestionCreateService
{
    public function __construct(
        private readonly ImprovementSuggestionScreenshotService $screenshots = new ImprovementSuggestionScreenshotService(),
        private readonly ?Closure $notify = null,
        private readonly ?Closure $audit = null,
    ) {}

    public static function prepare(array $input, array $user, array $context): array
    {
        foreach (['category','subject','suggestion_description','description_payload','description','page_url','page_path','referrer_url','client_metadata'] as $field) {
            if (isset($input[$field]) && !is_scalar($input[$field])) { throw new InvalidArgumentException('Ungültiges Eingabefeld: '.$field); }
        }
        $category = trim((string)($input['category'] ?? 'improvement'));
        if (!in_array($category, ['improvement','bug','usability','other'], true)) { $category = 'improvement'; }
        $subject = trim((string)preg_replace('/[\r\n]+/', ' ', (string)($input['subject'] ?? '')));
        // New forms submit a dedicated field name. The mirror and the former
        // generic name remain as fallbacks for already opened browser tabs.
        $suggestionDescription = trim((string)($input['suggestion_description'] ?? ''));
        $descriptionPayload = trim((string)($input['description_payload'] ?? ''));
        $description = $suggestionDescription !== ''
            ? $suggestionDescription
            : ($descriptionPayload !== '' ? $descriptionPayload : trim((string)($input['description'] ?? '')));
        $pageUrl = trim((string)($input['page_url'] ?? ($context['referrer'] ?? '')));
        $pagePath = trim((string)($input['page_path'] ?? ''));
        $referrerUrl = ImprovementSuggestionUrlService::referrer((string)($input['referrer_url'] ?? ''));
        $referrerPath = $referrerUrl !== '' ? (string)(parse_url($referrerUrl, PHP_URL_PATH) ?? '') : '';
        if ($subject === '' || mb_strlen($subject, 'UTF-8') < 3) { throw new InvalidArgumentException('Bitte einen aussagekräftigen Titel eingeben.'); }
        if ($description === '') { throw new InvalidArgumentException('Bitte den Verbesserungsvorschlag beschreiben.'); }
        $pageUrl = ImprovementSuggestionUrlService::page($pageUrl, (string)($context['host'] ?? ''));
        if ($pageUrl === '') { throw new InvalidArgumentException('Die aufrufende WeConnect-Seite konnte nicht sicher ermittelt werden.'); }
        $subject = mb_substr($subject, 0, 190, 'UTF-8');
        $description = mb_substr($description, 0, 10000, 'UTF-8');
        $pageUrl = mb_substr($pageUrl, 0, 2000, 'UTF-8');
        $pagePath = mb_substr($pagePath, 0, 1000, 'UTF-8');
        $referrerUrl = $referrerUrl !== '' ? mb_substr($referrerUrl, 0, 2000, 'UTF-8') : '';
        $referrerPath = $referrerPath !== '' ? mb_substr($referrerPath, 0, 1000, 'UTF-8') : '';

        $metadataRaw = trim((string)($input['client_metadata'] ?? ''));
        $metadataDecoded = json_decode($metadataRaw, true);
        $metadataAllowed = [];
        if (is_array($metadataDecoded)) {
            foreach (['title','referrer','viewport_width','viewport_height','screen_width','screen_height','pixel_ratio','language','platform','screenshot_mode','captured_at'] as $key) {
                if (isset($metadataDecoded[$key]) && is_scalar($metadataDecoded[$key])) {
                    $metadataAllowed[$key] = mb_substr((string)$metadataDecoded[$key], 0, 500, 'UTF-8');
                }
            }
        }

        return [
            'user_id'=>(int)($user['id'] ?? 0) ?: null,
            'user_name'=>mb_substr(trim((string)($user['name'] ?? $user['username'] ?? '')),0,190,'UTF-8') ?: null,
            'user_email'=>mb_substr(trim((string)($user['email'] ?? '')),0,190,'UTF-8') ?: null,
            'category'=>$category,'subject'=>$subject,'description'=>$description,'page_url'=>$pageUrl,'page_path'=>$pagePath ?: null,
            'referrer_url'=>$referrerUrl ?: null,'referrer_path'=>$referrerPath ?: null,
            'client_ip'=>$context['client_ip'] ?? null,
            'user_agent'=>mb_substr(trim((string)($context['user_agent'] ?? '')),0,1000,'UTF-8') ?: null,
            'metadata'=>$metadataAllowed,
        ];
    }

    public function create(PDO $pdo, array $input, array $upload, array $user, array $context, ?DateTimeImmutable $now = null): array
    {
        if (!DatabaseSchema::tableExists($pdo, 'improvement_suggestions')) { throw new RuntimeException('Migration 215_improvement_suggestions.sql wurde noch nicht ausgeführt.'); }
        if ($pdo->inTransaction()) { throw new RuntimeException('Die Vorschlagsanlage benötigt eine eigene Transaktion.'); }
        $data = self::prepare($input, $user, $context);
        $image = []; $warning = '';
        try {
            $image = $this->screenshots->store($upload, $now ?? new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')));
        } catch (Throwable $e) {
            $warning = mb_substr($e->getMessage(),0,500,'UTF-8');
            $data['metadata']['screenshot_error'] = $warning;
            error_log('Improvement suggestion screenshot skipped: '.$warning);
        }
        foreach (['path','mime','size','sha256'] as $field) { $data['screenshot_'.$field] = $image[$field] ?? null; }
        $data['client_metadata_json'] = $data['metadata'] ? json_encode($data['metadata'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null;
        unset($data['metadata']);
        // GM-5 (28.11.2026, Nutzerentscheidung A8, Migration 569): Mandant, in dem der Vorschlag angelegt wurde.
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'improvement_suggestions', 'tenant_id')) {
            $data['tenant_id'] = \App\Tenancy\TenantRequestContext::tenantId(); // NULL in „Verwaltung“ (ZM-2a)
        }
        try { $id = ImprovementSuggestionRepository::insert($pdo, $data); }
        catch (Throwable $e) { $this->screenshots->remove($image); throw $e; }
        $suggestion = ['id'=>$id] + $data;
        // The record is committed. Failures below must never invite another submission.
        try {
            $auditData = ['category'=>$data['category'],'page_url'=>$data['page_url'],'referrer_url'=>$data['referrer_url'],'has_screenshot'=>isset($image['path'])];
            if ($this->audit) { ($this->audit)($id,$data['user_id'],$auditData); }
            else { Audit::log('improvement_suggestion.created',$data['user_id'],'improvement_suggestion',(string)$id,$auditData); }
        } catch (Throwable $e) { error_log('Improvement suggestion audit failed for #'.$id.': '.$e->getMessage()); }
        $flags = ['improvement_saved'=>1];
        foreach (['sysadmins'=>'improvement_mail_failed','submitter'=>'improvement_confirmation_failed'] as $kind=>$flag) {
            try {
                $result = $this->notify ? ($this->notify)($kind,$pdo,$suggestion,$context)
                    : ImprovementSuggestionNotificationService::$kind($pdo,$suggestion,context:$context);
                if (empty($result['sent'])) { $flags[$flag] = 1; }
            } catch (Throwable $e) {
                $flags[$flag] = 1;
                error_log('Improvement suggestion '.$kind.' notification failed for #'.$id.': '.$e->getMessage());
            }
        }
        if ($warning !== '') { $flags['improvement_screenshot_failed'] = 1; }
        return ['id'=>$id,'flags'=>$flags];
    }
}
