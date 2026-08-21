<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class NewsletterService
{
    private const MAX_IMPORT_ROWS = 50000;
    private const BLOCK_TYPES = ['heading', 'text', 'button', 'divider'];
    private array $attachmentCache = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function dashboard(): array
    {
        $lists = $this->pdo->query('SELECT l.*,COUNT(DISTINCT c.id) campaign_count FROM newsletter_recipient_lists l LEFT JOIN newsletter_campaigns c ON c.list_id=l.id GROUP BY l.id ORDER BY l.id DESC LIMIT 50')->fetchAll() ?: [];
        $campaigns = $this->pdo->query('SELECT c.*,l.name list_name FROM newsletter_campaigns c LEFT JOIN newsletter_recipient_lists l ON l.id=c.list_id ORDER BY c.id DESC LIMIT 50')->fetchAll() ?: [];
        return ['lists' => $lists, 'campaigns' => $campaigns];
    }

    public function settings(): array
    {
        return [
            'hourly_limit' => max(1, min(10000, (int)\offer_setting_value('newsletter_send_limit_per_hour', '100'))),
            'batch_size' => max(1, min(100, (int)\offer_setting_value('newsletter_send_batch_size', '10'))),
            'show_logo' => \offer_setting_value('newsletter_show_logo', '1') === '1',
            'header_title' => \offer_setting_value('newsletter_header_title', 'Wenzel Logistics'),
            'header_text' => \offer_setting_value('newsletter_header_text', ''),
            'footer_text' => \offer_setting_value('newsletter_footer_text', 'Wenzel Logistics · Transport und Logistik'),
            'info_header_text' => \offer_setting_value('newsletter_info_header_text', ''),
            'info_footer_text' => \offer_setting_value('newsletter_info_footer_text', "Freundliche Grüße\nWenzel Logistics"),
        ];
    }

    public function saveSettings(array $input): array
    {
        $hourlyLimit = max(1, min(10000, (int)($input['hourly_limit'] ?? 100)));
        $batchSize = max(1, min(100, (int)($input['batch_size'] ?? 10)));
        $showLogo = !empty($input['show_logo']);
        $headerTitle = mb_substr(trim((string)($input['header_title'] ?? '')), 0, 190);
        $headerText = mb_substr(trim((string)($input['header_text'] ?? '')), 0, 1000);
        $footerText = mb_substr(trim((string)($input['footer_text'] ?? '')), 0, 2000);
        $infoHeaderText = mb_substr(trim((string)($input['info_header_text'] ?? '')), 0, 1000);
        $infoFooterText = mb_substr(trim((string)($input['info_footer_text'] ?? '')), 0, 2000);
        \wenzel_offer_setting_save('newsletter_send_limit_per_hour', (string)$hourlyLimit, 'number', 'Newsletter-Mails pro Stunde', 'Globales Versandlimit innerhalb eines rollierenden 60-Minuten-Fensters.');
        \wenzel_offer_setting_save('newsletter_send_batch_size', (string)$batchSize, 'number', 'Newsletter-Batchgröße', 'Maximale Anzahl E-Mails pro Queue-Lauf.');
        \wenzel_offer_setting_save('newsletter_show_logo', $showLogo ? '1' : '0', 'bool', 'Logo im Newsletter-Header', 'Zeigt das zentral gepflegte Logo im Newsletter-Header.');
        \wenzel_offer_setting_save('newsletter_header_title', $headerTitle, 'text', 'Newsletter-Header Titel', 'Grundtitel für klassische und kompakte Newsletter.');
        \wenzel_offer_setting_save('newsletter_header_text', $headerText, 'text', 'Newsletter-Header Zusatztext', 'Optionaler Zusatztext im Newsletter-Header.');
        \wenzel_offer_setting_save('newsletter_footer_text', $footerText, 'text', 'Newsletter-Footer', 'Text oberhalb des technisch verpflichtenden Abmeldelinks.');
        \wenzel_offer_setting_save('newsletter_info_header_text', $infoHeaderText, 'text', 'Info-Mail Header', 'Optionaler schlichter Kopftext für Info-Mails.');
        \wenzel_offer_setting_save('newsletter_info_footer_text', $infoFooterText, 'text', 'Info-Mail Footer', 'Schlichter Abschluss einer regulären Info-Mail ohne Abmeldung.');
        return ['hourly_limit'=>$hourlyLimit,'batch_size'=>$batchSize,'show_logo'=>$showLogo];
    }

    public function queueOverview(): array
    {
        $settings = $this->settings();
        $sent = (int)($this->pdo->query("SELECT COUNT(*) FROM newsletter_deliveries WHERE status='sent' AND sent_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)")->fetchColumn() ?: 0);
        $pending = (int)($this->pdo->query("SELECT COUNT(*) FROM newsletter_deliveries WHERE status IN ('pending','sending')")->fetchColumn() ?: 0);
        return ['hourly_limit'=>(int)$settings['hourly_limit'],'batch_size'=>(int)$settings['batch_size'],'sent_last_hour'=>$sent,'remaining_this_hour'=>max(0,(int)$settings['hourly_limit']-$sent),'pending'=>$pending];
    }

    public function processQueue(): array
    {
        $lock = $this->pdo->query("SELECT GET_LOCK('weconnect_newsletter_queue',0)");
        if (!$lock || (int)$lock->fetchColumn() !== 1) {
            return $this->queueOverview() + ['processed'=>0,'rate_limited'=>false,'busy'=>true];
        }
        try {
            $this->pdo->exec("UPDATE newsletter_deliveries SET status='pending',updated_at=NOW() WHERE status='sending' AND updated_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
            $queue = $this->queueOverview();
            $available = min((int)$queue['batch_size'], (int)$queue['remaining_this_hour']);
            if ($available < 1) { return $queue + ['processed'=>0,'rate_limited'=>true,'busy'=>false]; }
            $campaign = $this->pdo->query("SELECT id FROM newsletter_campaigns WHERE status IN ('queued','sending') ORDER BY queued_at,id LIMIT 1")->fetch();
            if (!$campaign) { return $queue + ['processed'=>0,'rate_limited'=>false,'busy'=>false]; }
            $before = $this->progress((int)$campaign['id']);
            $progress = $this->processBatch((int)$campaign['id'], $available, false);
            return $this->queueOverview() + [
                'processed'=>max(0,(int)$progress['sent']+(int)$progress['failed']-(int)$before['sent']-(int)$before['failed']),
                'campaign_id'=>(int)$campaign['id'],
                'campaign_progress'=>$progress,
                'rate_limited'=>false,
                'busy'=>false,
            ];
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('weconnect_newsletter_queue')");
        }
    }

    public function filterOptions(): array
    {
        $countries = $this->pdo->query("SELECT DISTINCT country_code FROM customers WHERE TRIM(COALESCE(country_code,''))<>'' ORDER BY country_code")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $languages = $this->pdo->query("SELECT DISTINCT language_code FROM customers WHERE TRIM(COALESCE(language_code,''))<>'' ORDER BY language_code")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $departments = $this->pdo->query("SELECT DISTINCT department FROM customer_contacts WHERE TRIM(COALESCE(department,''))<>'' ORDER BY department")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $tags = [];
        if (\db_table_exists($this->pdo, 'customer_tags')) {
            $tags = $this->pdo->query('SELECT id,name FROM customer_tags WHERE is_active=1 ORDER BY sort_order,name')->fetchAll() ?: [];
        }
        return compact('countries', 'languages', 'departments', 'tags');
    }

    public function createCustomerList(array $input, int $userId): array
    {
        $name = $this->required($input['name'] ?? '', 'Bitte eine Bezeichnung für die Empfängerliste eingeben.', 190);
        $filters = [
            'customer_status' => $this->allowed($input['customer_status'] ?? 'active', ['active', 'inactive', 'blocked', 'archived', ''], 'active'),
            'customer_type' => $this->allowed($input['customer_type'] ?? '', ['customer', 'prospect', 'partner', 'other', ''], ''),
            'country_code' => strtoupper(mb_substr(trim((string)($input['country_code'] ?? '')), 0, 8)),
            'language_code' => strtolower(mb_substr(trim((string)($input['language_code'] ?? '')), 0, 8)),
            'department' => mb_substr(trim((string)($input['department'] ?? '')), 0, 150),
            'tag_id' => max(0, (int)($input['tag_id'] ?? 0)),
            'primary_only' => !empty($input['primary_only']),
            'include_company_email' => !empty($input['include_company_email']),
        ];
        $recipients = $this->customerRecipients($filters);
        return $this->storeList($name, 'customers', $filters, null, $recipients, $userId);
    }

    public function createExcelList(array $file, string $name, int $userId): array
    {
        $name = $this->required($name, 'Bitte eine Bezeichnung für die Empfängerliste eingeben.', 190);
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $size = (int)($file['size'] ?? 0);
        $filename = mb_substr(basename((string)($file['name'] ?? 'Import.xlsx')), 0, 255);
        $path = (string)($file['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || $path === '' || !is_file($path)) {
            throw new RuntimeException('Die Excel-Datei konnte nicht hochgeladen werden.');
        }
        if ($size < 1 || $size > SpreadsheetWorkbookService::MAX_FILE_SIZE || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new RuntimeException('Bitte eine .xlsx-Datei mit maximal 20 MB hochladen.');
        }

        $inspection = (new SpreadsheetWorkbookService())->inspect($path);
        $headerRow = (int)$inspection['header_row'];
        $rows = (array)$inspection['rows'];
        $headers = (array)($rows[$headerRow] ?? []);
        $mapping = $this->importColumnMapping($headers);
        if (!isset($mapping['email'])) {
            throw new RuntimeException('Keine E-Mail-Spalte erkannt. Verwenden Sie eine Überschrift wie „E-Mail“ oder „Email“.');
        }
        $recipients = [];
        foreach ($rows as $rowNumber => $row) {
            if ((int)$rowNumber <= $headerRow) { continue; }
            if (count($recipients) >= self::MAX_IMPORT_ROWS) {
                throw new RuntimeException('Die Excel-Liste darf höchstens '.number_format(self::MAX_IMPORT_ROWS, 0, ',', '.').' Empfänger enthalten.');
            }
            $email = $this->normalizeEmail($row[$mapping['email']] ?? '');
            if ($email === '') { continue; }
            $recipients[] = [
                'email' => $email,
                'first_name' => $this->cell($row, $mapping, 'first_name', 120),
                'last_name' => $this->cell($row, $mapping, 'last_name', 120),
                'company_name' => $this->cell($row, $mapping, 'company_name', 255),
                'country_code' => strtoupper($this->cell($row, $mapping, 'country_code', 8)),
                'language_code' => strtolower($this->cell($row, $mapping, 'language_code', 8)),
                'department' => $this->cell($row, $mapping, 'department', 150),
                'source' => 'excel',
            ];
        }
        if ($recipients === []) {
            throw new RuntimeException('Die Excel-Datei enthält keine gültigen E-Mail-Adressen.');
        }
        return $this->storeList($name, 'excel', ['header_row' => $headerRow, 'mapping' => $mapping], $filename, $recipients, $userId);
    }

    public function lists(): array
    {
        return $this->pdo->query('SELECT * FROM newsletter_recipient_lists ORDER BY name,id')->fetchAll() ?: [];
    }

    public function findList(int $id, bool $withRecipients = false): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM newsletter_recipient_lists WHERE id=:id LIMIT 1');
        $statement->execute([':id' => $id]);
        $list = $statement->fetch() ?: null;
        if ($list && $withRecipients) {
            $rows = $this->pdo->prepare('SELECT * FROM newsletter_recipients WHERE list_id=:id ORDER BY status,email LIMIT 500');
            $rows->execute([':id' => $id]);
            $list['recipients'] = $rows->fetchAll() ?: [];
        }
        return $list;
    }

    public function saveCampaign(array $input, int $userId): array
    {
        $id = max(0, (int)($input['id'] ?? 0));
        $title = $this->required($input['title'] ?? '', 'Bitte einen internen Kampagnennamen eingeben.', 190);
        $subject = $this->required($input['subject'] ?? '', 'Bitte einen Betreff eingeben.', 255);
        $designStyle = $this->allowed($input['design_style'] ?? 'newsletter_classic', ['newsletter_classic','newsletter_compact','info_mail'], 'newsletter_classic');
        $recipientMode = $this->allowed($input['recipient_mode'] ?? 'list', ['list','direct'], 'list');
        $listId = max(0, (int)($input['list_id'] ?? 0));
        $directRecipients = [];
        if ($recipientMode === 'direct') {
            $listId = 0;
            $directRecipients = $this->directRecipients((string)($input['direct_recipients'] ?? ''));
            if ($directRecipients === []) { throw new RuntimeException('Bitte mindestens eine gültige Empfängeradresse eingeben.'); }
        } elseif (!$this->findList($listId)) {
            throw new RuntimeException('Bitte eine gültige Empfängerliste auswählen.');
        }
        $blocks = $this->normalizeBlocks((string)($input['content_json'] ?? ''));
        $previewText = mb_substr(trim((string)($input['preview_text'] ?? '')), 0, 255);
        $senderName = mb_substr(trim((string)($input['sender_name'] ?? '')), 0, 190);
        $replyTo = $this->normalizeEmail($input['reply_to'] ?? '');
        if (trim((string)($input['reply_to'] ?? '')) !== '' && $replyTo === '') { throw new RuntimeException('Die Reply-To-Adresse ist ungültig.'); }

        if ($id > 0) {
            $existing = $this->findCampaign($id);
            if (!$existing) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
            if ((string)$existing['status'] !== 'draft') { throw new RuntimeException('Nur Entwürfe können bearbeitet werden.'); }
            $statement = $this->pdo->prepare('UPDATE newsletter_campaigns SET title=:title,subject=:subject,preview_text=:preview,list_id=:list_id,recipient_mode=:mode,design_style=:design,direct_recipients_json=:direct,content_json=:content,sender_name=:sender,reply_to=:reply,updated_by=:user,updated_at=NOW() WHERE id=:id');
            $statement->execute([':title'=>$title,':subject'=>$subject,':preview'=>$previewText ?: null,':list_id'=>$listId ?: null,':mode'=>$recipientMode,':design'=>$designStyle,':direct'=>$directRecipients ? $this->json($directRecipients) : null,':content'=>$this->json($blocks),':sender'=>$senderName ?: null,':reply'=>$replyTo ?: null,':user'=>$userId ?: null,':id'=>$id]);
        } else {
            $statement = $this->pdo->prepare('INSERT INTO newsletter_campaigns (title,subject,preview_text,list_id,recipient_mode,design_style,direct_recipients_json,content_json,sender_name,reply_to,status,created_by,updated_by,created_at,updated_at) VALUES (:title,:subject,:preview,:list_id,:mode,:design,:direct,:content,:sender,:reply,"draft",:user,:user,NOW(),NOW())');
            $statement->execute([':title'=>$title,':subject'=>$subject,':preview'=>$previewText ?: null,':list_id'=>$listId ?: null,':mode'=>$recipientMode,':design'=>$designStyle,':direct'=>$directRecipients ? $this->json($directRecipients) : null,':content'=>$this->json($blocks),':sender'=>$senderName ?: null,':reply'=>$replyTo ?: null,':user'=>$userId ?: null]);
            $id = $this->insertIdForTable('newsletter_campaigns');
        }
        return $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne konnte nicht gespeichert werden.');
    }

    public function findCampaign(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT c.*,l.name list_name,l.recipient_count list_recipient_count FROM newsletter_campaigns c LEFT JOIN newsletter_recipient_lists l ON l.id=c.list_id WHERE c.id=:id LIMIT 1');
        $statement->execute([':id'=>$id]);
        $campaign = $statement->fetch() ?: null;
        if ($campaign) {
            $campaign['blocks'] = json_decode((string)$campaign['content_json'], true) ?: [];
            $campaign['direct_recipients'] = json_decode((string)($campaign['direct_recipients_json'] ?? ''), true) ?: [];
            $attachments = $this->pdo->prepare('SELECT * FROM newsletter_campaign_attachments WHERE campaign_id=:id ORDER BY id');
            $attachments->execute([':id'=>$id]);
            $campaign['attachments'] = $attachments->fetchAll() ?: [];
        }
        return $campaign;
    }

    public function testCampaign(int $id, string $email): void
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        $email = $this->normalizeEmail($email);
        if ($email === '') { throw new RuntimeException('Bitte eine gültige Test-E-Mail-Adresse eingeben.'); }
        $recipient = ['email'=>$email,'first_name'=>'Max','last_name'=>'Mustermann','company_name'=>'Musterfirma','unsubscribe_token'=>'test'];
        $this->sendMail($campaign, $recipient, true);
    }

    public function queueCampaign(int $id): array
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)$campaign['status'] !== 'draft') { throw new RuntimeException('Diese Kampagne wurde bereits zum Versand übergeben.'); }
        $this->pdo->beginTransaction();
        try {
            $infoMail = (string)($campaign['design_style'] ?? '') === 'info_mail';
            if ((string)($campaign['recipient_mode'] ?? 'list') === 'direct') {
                $insert = $this->pdo->prepare('INSERT IGNORE INTO newsletter_deliveries (campaign_id,recipient_id,email,first_name,last_name,company_name,unsubscribe_token,status,created_at,updated_at) VALUES (:campaign,NULL,:email,:first,:last,:company,:token,:status,NOW(),NOW())');
                $suppression = $this->pdo->prepare('SELECT 1 FROM newsletter_suppressions WHERE email=:email LIMIT 1');
                foreach ((array)$campaign['direct_recipients'] as $recipient) {
                    $suppression->execute([':email'=>$recipient['email']]);
                    $insert->execute([':campaign'=>$id,':email'=>$recipient['email'],':first'=>$recipient['first_name'] ?: null,':last'=>$recipient['last_name'] ?: null,':company'=>$recipient['company_name'] ?: null,':token'=>$infoMail ? null : bin2hex(random_bytes(32)),':status'=>(!$infoMail && $suppression->fetchColumn()) ? 'suppressed' : 'pending']);
                }
            } else {
                $statusSql = $infoMail ? 'CASE WHEN r.status<>"invalid" THEN "pending" ELSE "suppressed" END' : 'CASE WHEN s.id IS NULL AND r.status="active" THEN "pending" ELSE "suppressed" END';
                $insert = $this->pdo->prepare('INSERT IGNORE INTO newsletter_deliveries (campaign_id,recipient_id,email,first_name,last_name,company_name,unsubscribe_token,status,created_at,updated_at) SELECT :campaign,r.id,r.email,r.first_name,r.last_name,r.company_name,IF(:info=1,NULL,r.unsubscribe_token),'.$statusSql.',NOW(),NOW() FROM newsletter_recipients r LEFT JOIN newsletter_suppressions s ON s.email=LOWER(TRIM(r.email)) WHERE r.list_id=:list_id');
                $insert->execute([':campaign'=>$id,':info'=>$infoMail ? 1 : 0,':list_id'=>(int)$campaign['list_id']]);
            }
            $count = $this->pdo->prepare('SELECT COUNT(*) FROM newsletter_deliveries WHERE campaign_id=:id AND status="pending"');
            $count->execute([':id'=>$id]);
            $recipientCount = (int)$count->fetchColumn();
            if ($recipientCount < 1) { throw new RuntimeException('Die Kampagne enthält keine versandfähigen Empfänger.'); }
            $update = $this->pdo->prepare('UPDATE newsletter_campaigns SET status="queued",recipient_count=:count,queued_at=NOW(),updated_at=NOW() WHERE id=:id');
            $update->execute([':count'=>$recipientCount,':id'=>$id]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $exception;
        }
        return $this->findCampaign($id) ?? $campaign;
    }

    public function processBatch(int $id, int $limit = 10, bool $applyRateLimit = true): array
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if (!in_array((string)$campaign['status'], ['queued','sending'], true)) { return $this->progress($id); }
        if ($applyRateLimit) {
            $queue = $this->queueOverview();
            $limit = min($limit, (int)$queue['batch_size'], (int)$queue['remaining_this_hour']);
            if ($limit < 1) { return $this->progress($id) + ['rate_limited'=>true]; }
        }
        if ((string)($campaign['design_style'] ?? '') !== 'info_mail') {
            $this->pdo->prepare('UPDATE newsletter_deliveries d JOIN newsletter_recipients r ON r.id=d.recipient_id LEFT JOIN newsletter_suppressions s ON s.email=LOWER(TRIM(d.email)) SET d.status="suppressed",d.updated_at=NOW() WHERE d.campaign_id=:id AND d.status="pending" AND (s.id IS NOT NULL OR r.status<>"active")')->execute([':id'=>$id]);
        }
        $this->pdo->prepare('UPDATE newsletter_campaigns SET status="sending",updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
        $suppressionClause = (string)($campaign['design_style'] ?? '') === 'info_mail' ? '' : ' AND s.id IS NULL';
        $statement = $this->pdo->prepare('SELECT d.id delivery_id,d.email,d.first_name,d.last_name,d.company_name,COALESCE(d.unsubscribe_token,r.unsubscribe_token) unsubscribe_token FROM newsletter_deliveries d LEFT JOIN newsletter_recipients r ON r.id=d.recipient_id LEFT JOIN newsletter_suppressions s ON s.email=LOWER(TRIM(d.email)) WHERE d.campaign_id=:id AND d.status="pending"'.$suppressionClause.' ORDER BY d.id LIMIT '.max(1, min(25, $limit)));
        $statement->execute([':id'=>$id]);
        foreach ($statement->fetchAll() ?: [] as $recipient) {
            $deliveryId = (int)$recipient['delivery_id'];
            $this->pdo->prepare('UPDATE newsletter_deliveries SET status="sending",attempt_count=attempt_count+1,updated_at=NOW() WHERE id=:id AND status="pending"')->execute([':id'=>$deliveryId]);
            try {
                $this->sendMail($campaign, $recipient);
                $this->pdo->prepare('UPDATE newsletter_deliveries SET status="sent",sent_at=NOW(),error_message=NULL,updated_at=NOW() WHERE id=:id')->execute([':id'=>$deliveryId]);
            } catch (Throwable $exception) {
                $this->pdo->prepare('UPDATE newsletter_deliveries SET status="failed",error_message=:error,updated_at=NOW() WHERE id=:id')->execute([':error'=>mb_substr($exception->getMessage(),0,4000),':id'=>$deliveryId]);
            }
        }
        $progress = $this->progress($id);
        if ((int)$progress['pending'] === 0) {
            $status = (int)$progress['sent'] > 0 ? 'sent' : 'failed';
            $this->pdo->prepare('UPDATE newsletter_campaigns SET status=:status,sent_count=:sent,failed_count=:failed,sent_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([':status'=>$status,':sent'=>(int)$progress['sent'],':failed'=>(int)$progress['failed'],':id'=>$id]);
            $progress['status'] = $status;
        }
        return $progress;
    }

    public function progress(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT c.status,COUNT(d.id) total,SUM(d.status="pending" OR d.status="sending") pending,SUM(d.status="sent") sent,SUM(d.status="failed") failed,SUM(d.status="suppressed") suppressed FROM newsletter_campaigns c LEFT JOIN newsletter_deliveries d ON d.campaign_id=c.id WHERE c.id=:id GROUP BY c.id');
        $statement->execute([':id'=>$id]);
        $row = $statement->fetch() ?: ['status'=>'draft','total'=>0,'pending'=>0,'sent'=>0,'failed'=>0,'suppressed'=>0];
        foreach (['total','pending','sent','failed','suppressed'] as $key) { $row[$key] = (int)($row[$key] ?? 0); }
        return $row;
    }

    public function previewHtml(array $campaign, ?array $recipient = null): string
    {
        $recipient ??= ['first_name'=>'Max','last_name'=>'Mustermann','company_name'=>'Musterfirma','unsubscribe_token'=>'preview'];
        $senderName = trim((string)($campaign['sender_name'] ?? '')) ?: trim((string)\offer_setting_value('offer_mail_from_name', 'Wenzel Logistics'));
        $variables = $recipient + ['sender_name'=>$senderName];
        $parts = [];
        foreach ((array)($campaign['blocks'] ?? json_decode((string)($campaign['content_json'] ?? '[]'), true)) as $block) {
            $type = (string)($block['type'] ?? 'text');
            $text = $this->replaceVariables((string)($block['text'] ?? ''), $variables);
            if ($type === 'heading') { $parts[] = '<h2 style="margin:0 0 16px;font-size:24px;line-height:1.25;color:#111429">'.htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</h2>'; }
            elseif ($type === 'button') {
                $url = $this->safeUrl((string)($block['url'] ?? ''));
                if ($url !== '') { $parts[] = '<p style="margin:20px 0"><a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" style="display:inline-block;padding:12px 20px;background:#82BC21;color:#111429;text-decoration:none;font-weight:700;border-radius:4px">'.htmlspecialchars($text ?: 'Mehr erfahren', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</a></p>'; }
            } elseif ($type === 'divider') { $parts[] = '<hr style="border:0;border-top:1px solid #d9dde3;margin:24px 0">'; }
            else { $parts[] = '<div style="margin:0 0 16px;line-height:1.65;color:#252a35">'.nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</div>'; }
        }
        $designStyle = (string)($campaign['design_style'] ?? 'newsletter_classic');
        $design = $this->settings();
        $unsubscribeUrl = '#';
        if ($designStyle !== 'info_mail' && preg_match('/^[a-f0-9]{64}$/', (string)($recipient['unsubscribe_token'] ?? ''))) { $unsubscribeUrl = \wenzel_absolute_admin_url('/newsletter/unsubscribe?token='.rawurlencode((string)$recipient['unsubscribe_token']).'&campaign='.(int)($campaign['id'] ?? 0)); }
        $preview = trim((string)($campaign['preview_text'] ?? ''));
        if ($designStyle === 'info_mail') {
            $infoHeader = $this->designText((string)$design['info_header_text'], $variables, '0 0 20px');
            $infoFooter = $this->designText((string)$design['info_footer_text'], $variables, '28px 0 0');
            return '<!doctype html><html><body style="margin:0;background:#fff;font-family:Arial,sans-serif"><div style="display:none;max-height:0;overflow:hidden">'.htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div><div style="max-width:720px;padding:8px 0">'.$infoHeader.implode('', $parts).$infoFooter.'</div></body></html>';
        }
        $logo = !empty($design['show_logo']) ? '<img src="'.htmlspecialchars(\wenzel_absolute_admin_url('/asset/public-logo-dark'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" alt="" style="display:block;max-width:180px;max-height:52px;margin:0 0 16px">' : '';
        $headerTitle = htmlspecialchars($this->replaceVariables((string)$design['header_title'], $variables), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $headerText = $this->designText((string)$design['header_text'], $variables, '8px 0 0');
        $header = '<div style="margin:0 0 28px">'.$logo.($headerTitle !== '' ? '<div style="font-size:20px;font-weight:700;color:#111429">'.$headerTitle.'</div>' : '').$headerText.'</div>';
        $footerText = $this->designText((string)$design['footer_text'], $variables, '0 0 12px');
        $outerBackground = $designStyle === 'newsletter_compact' ? '#ffffff' : '#f5f5f5';
        $innerPadding = $designStyle === 'newsletter_compact' ? '20px' : '32px';
        return '<!doctype html><html><body style="margin:0;background:'.$outerBackground.';font-family:Arial,sans-serif"><div style="display:none;max-height:0;overflow:hidden">'.htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="640" cellspacing="0" cellpadding="0" style="max-width:640px;width:100%;background:#fff;border-radius:8px"><tr><td style="padding:'.$innerPadding.'">'.$header.implode('', $parts).'<div style="margin:32px 0 0;padding-top:16px;border-top:1px solid #d9dde3;font-size:12px;color:#697080">'.$footerText.'<div>Sie möchten diese Informationen nicht mehr erhalten? <a href="'.htmlspecialchars($unsubscribeUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">Newsletter abbestellen</a>.</div></div></td></tr></table></td></tr></table></body></html>';
    }

    public function unsubscribe(string $token, ?int $campaignId = null): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) { return false; }
        $statement = $this->pdo->prepare('SELECT email FROM newsletter_recipients WHERE unsubscribe_token=:token LIMIT 1');
        $statement->execute([':token'=>$token]);
        $email = $statement->fetchColumn();
        if (!$email) {
            $statement = $this->pdo->prepare('SELECT email FROM newsletter_deliveries WHERE unsubscribe_token=:token LIMIT 1');
            $statement->execute([':token'=>$token]);
            $email = $statement->fetchColumn();
        }
        if (!$email) { return false; }
        $normalized = strtolower(trim((string)$email));
        $this->pdo->prepare('INSERT INTO newsletter_suppressions (email,reason,source_campaign_id,created_at) VALUES (:email,"unsubscribe",:campaign,NOW()) ON DUPLICATE KEY UPDATE reason="unsubscribe"')->execute([':email'=>$normalized,':campaign'=>$campaignId ?: null]);
        $this->pdo->prepare('UPDATE newsletter_recipients SET status="suppressed" WHERE LOWER(TRIM(email))=:email')->execute([':email'=>$normalized]);
        $this->pdo->prepare('UPDATE newsletter_deliveries d JOIN newsletter_campaigns c ON c.id=d.campaign_id SET d.status="suppressed",d.updated_at=NOW() WHERE LOWER(TRIM(d.email))=:email AND d.status="pending" AND c.design_style<>"info_mail"')->execute([':email'=>$normalized]);
        return true;
    }

    public function saveAttachments(int $campaignId, array $files, array $removeIds, int $userId): void
    {
        $campaign = $this->findCampaign($campaignId) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)$campaign['status'] !== 'draft') { throw new RuntimeException('Anhänge können nur bei Entwürfen geändert werden.'); }
        $removeIds = array_values(array_unique(array_filter(array_map('intval', $removeIds), static fn(int $id): bool => $id > 0)));
        foreach ($removeIds as $attachmentId) {
            $statement = $this->pdo->prepare('SELECT storage_path FROM newsletter_campaign_attachments WHERE id=:id AND campaign_id=:campaign LIMIT 1');
            $statement->execute([':id'=>$attachmentId,':campaign'=>$campaignId]);
            $path = $statement->fetchColumn();
            if (!$path) { continue; }
            $this->pdo->prepare('DELETE FROM newsletter_campaign_attachments WHERE id=:id AND campaign_id=:campaign')->execute([':id'=>$attachmentId,':campaign'=>$campaignId]);
            $absolute = $this->attachmentAbsolutePath((string)$path);
            if (is_file($absolute)) { @unlink($absolute); }
        }

        $normalized = $this->normalizeUploads($files);
        if ($normalized === []) { return; }
        $existing = $this->pdo->prepare('SELECT COUNT(*),COALESCE(SUM(size_bytes),0) FROM newsletter_campaign_attachments WHERE campaign_id=:id');
        $existing->execute([':id'=>$campaignId]);
        [$existingCount,$existingSize] = array_map('intval', $existing->fetch(PDO::FETCH_NUM) ?: [0,0]);
        if ($existingCount + count($normalized) > 5) { throw new RuntimeException('Pro Kampagne sind maximal fünf Anhänge möglich.'); }

        $allowedExtensions = ['pdf','doc','docx','xls','xlsx','ppt','pptx','jpg','jpeg','png'];
        $allowedMimes = [
            'pdf'=>['application/pdf'], 'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'png'=>['image/png'],
            'doc'=>['application/msword','application/octet-stream'], 'xls'=>['application/vnd.ms-excel','application/octet-stream'],
            'ppt'=>['application/vnd.ms-powerpoint','application/octet-stream'],
            'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/zip','application/octet-stream'],
            'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip','application/octet-stream'],
            'pptx'=>['application/vnd.openxmlformats-officedocument.presentationml.presentation','application/zip','application/octet-stream'],
        ];
        $directory = dirname(__DIR__,2).'/storage/newsletters/'.$campaignId;
        if (!is_dir($directory) && !mkdir($directory,0770,true) && !is_dir($directory)) { throw new RuntimeException('Der Anhangsordner konnte nicht angelegt werden.'); }
        $totalSize = $existingSize;
        foreach ($normalized as $file) {
            if ((int)$file['error'] !== UPLOAD_ERR_OK || !is_file((string)$file['tmp_name'])) { throw new RuntimeException('Ein Anhang konnte nicht hochgeladen werden.'); }
            $size = (int)$file['size']; $totalSize += $size;
            if ($size < 1 || $size > 15*1024*1024 || $totalSize > 30*1024*1024) { throw new RuntimeException('Anhänge dürfen einzeln 15 MB und gemeinsam 30 MB nicht überschreiten.'); }
            $original = mb_substr(preg_replace('/[^\pL\pN._ -]+/u','_',basename((string)$file['name'])) ?: 'Anhang',0,255);
            $extension = strtolower(pathinfo($original,PATHINFO_EXTENSION));
            if (!in_array($extension,$allowedExtensions,true)) { throw new RuntimeException('Nicht unterstützter Anhangstyp: '.$extension); }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']) ?: 'application/octet-stream';
            if (!in_array($mime,$allowedMimes[$extension] ?? [],true)) { throw new RuntimeException('Dateiinhalt und Dateiendung des Anhangs stimmen nicht überein.'); }
            $stored = bin2hex(random_bytes(16)).'.'.$extension;
            $target = $directory.'/'.$stored;
            if (!move_uploaded_file((string)$file['tmp_name'],$target) && !copy((string)$file['tmp_name'],$target)) { throw new RuntimeException('Ein Anhang konnte nicht gespeichert werden.'); }
            $relative = 'newsletters/'.$campaignId.'/'.$stored;
            $insert = $this->pdo->prepare('INSERT INTO newsletter_campaign_attachments (campaign_id,original_name,storage_path,mime_type,size_bytes,created_by,created_at) VALUES (:campaign,:name,:path,:mime,:size,:user,NOW())');
            $insert->execute([':campaign'=>$campaignId,':name'=>$original,':path'=>$relative,':mime'=>$mime,':size'=>$size,':user'=>$userId ?: null]);
        }
    }

    private function customerRecipients(array $filters): array
    {
        $where = ["TRIM(COALESCE(cc.email,''))<>''", "cc.status='active'"];
        $params = [];
        foreach (['customer_status'=>'c.status','customer_type'=>'c.customer_type','country_code'=>'c.country_code','language_code'=>'c.language_code','department'=>'cc.department'] as $key=>$column) {
            if (($filters[$key] ?? '') !== '') { $where[] = $column.'=:'.$key; $params[':'.$key] = $filters[$key]; }
        }
        if (!empty($filters['primary_only'])) { $where[] = 'cc.is_primary=1'; }
        if ((int)($filters['tag_id'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM customer_tag_assignments cta WHERE cta.customer_id=c.id AND cta.tag_id=:tag_id)';
            $params[':tag_id'] = (int)$filters['tag_id'];
        }
        $sql = 'SELECT LOWER(TRIM(cc.email)) email,cc.first_name,cc.last_name,c.name company_name,c.country_code,c.language_code,cc.department,"customer_contact" source,c.id customer_id,cc.id customer_contact_id FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE '.implode(' AND ', $where);
        $statement = $this->pdo->prepare($sql); $statement->execute($params);
        $rows = $statement->fetchAll() ?: [];
        if (!empty($filters['include_company_email'])) {
            $companyWhere = array_values(array_filter($where, static fn(string $clause): bool => !str_contains($clause, 'cc.') && !str_contains($clause, 'customer_tag_assignments') || str_contains($clause, 'customer_tag_assignments')));
            $companyWhere[] = "TRIM(COALESCE(c.email,''))<>''";
            $companyParams = array_filter($params, static fn(string $key): bool => $key !== ':department', ARRAY_FILTER_USE_KEY);
            if ((int)($filters['tag_id'] ?? 0) > 0 && !in_array('EXISTS (SELECT 1 FROM customer_tag_assignments cta WHERE cta.customer_id=c.id AND cta.tag_id=:tag_id)', $companyWhere, true)) { $companyWhere[] = 'EXISTS (SELECT 1 FROM customer_tag_assignments cta WHERE cta.customer_id=c.id AND cta.tag_id=:tag_id)'; }
            $company = $this->pdo->prepare('SELECT LOWER(TRIM(c.email)) email,"" first_name,"" last_name,c.name company_name,c.country_code,c.language_code,"" department,"customer" source,c.id customer_id,NULL customer_contact_id FROM customers c WHERE '.implode(' AND ', $companyWhere));
            $company->execute($companyParams); $rows = array_merge($rows, $company->fetchAll() ?: []);
        }
        return $rows;
    }

    private function storeList(string $name, string $sourceType, array $filters, ?string $filename, array $recipients, int $userId): array
    {
        $deduplicated = [];
        foreach ($recipients as $recipient) {
            $email = $this->normalizeEmail($recipient['email'] ?? '');
            if ($email === '' || isset($deduplicated[$email])) { continue; }
            $recipient['email'] = $email;
            $deduplicated[$email] = $recipient;
        }
        if ($deduplicated === []) { throw new RuntimeException('Mit diesen Angaben wurden keine gültigen Empfänger gefunden.'); }
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare('INSERT INTO newsletter_recipient_lists (name,source_type,filter_json,source_filename,recipient_count,created_by,created_at,updated_at) VALUES (:name,:source,:filters,:filename,:count,:user,NOW(),NOW())');
            $statement->execute([':name'=>$name,':source'=>$sourceType,':filters'=>$this->json($filters),':filename'=>$filename,':count'=>count($deduplicated),':user'=>$userId ?: null]);
            $listId = $this->insertIdForTable('newsletter_recipient_lists');
            $suppressed = $this->pdo->prepare('SELECT 1 FROM newsletter_suppressions WHERE email=:email LIMIT 1');
            $insert = $this->pdo->prepare('INSERT INTO newsletter_recipients (list_id,customer_id,customer_contact_id,email,first_name,last_name,company_name,country_code,language_code,department,source,status,unsubscribe_token,created_at) VALUES (:list,:customer,:contact,:email,:first,:last,:company,:country,:language,:department,:source,:status,:token,NOW())');
            foreach ($deduplicated as $recipient) {
                $suppressed->execute([':email'=>$recipient['email']]);
                $insert->execute([
                    ':list'=>$listId, ':customer'=>($recipient['customer_id'] ?? 0) ?: null, ':contact'=>($recipient['customer_contact_id'] ?? 0) ?: null,
                    ':email'=>$recipient['email'], ':first'=>mb_substr(trim((string)($recipient['first_name'] ?? '')),0,120) ?: null,
                    ':last'=>mb_substr(trim((string)($recipient['last_name'] ?? '')),0,120) ?: null, ':company'=>mb_substr(trim((string)($recipient['company_name'] ?? '')),0,255) ?: null,
                    ':country'=>mb_substr(trim((string)($recipient['country_code'] ?? '')),0,8) ?: null, ':language'=>mb_substr(trim((string)($recipient['language_code'] ?? '')),0,8) ?: null,
                    ':department'=>mb_substr(trim((string)($recipient['department'] ?? '')),0,150) ?: null, ':source'=>$recipient['source'] ?? 'excel',
                    ':status'=>$suppressed->fetchColumn() ? 'suppressed' : 'active', ':token'=>bin2hex(random_bytes(32)),
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $exception;
        }
        return $this->findList($listId) ?? throw new RuntimeException('Die Empfängerliste konnte nicht gespeichert werden.');
    }

    private function insertIdForTable(string $table): int
    {
        // AuditedPDO erzeugt nach einem INSERT einen change_logs-Datensatz. Die normale
        // lastInsertId() kann deshalb bereits dessen ID statt der fachlichen ID liefern.
        $id = method_exists($this->pdo, 'lastInsertIdForTable')
            ? (int)$this->pdo->lastInsertIdForTable($table)
            : (int)$this->pdo->lastInsertId();
        if ($id <= 0) {
            throw new RuntimeException('Der neu angelegte Newsletter-Datensatz konnte nicht eindeutig bestimmt werden.');
        }
        return $id;
    }

    private function sendMail(array $campaign, array $recipient, bool $test = false): void
    {
        $fromEmail = trim((string)\offer_setting_value('offer_mail_from_email', 'angebote@wenzel-logistics.com'));
        $fromName = trim((string)($campaign['sender_name'] ?: \offer_setting_value('offer_mail_from_name', 'Wenzel Logistics')));
        $replyTo = trim((string)($campaign['reply_to'] ?: \offer_setting_value('offer_mail_reply_to_email', $fromEmail)));
        $variables = $recipient + ['sender_name'=>$fromName];
        $subject = $this->replaceVariables((string)$campaign['subject'], $variables);
        $html = $this->previewHtml($campaign, $variables);
        if ($test) { $subject = '[TEST] '.$subject; }
        $attachments = $this->mailAttachments((int)$campaign['id']);
        $sent = $attachments
            ? \wenzel_send_mail_with_attachments((string)$recipient['email'], $subject, $html, $fromEmail, $fromName, $replyTo, $attachments, '', '', true)
            : \wenzel_send_mail_text((string)$recipient['email'], $subject, $html, $fromEmail, $fromName, $replyTo, '', '', true);
        if (!$sent) {
            throw new RuntimeException('Die E-Mail konnte nicht an den Mailserver übergeben werden.');
        }
    }

    private function directRecipients(string $value): array
    {
        $recipients = [];
        foreach (preg_split('/[;,\r\n]+/', $value) ?: [] as $entry) {
            $entry = trim($entry); if ($entry === '') { continue; }
            $name = ''; $emailCandidate = $entry;
            if (preg_match('/^(.*?)<([^>]+)>$/', $entry, $matches)) { $name=trim($matches[1]," \t\n\r\0\x0B\""); $emailCandidate=trim($matches[2]); }
            $email = $this->normalizeEmail($emailCandidate); if ($email === '') { continue; }
            $nameParts = preg_split('/\s+/', $name, 2) ?: [];
            $recipients[$email] = ['email'=>$email,'first_name'=>(string)($nameParts[0] ?? ''),'last_name'=>(string)($nameParts[1] ?? ''),'company_name'=>''];
        }
        return array_values($recipients);
    }

    private function normalizeUploads(array $files): array
    {
        if (!isset($files['name'])) { return []; }
        if (!is_array($files['name'])) { return (int)($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$files]; }
        $normalized = [];
        foreach ($files['name'] as $index=>$name) {
            $error = (int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE); if ($error === UPLOAD_ERR_NO_FILE) { continue; }
            $normalized[] = ['name'=>$name,'type'=>$files['type'][$index] ?? '', 'tmp_name'=>$files['tmp_name'][$index] ?? '', 'error'=>$error, 'size'=>$files['size'][$index] ?? 0];
        }
        return $normalized;
    }

    private function mailAttachments(int $campaignId): array
    {
        if (isset($this->attachmentCache[$campaignId])) { return $this->attachmentCache[$campaignId]; }
        $statement = $this->pdo->prepare('SELECT original_name,storage_path,mime_type,size_bytes FROM newsletter_campaign_attachments WHERE campaign_id=:id ORDER BY id');
        $statement->execute([':id'=>$campaignId]); $attachments=[];
        foreach ($statement->fetchAll() ?: [] as $row) {
            $absolute=$this->attachmentAbsolutePath((string)$row['storage_path']);
            if (!is_file($absolute) || (int)filesize($absolute) !== (int)$row['size_bytes']) { throw new RuntimeException('Ein Kampagnenanhang fehlt oder wurde verändert.'); }
            $content=file_get_contents($absolute); if ($content===false) { throw new RuntimeException('Ein Kampagnenanhang konnte nicht gelesen werden.'); }
            $attachments[]=['name'=>(string)$row['original_name'],'mime'=>(string)$row['mime_type'],'content'=>$content];
        }
        return $this->attachmentCache[$campaignId]=$attachments;
    }

    private function attachmentAbsolutePath(string $relative): string
    {
        $relative=ltrim(str_replace('\\','/',$relative),'/');
        if (!preg_match('#^newsletters/[0-9]+/[a-f0-9]{32}\.[a-z0-9]+$#',$relative)) { throw new RuntimeException('Ungültiger Anhangspfad.'); }
        return dirname(__DIR__,2).'/storage/'.$relative;
    }

    private function normalizeBlocks(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) { throw new RuntimeException('Der Newsletter-Inhalt ist ungültig.'); }
        $blocks = [];
        foreach (array_slice($decoded, 0, 100) as $block) {
            if (!is_array($block)) { continue; }
            $type = $this->allowed($block['type'] ?? 'text', self::BLOCK_TYPES, 'text');
            $text = mb_substr(trim((string)($block['text'] ?? '')), 0, 10000);
            $url = $type === 'button' ? $this->safeUrl((string)($block['url'] ?? '')) : '';
            if ($type !== 'divider' && $text === '') { continue; }
            if ($type === 'button' && $url === '') { throw new RuntimeException('Ein Button benötigt eine gültige https://-Adresse.'); }
            $blocks[] = ['type'=>$type,'text'=>$text,'url'=>$url];
        }
        if ($blocks === []) { throw new RuntimeException('Bitte mindestens einen Inhaltsblock anlegen.'); }
        return $blocks;
    }

    private function importColumnMapping(array $headers): array
    {
        $aliases = [
            'email'=>['email','e-mail','mail','emailadresse','e-mail-adresse'], 'first_name'=>['vorname','firstname','first name'],
            'last_name'=>['nachname','lastname','last name','familienname'], 'company_name'=>['firma','firmenname','unternehmen','company','company name'],
            'country_code'=>['land','ländercode','laendercode','country','country code'], 'language_code'=>['sprache','sprachcode','language','language code'],
            'department'=>['abteilung','department'],
        ];
        $mapping = [];
        foreach ($headers as $column=>$header) {
            $normalized = mb_strtolower(trim((string)$header));
            foreach ($aliases as $field=>$names) { if (in_array($normalized, $names, true) && !isset($mapping[$field])) { $mapping[$field] = (int)$column; } }
        }
        return $mapping;
    }

    private function cell(array $row, array $mapping, string $field, int $length): string
    {
        return isset($mapping[$field]) ? mb_substr(trim((string)($row[$mapping[$field]] ?? '')), 0, $length) : '';
    }

    private function replaceVariables(string $text, array $recipient): string
    {
        return strtr($text, [
            '{vorname}'=>(string)($recipient['first_name'] ?? ''), '{nachname}'=>(string)($recipient['last_name'] ?? ''),
            '{firma}'=>(string)($recipient['company_name'] ?? ''), '{email}'=>(string)($recipient['email'] ?? ''),
            '{jahr}'=>date('Y'), '{absender}'=>(string)($recipient['sender_name'] ?? ''),
        ]);
    }

    private function designText(string $text, array $variables, string $margin): string
    {
        $text = $this->replaceVariables(trim($text), $variables);
        return $text === '' ? '' : '<div style="margin:'.$margin.';line-height:1.55">'.nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</div>';
    }

    private function safeUrl(string $url): string
    {
        $url = trim($url);
        return filter_var($url, FILTER_VALIDATE_URL) && str_starts_with(strtolower($url), 'https://') ? mb_substr($url,0,2000) : '';
    }

    private function normalizeEmail(mixed $email): string
    {
        $email = strtolower(trim((string)$email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email,0,320) : '';
    }

    private function required(mixed $value, string $message, int $length): string
    {
        $value = mb_substr(trim((string)$value), 0, $length);
        if ($value === '') { throw new RuntimeException($message); }
        return $value;
    }

    private function allowed(mixed $value, array $allowed, string $fallback): string
    {
        $value = (string)$value;
        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
