<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class NewsletterService
{
    private const MAX_IMPORT_ROWS = 50000;
    private const BLOCK_TYPES = ['heading', 'text', 'button', 'image', 'divider', 'signature'];
    private const SIGNATURE_VARIABLES = ['name','position','email','phone','mobile','office','company','website','url','logo_url','extra','photo_url'];
    private array $attachmentCache = [];

    public function __construct(private readonly PDO $pdo) {}

    public function dashboard(): array
    {
        $activeListWhere=\db_column_exists('newsletter_recipient_lists','archived_at') ? ' WHERE l.archived_at IS NULL' : '';
        $lists = $this->pdo->query('SELECT l.*,COUNT(DISTINCT c.id) campaign_count FROM newsletter_recipient_lists l LEFT JOIN newsletter_campaigns c ON c.list_id=l.id'.$activeListWhere.' GROUP BY l.id ORDER BY l.id DESC LIMIT 50')->fetchAll() ?: [];
        $campaigns = $this->pdo->query('SELECT c.*,l.name list_name FROM newsletter_campaigns c LEFT JOIN newsletter_recipient_lists l ON l.id=c.list_id ORDER BY c.id DESC LIMIT 50')->fetchAll() ?: [];
        return ['lists' => $lists, 'campaigns' => $campaigns];
    }

    public function settings(): array
    {
        return [
            'hourly_limit' => max(1, min(10000, (int)\offer_setting_value('newsletter_send_limit_per_hour', '100'))),
            'batch_size' => max(1, min(100, (int)\offer_setting_value('newsletter_send_batch_size', '10'))),
            'status_recipient_email' => $this->normalizeEmail(\offer_setting_value('newsletter_queue_status_recipient_email','weconnect@wenzel-logistics.com')) ?: 'weconnect@wenzel-logistics.com',
            'show_logo' => \offer_setting_value('newsletter_show_logo', '1') === '1',
            'header_title' => \offer_setting_value('newsletter_header_title', 'Wenzel Logistics'),
            'header_text' => \offer_setting_value('newsletter_header_text', ''),
            'footer_text' => \offer_setting_value('newsletter_footer_text', 'Wenzel Logistics · Transport und Logistik'),
            'info_header_text' => \offer_setting_value('newsletter_info_header_text', ''),
            'info_footer_text' => \offer_setting_value('newsletter_info_footer_text', ''),
        ];
    }

    public function saveSettings(array $input): array
    {
        $hourlyLimit = max(1, min(10000, (int)($input['hourly_limit'] ?? 100)));
        $batchSize = max(1, min(100, (int)($input['batch_size'] ?? 10)));
        $statusRecipientEmail=$this->normalizeEmail($input['status_recipient_email'] ?? '');
        if ($statusRecipientEmail === '') { throw new RuntimeException('Bitte eine gültige Empfängeradresse für die Newsletter-Statusmail eingeben.'); }
        $showLogo = !empty($input['show_logo']);
        $headerTitle = mb_substr(trim((string)($input['header_title'] ?? '')), 0, 190);
        $headerText = mb_substr(trim((string)($input['header_text'] ?? '')), 0, 1000);
        $footerText = mb_substr(trim((string)($input['footer_text'] ?? '')), 0, 2000);
        $infoHeaderText = mb_substr(trim((string)($input['info_header_text'] ?? '')), 0, 1000);
        $infoFooterText = mb_substr(trim((string)($input['info_footer_text'] ?? '')), 0, 2000);
        \wenzel_offer_setting_save('newsletter_send_limit_per_hour', (string)$hourlyLimit, 'number', 'Newsletter-Mails pro Stunde', 'Globales Versandlimit innerhalb eines rollierenden 60-Minuten-Fensters.');
        \wenzel_offer_setting_save('newsletter_send_batch_size', (string)$batchSize, 'number', 'Newsletter-Batchgröße', 'Maximale Anzahl E-Mails pro Queue-Lauf.');
        \wenzel_offer_setting_save('newsletter_queue_status_recipient_email',$statusRecipientEmail,'text','Empfänger der Newsletter-Statusmail','Erhält nach Abschluss oder Abbruch einer Newsletter-Queue eine einmalige Zusammenfassung.');
        \wenzel_offer_setting_save('newsletter_show_logo', $showLogo ? '1' : '0', 'bool', 'Logo im Newsletter-Header', 'Zeigt das zentral gepflegte Logo im Newsletter-Header.');
        \wenzel_offer_setting_save('newsletter_header_title', $headerTitle, 'text', 'Newsletter-Header Titel', 'Grundtitel für klassische und kompakte Newsletter.');
        \wenzel_offer_setting_save('newsletter_header_text', $headerText, 'text', 'Newsletter-Header Zusatztext', 'Optionaler Zusatztext im Newsletter-Header.');
        \wenzel_offer_setting_save('newsletter_footer_text', $footerText, 'text', 'Newsletter-Footer', 'Text oberhalb des technisch verpflichtenden Abmeldelinks.');
        \wenzel_offer_setting_save('newsletter_info_header_text', $infoHeaderText, 'text', 'Info-Mail Header', 'Optionaler schlichter Kopftext für Info-Mails.');
        \wenzel_offer_setting_save('newsletter_info_footer_text', $infoFooterText, 'text', 'Info-Mail Footer', 'Optionaler zentraler Zusatz unterhalb des kampagnenbezogenen Signaturbausteins.');
        return ['hourly_limit'=>$hourlyLimit,'batch_size'=>$batchSize,'status_recipient_email'=>$statusRecipientEmail,'show_logo'=>$showLogo];
    }

    public function queueOverview(): array
    {
        $settings = $this->settings();
        $sent = (int)($this->pdo->query("SELECT COUNT(*) FROM newsletter_deliveries WHERE status='sent' AND sent_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)")->fetchColumn() ?: 0);
        $pending = (int)($this->pdo->query("SELECT COUNT(*) FROM newsletter_deliveries WHERE status IN ('pending','sending')")->fetchColumn() ?: 0);
        $ready=$pending; $scheduledCampaigns=0; $nextScheduledAt=null;
        if ($this->campaignScheduleSchemaReady()) {
            $ready=(int)($this->pdo->query("SELECT COUNT(*) FROM newsletter_deliveries d INNER JOIN newsletter_campaigns c ON c.id=d.campaign_id WHERE d.status IN ('pending','sending') AND c.status IN ('queued','sending') AND (c.scheduled_at IS NULL OR c.scheduled_at<=NOW())")->fetchColumn() ?: 0);
            $scheduledCampaigns=(int)($this->pdo->query("SELECT COUNT(*) FROM newsletter_campaigns WHERE status='queued' AND scheduled_at>NOW()")->fetchColumn() ?: 0);
            $nextScheduledAt=$this->pdo->query("SELECT MIN(scheduled_at) FROM newsletter_campaigns WHERE status='queued' AND scheduled_at>NOW()")->fetchColumn() ?: null;
        }
        return ['hourly_limit'=>(int)$settings['hourly_limit'],'batch_size'=>(int)$settings['batch_size'],'sent_last_hour'=>$sent,'remaining_this_hour'=>max(0,(int)$settings['hourly_limit']-$sent),'pending'=>$pending,'ready'=>$ready,'scheduled_campaigns'=>$scheduledCampaigns,'next_scheduled_at'=>$nextScheduledAt];
    }

    public function processQueue(): array
    {
        $lock = $this->pdo->query("SELECT GET_LOCK('weconnect_newsletter_queue',0)");
        if (!$lock || (int)$lock->fetchColumn() !== 1) {
            return $this->queueOverview() + ['processed'=>0,'rate_limited'=>false,'busy'=>true];
        }
        try {
            $this->pdo->exec("UPDATE newsletter_deliveries SET status='pending',updated_at=NOW() WHERE status='sending' AND updated_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
            $this->processCompletionNotifications(5);
            $queue = $this->queueOverview();
            $available = min((int)$queue['batch_size'], (int)$queue['remaining_this_hour']);
            if ($available < 1) { return $queue + ['processed'=>0,'rate_limited'=>true,'busy'=>false]; }
            $scheduleClause=$this->campaignScheduleSchemaReady() ? " AND (scheduled_at IS NULL OR scheduled_at<=NOW()) ORDER BY COALESCE(scheduled_at,queued_at),queued_at,id" : ' ORDER BY queued_at,id';
            $campaign = $this->pdo->query("SELECT id FROM newsletter_campaigns WHERE status IN ('queued','sending')".$scheduleClause." LIMIT 1")->fetch();
            if (!$campaign) { return $queue + ['processed'=>0,'rate_limited'=>false,'busy'=>false]; }
            $before = $this->progress((int)$campaign['id']);
            $progress = $this->processBatch((int)$campaign['id'], $available, false);
            $this->notifyCampaignCompletion((int)$campaign['id']);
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
        $import=$this->excelImport($file);
        return $this->storeList($name, 'excel', $import['filters'], $import['filename'], $import['recipients'], $userId);
    }

    public function updateExcelList(int $id, string $name, array $file): array
    {
        $this->assertListManagementSchema();
        $list=$this->findList($id) ?? throw new RuntimeException('Die Empfängerliste wurde nicht gefunden.');
        if ((string)$list['source_type'] !== 'excel') { throw new RuntimeException('Nur importierte Excel-Listen können hier bearbeitet werden.'); }
        $name=$this->required($name,'Bitte eine Bezeichnung für die Empfängerliste eingeben.',190);
        $hasWorkbook=(int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$hasWorkbook) {
            $statement=$this->pdo->prepare('UPDATE newsletter_recipient_lists SET name=:name,updated_at=NOW() WHERE id=:id');
            $statement->execute([':name'=>$name,':id'=>$id]);
            return $this->findList($id,true) ?? throw new RuntimeException('Die Empfängerliste konnte nicht gespeichert werden.');
        }

        $import=$this->excelImport($file);
        $recipients=$this->deduplicateRecipients($import['recipients']);
        $this->pdo->beginTransaction();
        try {
            $update=$this->pdo->prepare('UPDATE newsletter_recipient_lists SET name=:name,filter_json=:filters,source_filename=:filename,recipient_count=:count,updated_at=NOW() WHERE id=:id');
            $update->execute([':name'=>$name,':filters'=>$this->json($import['filters']),':filename'=>$import['filename'],':count'=>count($recipients),':id'=>$id]);
            $this->pdo->prepare('DELETE FROM newsletter_recipients WHERE list_id=:id')->execute([':id'=>$id]);
            $this->insertListRecipients($id,$recipients);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $exception;
        }
        return $this->findList($id,true) ?? throw new RuntimeException('Die Empfängerliste konnte nicht gespeichert werden.');
    }

    public function deleteExcelList(int $id): array
    {
        $this->assertListManagementSchema();
        $list=$this->findList($id) ?? throw new RuntimeException('Die Empfängerliste wurde nicht gefunden.');
        if ((string)$list['source_type'] !== 'excel') { throw new RuntimeException('Nur importierte Excel-Listen können gelöscht werden.'); }
        $campaigns=$this->pdo->prepare('SELECT COUNT(*) FROM newsletter_campaigns WHERE list_id=:id');
        $campaigns->execute([':id'=>$id]);
        $campaignCount=(int)$campaigns->fetchColumn();
        if ($campaignCount > 0) {
            $this->pdo->prepare('UPDATE newsletter_recipient_lists SET archived_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
            return ['id'=>$id,'name'=>(string)$list['name'],'campaign_count'=>$campaignCount,'archived'=>true];
        }
        $this->pdo->prepare('DELETE FROM newsletter_recipient_lists WHERE id=:id')->execute([':id'=>$id]);
        return ['id'=>$id,'name'=>(string)$list['name'],'campaign_count'=>0,'archived'=>false];
    }

    public function lists(?int $includeArchivedId = null): array
    {
        if (\db_column_exists('newsletter_recipient_lists','archived_at')) {
            $statement=$this->pdo->prepare('SELECT * FROM newsletter_recipient_lists WHERE archived_at IS NULL'.($includeArchivedId ? ' OR id=:include_id' : '').' ORDER BY name,id');
            $statement->execute($includeArchivedId ? [':include_id'=>$includeArchivedId] : []);
            $lists=$statement->fetchAll() ?: [];
        } else {
            $lists=$this->pdo->query('SELECT * FROM newsletter_recipient_lists ORDER BY name,id')->fetchAll() ?: [];
        }
        $supported=['email','first_name','last_name','company_name','country_code','language_code','department'];
        $samples=[];
        if (\db_column_exists('newsletter_recipients','custom_fields_json')) {
            $sampleRows=$this->pdo->query('SELECT r.list_id,r.email,r.first_name,r.last_name,r.company_name,r.country_code,r.language_code,r.department,r.custom_fields_json FROM newsletter_recipients r INNER JOIN (SELECT list_id,MIN(id) id FROM newsletter_recipients WHERE status<>"invalid" GROUP BY list_id) first_recipient ON first_recipient.id=r.id')->fetchAll() ?: [];
            foreach ($sampleRows as $sample) {
                $sample['custom_fields']=json_decode((string)($sample['custom_fields_json'] ?? ''),true) ?: [];
                unset($sample['custom_fields_json']);
                $samples[(int)$sample['list_id']]=$sample;
            }
        }
        foreach ($lists as &$list) {
            $fields=['email'];
            $source=[];
            if ((string)($list['source_type'] ?? '') === 'customers') {
                $fields=$supported;
            } else {
                $source=json_decode((string)($list['filter_json'] ?? ''),true);
                $mapping=is_array($source['mapping'] ?? null) ? $source['mapping'] : [];
                foreach ($supported as $field) {
                    if ($field !== 'email' && array_key_exists($field,$mapping)) { $fields[]=$field; }
                }
            }
            $list['personalization_fields']=$fields;
            $list['personalization_custom_fields']=is_array($source['source_fields'] ?? null) ? array_values($source['source_fields']) : [];
            $list['personalization_sample']=$samples[(int)$list['id']] ?? [];
        }
        unset($list);
        return $lists;
    }

    public function senderOptions(int $userId): array
    {
        $user=['id'=>$userId,'name'=>'Angemeldeter Benutzer','email'=>'','signature_text'=>'','phone'=>'','mobile'=>''];
        $contacts=[];
        try {
            $userStatement=$this->pdo->prepare('SELECT u.id,u.name,u.email,COALESCE(NULLIF(u.signature_text,""),wc.signature_text) signature_text,wc.phone,wc.mobile FROM users u LEFT JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id WHERE u.id=:id LIMIT 1');
            $userStatement->execute([':id'=>$userId]);
            $user=$userStatement->fetch() ?: $user;
        } catch (Throwable $exception) {
            error_log('Newsletter sender user options fallback: '.$exception->getMessage());
            try {
                $userStatement=$this->pdo->prepare('SELECT id,name,email FROM users WHERE id=:id LIMIT 1');
                $userStatement->execute([':id'=>$userId]);
                $user=array_merge($user,$userStatement->fetch() ?: []);
            } catch (Throwable) {}
        }
        try { $contacts=$this->pdo->query("SELECT id,name,role_title,email,phone,mobile,signature_text FROM wenzel_contacts WHERE is_active=1 ORDER BY sort_order,name,id")->fetchAll() ?: []; }
        catch (Throwable $exception) { error_log('Newsletter sender contact options fallback: '.$exception->getMessage()); }
        $user['signature_values']=$this->signatureValues($user,$userId);
        $user['signature_html']=$this->centralSignatureHtml($user['signature_values']);
        $user['signature_values']['signature_html']=$user['signature_html'];
        foreach ($contacts as &$contact) {
            $contact['signature_values']=$this->signatureValues($contact,$this->linkedUserIdForContact((int)$contact['id']));
            $contact['signature_html']=$this->centralSignatureHtml($contact['signature_values']);
            $contact['signature_values']['signature_html']=$contact['signature_html'];
        }
        unset($contact);
        return ['senderUser'=>$user,'senderContacts'=>$contacts,'weconnectSender'=>$this->senderIdentity(['sender_mode'=>'weconnect'])];
    }

    public function images(bool $activeOnly = true): array
    {
        if (!\db_table_exists($this->pdo,'newsletter_images')) { return []; }
        $sql = 'SELECT * FROM newsletter_images'.($activeOnly ? ' WHERE is_active=1' : '').' ORDER BY created_at DESC,id DESC';
        $images = $this->pdo->query($sql)->fetchAll() ?: [];
        foreach ($images as &$image) { $image['url'] = $this->imageUrl((string)$image['public_token']); }
        unset($image);
        return $images;
    }

    public function saveImage(array $file, string $altText, int $userId): array
    {
        if (!\db_table_exists($this->pdo,'newsletter_images')) { throw new RuntimeException('Die Newsletter-Bildverwaltung ist noch nicht installiert. Bitte Migration 277 ausführen.'); }
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string)($file['tmp_name'] ?? ''))) {
            throw new RuntimeException('Das Bild konnte nicht hochgeladen werden.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size < 1 || $size > 8 * 1024 * 1024) { throw new RuntimeException('Bilder dürfen maximal 8 MB groß sein.'); }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']) ?: '';
        $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
        if (!isset($extensions[$mime])) { throw new RuntimeException('Erlaubt sind JPG-, PNG-, WEBP- und GIF-Bilder.'); }
        $dimensions = @getimagesize((string)$file['tmp_name']);
        if (!is_array($dimensions) || (int)($dimensions[0] ?? 0) < 1 || (int)($dimensions[1] ?? 0) < 1) {
            throw new RuntimeException('Die Bilddatei ist ungültig.');
        }
        $token = bin2hex(random_bytes(32));
        $relative = 'newsletters/images/'.$token.'.'.$extensions[$mime];
        $directory = dirname(__DIR__,2).'/storage/newsletters/images';
        if (!is_dir($directory) && !mkdir($directory,0770,true) && !is_dir($directory)) { throw new RuntimeException('Der Bildordner konnte nicht angelegt werden.'); }
        $target = dirname(__DIR__,2).'/storage/'.$relative;
        if (!move_uploaded_file((string)$file['tmp_name'],$target) && !copy((string)$file['tmp_name'],$target)) { throw new RuntimeException('Das Bild konnte nicht gespeichert werden.'); }
        try {
            $original = mb_substr(preg_replace('/[^\pL\pN._ -]+/u','_',basename((string)($file['name'] ?? 'Bild'))) ?: 'Bild',0,255);
            $statement = $this->pdo->prepare('INSERT INTO newsletter_images (public_token,original_name,storage_path,mime_type,size_bytes,width_px,height_px,alt_text,is_active,created_by,created_at,updated_at) VALUES (:token,:name,:path,:mime,:size,:width,:height,:alt,1,:user,NOW(),NOW())');
            $statement->execute([':token'=>$token,':name'=>$original,':path'=>$relative,':mime'=>$mime,':size'=>$size,':width'=>(int)$dimensions[0],':height'=>(int)$dimensions[1],':alt'=>mb_substr(trim($altText),0,255) ?: null,':user'=>$userId ?: null]);
            $id = $this->insertIdForTable('newsletter_images');
        } catch (Throwable $exception) {
            if (is_file($target)) { @unlink($target); }
            throw $exception;
        }
        $image = $this->findImage($id);
        if (!$image) { throw new RuntimeException('Das Bild konnte nicht registriert werden.'); }
        return $image;
    }

    public function archiveImage(int $id): void
    {
        if (!\db_table_exists($this->pdo,'newsletter_images')) { throw new RuntimeException('Die Newsletter-Bildverwaltung ist noch nicht installiert.'); }
        if ($id < 1) { throw new RuntimeException('Das Bild wurde nicht gefunden.'); }
        $statement = $this->pdo->prepare('UPDATE newsletter_images SET is_active=0,updated_at=NOW() WHERE id=:id AND is_active=1');
        $statement->execute([':id'=>$id]);
        if ($statement->rowCount() < 1) { throw new RuntimeException('Das Bild wurde nicht gefunden.'); }
    }

    public function publicImage(string $token): ?array
    {
        if (!\db_table_exists($this->pdo,'newsletter_images')) { return null; }
        if (!preg_match('/^[a-f0-9]{64}$/',$token)) { return null; }
        $statement = $this->pdo->prepare('SELECT * FROM newsletter_images WHERE public_token=:token LIMIT 1');
        $statement->execute([':token'=>$token]);
        $image = $statement->fetch() ?: null;
        if (!$image) { return null; }
        try { $image['absolute_path'] = $this->imageAbsolutePath((string)$image['storage_path']); }
        catch (RuntimeException) { return null; }
        return is_file((string)$image['absolute_path']) ? $image : null;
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
        if (!$this->campaignSenderSchemaReady()) { throw new RuntimeException('Die Newsletter-Absendersteuerung ist noch nicht installiert. Bitte Migration 278 ausführen.'); }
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
        $senderMode=$this->allowed($input['sender_mode'] ?? 'user',['user','contact','weconnect'],'user');
        $senderUserId=$senderMode==='user' ? $userId : 0;
        $senderContactId=$senderMode==='contact' ? max(0,(int)($input['sender_contact_id'] ?? 0)) : 0;
        if ($senderMode==='contact' && !$this->senderContact($senderContactId)) { throw new RuntimeException('Bitte einen gültigen Wenzel-Ansprechpartner als Absender auswählen.'); }
        if (trim((string)($input['reply_to'] ?? '')) !== '' && $replyTo === '') { throw new RuntimeException('Die Reply-To-Adresse ist ungültig.'); }

        if ($id > 0) {
            $existing = $this->findCampaign($id);
            if (!$existing) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
            if ((string)$existing['status'] !== 'draft') { throw new RuntimeException('Nur Entwürfe können bearbeitet werden.'); }
            $statement = $this->pdo->prepare('UPDATE newsletter_campaigns SET title=:title,subject=:subject,preview_text=:preview,list_id=:list_id,recipient_mode=:mode,design_style=:design,direct_recipients_json=:direct,content_json=:content,sender_name=:sender,reply_to=:reply,sender_mode=:sender_mode,sender_user_id=:sender_user,sender_contact_id=:sender_contact,sender_snapshot_json=NULL,updated_by=:user,updated_at=NOW() WHERE id=:id');
            $statement->execute([':title'=>$title,':subject'=>$subject,':preview'=>$previewText ?: null,':list_id'=>$listId ?: null,':mode'=>$recipientMode,':design'=>$designStyle,':direct'=>$directRecipients ? $this->json($directRecipients) : null,':content'=>$this->json($blocks),':sender'=>$senderName ?: null,':reply'=>$replyTo ?: null,':sender_mode'=>$senderMode,':sender_user'=>$senderUserId ?: null,':sender_contact'=>$senderContactId ?: null,':user'=>$userId ?: null,':id'=>$id]);
        } else {
            $statement = $this->pdo->prepare('INSERT INTO newsletter_campaigns (title,subject,preview_text,list_id,recipient_mode,design_style,direct_recipients_json,content_json,sender_name,reply_to,sender_mode,sender_user_id,sender_contact_id,status,created_by,updated_by,created_at,updated_at) VALUES (:title,:subject,:preview,:list_id,:mode,:design,:direct,:content,:sender,:reply,:sender_mode,:sender_user,:sender_contact,"draft",:created_by,:updated_by,NOW(),NOW())');
            $statement->execute([':title'=>$title,':subject'=>$subject,':preview'=>$previewText ?: null,':list_id'=>$listId ?: null,':mode'=>$recipientMode,':design'=>$designStyle,':direct'=>$directRecipients ? $this->json($directRecipients) : null,':content'=>$this->json($blocks),':sender'=>$senderName ?: null,':reply'=>$replyTo ?: null,':sender_mode'=>$senderMode,':sender_user'=>$senderUserId ?: null,':sender_contact'=>$senderContactId ?: null,':created_by'=>$userId ?: null,':updated_by'=>$userId ?: null]);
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

    public function duplicateCancelledCampaign(int $id, int $userId): array
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)$campaign['status'] !== 'cancelled') { throw new RuntimeException('Nur eine abgebrochene Kampagne kann als neuer Entwurf weiterbearbeitet werden.'); }
        $this->pdo->beginTransaction();
        try {
            $insert = $this->pdo->prepare('INSERT INTO newsletter_campaigns (title,subject,preview_text,list_id,recipient_mode,design_style,direct_recipients_json,content_json,sender_name,reply_to,sender_mode,sender_user_id,sender_contact_id,status,created_by,updated_by,created_at,updated_at) SELECT CONCAT(title," – Entwurf"),subject,preview_text,list_id,recipient_mode,design_style,direct_recipients_json,content_json,sender_name,reply_to,sender_mode,sender_user_id,sender_contact_id,"draft",:created_by,:updated_by,NOW(),NOW() FROM newsletter_campaigns WHERE id=:id AND status="cancelled"');
            $insert->execute([':created_by'=>$userId ?: null,':updated_by'=>$userId ?: null,':id'=>$id]);
            if ($insert->rowCount() !== 1) { throw new RuntimeException('Die abgebrochene Kampagne konnte nicht übernommen werden.'); }
            $draftId = $this->insertIdForTable('newsletter_campaigns');
            $attachments = $this->pdo->prepare('INSERT INTO newsletter_campaign_attachments (campaign_id,original_name,storage_path,mime_type,size_bytes,created_by,created_at) SELECT :draft_id,original_name,storage_path,mime_type,size_bytes,:created_by,NOW() FROM newsletter_campaign_attachments WHERE campaign_id=:source_id');
            $attachments->execute([':draft_id'=>$draftId,':created_by'=>$userId ?: null,':source_id'=>$id]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $exception;
        }
        return $this->findCampaign($draftId) ?? throw new RuntimeException('Der neue Kampagnenentwurf wurde nicht gefunden.');
    }

    public function testCampaign(int $id, string $email): void
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        $email = $this->normalizeEmail($email);
        if ($email === '') { throw new RuntimeException('Bitte eine gültige Test-E-Mail-Adresse eingeben.'); }
        $recipient = $this->sampleRecipientForCampaign($campaign);
        $recipient['email']=$email;
        $recipient['unsubscribe_token']='test';
        $this->sendMail($campaign, $recipient, true);
    }

    public function queueCampaign(int $id, string $scheduledAtInput = ''): array
    {
        if (!$this->campaignSenderSchemaReady()) { throw new RuntimeException('Die Newsletter-Absendersteuerung ist noch nicht installiert. Bitte Migration 278 ausführen.'); }
        if (!$this->campaignScheduleSchemaReady()) { throw new RuntimeException('Die zeitgesteuerte Newsletter-Queue ist noch nicht installiert. Bitte Migration 279 ausführen.'); }
        if (!\db_column_exists('newsletter_deliveries','custom_fields_json')) { throw new RuntimeException('Die vollständigen Newsletter-Datenquellen sind noch nicht installiert. Bitte Migration 282 ausführen.'); }
        $this->assertListManagementSchema();
        $scheduledAt=$this->normalizeScheduledAt($scheduledAtInput);
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if ((string)$campaign['status'] !== 'draft') { throw new RuntimeException('Diese Kampagne wurde bereits zum Versand übergeben.'); }
        // Die Signatur-/Absenderauflösung verwendet bestehende Schema-Kompatibilitätshelfer.
        // Deren DDL-Prüfungen dürfen wegen impliziter MySQL-Commits nie in der Queue-Transaktion laufen.
        $senderSnapshot=$this->senderIdentity($campaign);
        $this->pdo->beginTransaction();
        try {
            $infoMail = (string)($campaign['design_style'] ?? '') === 'info_mail';
            if ((string)($campaign['recipient_mode'] ?? 'list') === 'direct') {
                $insert = $this->pdo->prepare('INSERT IGNORE INTO newsletter_deliveries (campaign_id,recipient_id,email,first_name,last_name,company_name,country_code,language_code,department,custom_fields_json,unsubscribe_token,status,created_at,updated_at) VALUES (:campaign,NULL,:email,:first,:last,:company,NULL,NULL,NULL,NULL,:token,:status,NOW(),NOW())');
                $suppression = $this->pdo->prepare('SELECT 1 FROM newsletter_suppressions WHERE email=:email LIMIT 1');
                foreach ((array)$campaign['direct_recipients'] as $recipient) {
                    $suppression->execute([':email'=>$recipient['email']]);
                    $insert->execute([':campaign'=>$id,':email'=>$recipient['email'],':first'=>$recipient['first_name'] ?: null,':last'=>$recipient['last_name'] ?: null,':company'=>$recipient['company_name'] ?: null,':token'=>$infoMail ? null : bin2hex(random_bytes(32)),':status'=>(!$infoMail && $suppression->fetchColumn()) ? 'suppressed' : 'pending']);
                }
            } else {
                $statusSql = $infoMail ? 'CASE WHEN r.status<>"invalid" THEN "pending" ELSE "suppressed" END' : 'CASE WHEN s.id IS NULL AND r.status="active" THEN "pending" ELSE "suppressed" END';
                $insert = $this->pdo->prepare('INSERT IGNORE INTO newsletter_deliveries (campaign_id,recipient_id,email,first_name,last_name,company_name,country_code,language_code,department,custom_fields_json,unsubscribe_token,status,created_at,updated_at) SELECT :campaign,r.id,r.email,r.first_name,r.last_name,r.company_name,r.country_code,r.language_code,r.department,r.custom_fields_json,IF(:info=1,NULL,r.unsubscribe_token),'.$statusSql.',NOW(),NOW() FROM newsletter_recipients r LEFT JOIN newsletter_suppressions s ON s.email=LOWER(TRIM(r.email)) WHERE r.list_id=:list_id');
                $insert->execute([':campaign'=>$id,':info'=>$infoMail ? 1 : 0,':list_id'=>(int)$campaign['list_id']]);
            }
            $count = $this->pdo->prepare('SELECT COUNT(*) FROM newsletter_deliveries WHERE campaign_id=:id AND status="pending"');
            $count->execute([':id'=>$id]);
            $recipientCount = (int)$count->fetchColumn();
            if ($recipientCount < 1) { throw new RuntimeException('Die Kampagne enthält keine versandfähigen Empfänger.'); }
            $update = $this->pdo->prepare('UPDATE newsletter_campaigns SET status="queued",recipient_count=:count,sender_snapshot_json=:sender_snapshot,queued_at=NOW(),scheduled_at=:scheduled_at,updated_at=NOW() WHERE id=:id');
            $update->execute([':count'=>$recipientCount,':sender_snapshot'=>$this->json($senderSnapshot),':scheduled_at'=>$scheduledAt,':id'=>$id]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $exception;
        }
        return $this->findCampaign($id) ?? $campaign;
    }

    public function cancelCampaignQueue(int $id, int $userId): array
    {
        if (!\db_column_exists('newsletter_campaigns','cancelled_at') || !\db_column_exists('newsletter_campaigns','cancelled_by')) { throw new RuntimeException('Das Abbrechen der Newsletter-Queue ist noch nicht installiert. Bitte Migration 284 ausführen.'); }
        $this->pdo->beginTransaction();
        try {
            $lock=$this->pdo->prepare('SELECT status FROM newsletter_campaigns WHERE id=:id FOR UPDATE');
            $lock->execute([':id'=>$id]);
            $status=(string)($lock->fetchColumn() ?: '');
            if ($status === '') { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
            if (!in_array($status,['queued','sending'],true)) { throw new RuntimeException('Nur eine geplante oder laufende Versandqueue kann abgebrochen werden.'); }
            $cancelled=$this->pdo->prepare('UPDATE newsletter_deliveries SET status="cancelled",updated_at=NOW() WHERE campaign_id=:id AND status IN ("pending","sending")');
            $cancelled->execute([':id'=>$id]);
            $campaign=$this->pdo->prepare('UPDATE newsletter_campaigns SET status="cancelled",scheduled_at=NULL,cancelled_at=NOW(),cancelled_by=:user,updated_at=NOW() WHERE id=:id AND status IN ("queued","sending")');
            $campaign->execute([':user'=>$userId ?: null,':id'=>$id]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $exception;
        }
        $result=['campaign'=>$this->findCampaign($id),'cancelled_deliveries'=>$cancelled->rowCount()];
        $this->notifyCampaignCompletion($id);
        return $result;
    }

    public function processBatch(int $id, int $limit = 10, bool $applyRateLimit = true): array
    {
        $campaign = $this->findCampaign($id) ?? throw new RuntimeException('Die Kampagne wurde nicht gefunden.');
        if (!in_array((string)$campaign['status'], ['queued','sending'], true)) { return $this->progress($id); }
        if ($this->campaignScheduleSchemaReady() && trim((string)($campaign['scheduled_at'] ?? '')) !== '' && strtotime((string)$campaign['scheduled_at']) > time()) {
            return $this->progress($id) + ['scheduled'=>true,'scheduled_at'=>(string)$campaign['scheduled_at']];
        }
        if ($applyRateLimit) {
            $queue = $this->queueOverview();
            $limit = min($limit, (int)$queue['batch_size'], (int)$queue['remaining_this_hour']);
            if ($limit < 1) { return $this->progress($id) + ['rate_limited'=>true]; }
        }
        if ((string)($campaign['design_style'] ?? '') !== 'info_mail') {
            $this->pdo->prepare('UPDATE newsletter_deliveries d JOIN newsletter_recipients r ON r.id=d.recipient_id LEFT JOIN newsletter_suppressions s ON s.email=LOWER(TRIM(d.email)) SET d.status="suppressed",d.updated_at=NOW() WHERE d.campaign_id=:id AND d.status="pending" AND (s.id IS NOT NULL OR r.status<>"active")')->execute([':id'=>$id]);
        }
        $claimCampaign=$this->pdo->prepare('UPDATE newsletter_campaigns SET status="sending",updated_at=NOW() WHERE id=:id AND status IN ("queued","sending")');
        $claimCampaign->execute([':id'=>$id]);
        if ($claimCampaign->rowCount() < 1) {
            $currentStatus=$this->pdo->prepare('SELECT status FROM newsletter_campaigns WHERE id=:id');
            $currentStatus->execute([':id'=>$id]);
            if ((string)$currentStatus->fetchColumn() !== 'sending') { return $this->progress($id); }
        }
        $suppressionClause = (string)($campaign['design_style'] ?? '') === 'info_mail' ? '' : ' AND s.id IS NULL';
        $statement = $this->pdo->prepare('SELECT d.id delivery_id,d.email,d.first_name,d.last_name,d.company_name,COALESCE(d.country_code,r.country_code) country_code,COALESCE(d.language_code,r.language_code) language_code,COALESCE(d.department,r.department) department,COALESCE(d.custom_fields_json,r.custom_fields_json) custom_fields_json,COALESCE(d.unsubscribe_token,r.unsubscribe_token) unsubscribe_token FROM newsletter_deliveries d LEFT JOIN newsletter_recipients r ON r.id=d.recipient_id LEFT JOIN newsletter_suppressions s ON s.email=LOWER(TRIM(d.email)) WHERE d.campaign_id=:id AND d.status="pending"'.$suppressionClause.' ORDER BY d.id LIMIT '.max(1, min(25, $limit)));
        $statement->execute([':id'=>$id]);
        foreach ($statement->fetchAll() ?: [] as $recipient) {
            $deliveryId = (int)$recipient['delivery_id'];
            $claimDelivery=$this->pdo->prepare('UPDATE newsletter_deliveries SET status="sending",attempt_count=attempt_count+1,updated_at=NOW() WHERE id=:id AND status="pending"');
            $claimDelivery->execute([':id'=>$deliveryId]);
            if ($claimDelivery->rowCount() < 1) { continue; }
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
            $finish=$this->pdo->prepare('UPDATE newsletter_campaigns SET status=:status,sent_count=:sent,failed_count=:failed,sent_at=NOW(),updated_at=NOW() WHERE id=:id AND status="sending"');
            $finish->execute([':status'=>$status,':sent'=>(int)$progress['sent'],':failed'=>(int)$progress['failed'],':id'=>$id]);
            $progress=$this->progress($id);
        }
        return $progress;
    }

    public function progress(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT c.status,COUNT(d.id) total,SUM(d.status="pending" OR d.status="sending") pending,SUM(d.status="sent") sent,SUM(d.status="failed") failed,SUM(d.status="suppressed") suppressed,SUM(d.status="cancelled") cancelled FROM newsletter_campaigns c LEFT JOIN newsletter_deliveries d ON d.campaign_id=c.id WHERE c.id=:id GROUP BY c.id');
        $statement->execute([':id'=>$id]);
        $row = $statement->fetch() ?: ['status'=>'draft','total'=>0,'pending'=>0,'sent'=>0,'failed'=>0,'suppressed'=>0];
        foreach (['total','pending','sent','failed','suppressed','cancelled'] as $key) { $row[$key] = (int)($row[$key] ?? 0); }
        return $row;
    }

    private function processCompletionNotifications(int $limit): void
    {
        if (!$this->completionNotificationSchemaReady()) { return; }
        $statement=$this->pdo->query('SELECT id FROM newsletter_campaigns WHERE status IN ("sent","failed","cancelled") AND completion_notified_at IS NULL AND (completion_notification_claimed_at IS NULL OR completion_notification_claimed_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)) ORDER BY COALESCE(cancelled_at,sent_at,updated_at),id LIMIT '.max(1,min(20,$limit)));
        foreach ($statement->fetchAll() ?: [] as $campaign) { $this->notifyCampaignCompletion((int)$campaign['id']); }
    }

    private function notifyCampaignCompletion(int $id): void
    {
        if (!$this->completionNotificationSchemaReady()) { return; }
        $claim=$this->pdo->prepare('UPDATE newsletter_campaigns SET completion_notification_claimed_at=NOW(),completion_notification_error=NULL WHERE id=:id AND status IN ("sent","failed","cancelled") AND completion_notified_at IS NULL AND (completion_notification_claimed_at IS NULL OR completion_notification_claimed_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE))');
        $claim->execute([':id'=>$id]);
        if ($claim->rowCount() < 1) { return; }
        try {
            $campaign=$this->findCampaign($id) ?? throw new RuntimeException('Kampagne für Statusmail nicht gefunden.');
            $progress=$this->progress($id);
            $status=(string)$campaign['status'];
            $statusLabel=['sent'=>'Versendet','failed'=>'Fehlgeschlagen','cancelled'=>'Abgebrochen'][$status] ?? $status;
            $settings=$this->settings();
            $recipient=(string)$settings['status_recipient_email'];
            [$fromEmail,$fromName,$replyTo]=\wenzel_mail_sender_context([]);
            $campaignUrl=\wenzel_absolute_admin_url('/admin/newsletters/campaigns/edit?id='.$id);
            $subject='Newsletter-Queue '.$statusLabel.': '.trim((string)$campaign['title']);
            $rows=[
                'Status'=>$statusLabel,'Kampagne'=>(string)$campaign['title'],'Betreff'=>(string)$campaign['subject'],
                'Empfänger gesamt'=>number_format((int)$progress['total'],0,',','.'),'Versendet'=>number_format((int)$progress['sent'],0,',','.'),
                'Fehlgeschlagen'=>number_format((int)$progress['failed'],0,',','.'),'Unterdrückt'=>number_format((int)$progress['suppressed'],0,',','.'),
                'Abgebrochen'=>number_format((int)$progress['cancelled'],0,',','.'),
            ];
            $details='';
            foreach ($rows as $label=>$value) { $details.='<tr><th align="left" style="padding:7px 14px 7px 0;color:#697080;font-weight:400">'.htmlspecialchars($label,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'</th><td style="padding:7px 0"><strong>'.htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'</strong></td></tr>'; }
            $html='<!doctype html><html><body style="font-family:Arial,sans-serif;color:#252a35"><div style="max-width:680px"><h2 style="color:#111429">Newsletter-Queue '.htmlspecialchars($statusLabel,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'</h2><table role="presentation" cellspacing="0" cellpadding="0">'.$details.'</table><p style="margin-top:24px"><a href="'.htmlspecialchars($campaignUrl,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'" style="display:inline-block;padding:11px 18px;background:#82bc21;color:#111429;text-decoration:none;font-weight:700;border-radius:4px">Kampagne öffnen</a></p></div></body></html>';
            if (!\wenzel_send_mail_text($recipient,$subject,$html,$fromEmail,$fromName,$replyTo,'','',true)) { throw new RuntimeException('Die Queue-Statusmail konnte nicht an den Mailserver übergeben werden.'); }
            $done=$this->pdo->prepare('UPDATE newsletter_campaigns SET completion_notified_at=NOW(),completion_notification_claimed_at=NULL,completion_notification_error=NULL WHERE id=:id');
            $done->execute([':id'=>$id]);
        } catch (Throwable $exception) {
            $failed=$this->pdo->prepare('UPDATE newsletter_campaigns SET completion_notification_claimed_at=NULL,completion_notification_error=:error WHERE id=:id AND completion_notified_at IS NULL');
            $failed->execute([':error'=>mb_substr($exception->getMessage(),0,4000),':id'=>$id]);
            error_log('Newsletter queue completion notification failed: '.$exception->getMessage());
        }
    }

    private function completionNotificationSchemaReady(): bool
    {
        return \db_column_exists('newsletter_campaigns','completion_notification_claimed_at')
            && \db_column_exists('newsletter_campaigns','completion_notified_at')
            && \db_column_exists('newsletter_campaigns','completion_notification_error');
    }

    public function previewHtml(array $campaign, ?array $recipient = null): string
    {
        $recipient ??= $this->sampleRecipientForCampaign($campaign);
        $identity=$this->senderIdentity($campaign);
        $senderName = trim((string)($campaign['sender_name'] ?? '')) ?: (string)$identity['name'];
        $variables = $recipient + ['sender_name'=>$senderName,'sender_email'=>$identity['email'],'sender_phone'=>$identity['phone'],'sender_signature'=>$identity['signature'],'sender_signature_html'=>$identity['signature_html'] ?? '','signature_values'=>$identity['signature_values'] ?? []];
        $parts = [];
        foreach ((array)($campaign['blocks'] ?? json_decode((string)($campaign['content_json'] ?? '[]'), true)) as $block) {
            $type = (string)($block['type'] ?? 'text');
            $rawText = (string)($block['text'] ?? '');
            $text = $this->replaceVariables($rawText, $variables);
            if ($type === 'heading') { $parts[] = '<h2 style="margin:0 0 16px;font-size:24px;line-height:1.25;color:#111429">'.htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</h2>'; }
            elseif ($type === 'button') {
                $url = $this->safeUrl($this->replaceVariables((string)($block['url'] ?? ''),$variables));
                if ($url !== '') { $parts[] = '<p style="margin:20px 0"><a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" style="display:inline-block;padding:12px 20px;background:#82BC21;color:#111429;text-decoration:none;font-weight:700;border-radius:4px">'.htmlspecialchars($text ?: 'Mehr erfahren', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</a></p>'; }
            } elseif ($type === 'image') {
                $image = $this->findImage((int)($block['image_id'] ?? 0));
                if ($image) {
                    $source = htmlspecialchars((string)$image['url'],ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
                    $alt = htmlspecialchars($this->replaceVariables((string)($block['alt'] ?? $image['alt_text'] ?? ''),$variables),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
                    $imageHtml = '<img src="'.$source.'" alt="'.$alt.'" width="'.(int)$image['width_px'].'" style="display:block;width:100%;max-width:100%;height:auto;border:0">';
                    $link = $this->safeUrl($this->replaceVariables((string)($block['url'] ?? ''),$variables));
                    if ($link !== '') { $imageHtml = '<a href="'.htmlspecialchars($link,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'" style="display:block;text-decoration:none">'.$imageHtml.'</a>'; }
                    $parts[] = '<div style="margin:0 0 20px">'.$imageHtml.'</div>';
                }
            } elseif ($type === 'divider') { $parts[] = '<hr style="border:0;border-top:1px solid #d9dde3;margin:24px 0">'; }
            elseif ($type === 'signature') { $parts[] = '<div style="margin:28px 0 0;line-height:1.55;color:#252a35">'.$this->renderRichText($rawText,$variables,true).'</div>'; }
            else { $parts[] = '<div style="margin:0 0 16px;line-height:1.65;color:#252a35">'.$this->renderRichText($rawText,$variables).'</div>'; }
        }
        $designStyle = (string)($campaign['design_style'] ?? 'newsletter_classic');
        $design = $this->settings();
        $unsubscribeUrl = '#';
        if ($designStyle !== 'info_mail' && preg_match('/^[a-f0-9]{64}$/', (string)($recipient['unsubscribe_token'] ?? ''))) { $unsubscribeUrl = \wenzel_absolute_admin_url('/newsletter/unsubscribe?token='.rawurlencode((string)$recipient['unsubscribe_token']).'&campaign='.(int)($campaign['id'] ?? 0)); }
        $preview = $this->replaceVariables(trim((string)($campaign['preview_text'] ?? '')),$variables);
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
            $references=$this->pdo->prepare('SELECT COUNT(*) FROM newsletter_campaign_attachments WHERE storage_path=:path');
            $references->execute([':path'=>(string)$path]);
            if ((int)$references->fetchColumn() === 0 && is_file($absolute)) { @unlink($absolute); }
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
        if (!\db_column_exists('newsletter_recipients','custom_fields_json')) { throw new RuntimeException('Die vollständigen Newsletter-Datenquellen sind noch nicht installiert. Bitte Migration 282 ausführen.'); }
        $deduplicated=$this->deduplicateRecipients($recipients);
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare('INSERT INTO newsletter_recipient_lists (name,source_type,filter_json,source_filename,recipient_count,created_by,created_at,updated_at) VALUES (:name,:source,:filters,:filename,:count,:user,NOW(),NOW())');
            $statement->execute([':name'=>$name,':source'=>$sourceType,':filters'=>$this->json($filters),':filename'=>$filename,':count'=>count($deduplicated),':user'=>$userId ?: null]);
            $listId = $this->insertIdForTable('newsletter_recipient_lists');
            $this->insertListRecipients($listId,$deduplicated);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $exception;
        }
        return $this->findList($listId) ?? throw new RuntimeException('Die Empfängerliste konnte nicht gespeichert werden.');
    }

    private function deduplicateRecipients(array $recipients): array
    {
        $deduplicated=[];
        foreach ($recipients as $recipient) {
            $email=$this->normalizeEmail($recipient['email'] ?? '');
            if ($email === '' || isset($deduplicated[$email])) { continue; }
            $recipient['email']=$email;
            $deduplicated[$email]=$recipient;
        }
        if ($deduplicated === []) { throw new RuntimeException('Mit diesen Angaben wurden keine gültigen Empfänger gefunden.'); }
        return $deduplicated;
    }

    private function insertListRecipients(int $listId, array $recipients): void
    {
        $suppressed=$this->pdo->prepare('SELECT 1 FROM newsletter_suppressions WHERE email=:email LIMIT 1');
        $insert=$this->pdo->prepare('INSERT INTO newsletter_recipients (list_id,customer_id,customer_contact_id,email,first_name,last_name,company_name,country_code,language_code,department,custom_fields_json,source,status,unsubscribe_token,created_at) VALUES (:list,:customer,:contact,:email,:first,:last,:company,:country,:language,:department,:custom_fields,:source,:status,:token,NOW())');
        foreach ($recipients as $recipient) {
            $suppressed->execute([':email'=>$recipient['email']]);
            $insert->execute([
                ':list'=>$listId,':customer'=>($recipient['customer_id'] ?? 0) ?: null,':contact'=>($recipient['customer_contact_id'] ?? 0) ?: null,
                ':email'=>$recipient['email'],':first'=>mb_substr(trim((string)($recipient['first_name'] ?? '')),0,120) ?: null,
                ':last'=>mb_substr(trim((string)($recipient['last_name'] ?? '')),0,120) ?: null,':company'=>mb_substr(trim((string)($recipient['company_name'] ?? '')),0,255) ?: null,
                ':country'=>mb_substr(trim((string)($recipient['country_code'] ?? '')),0,8) ?: null,':language'=>mb_substr(trim((string)($recipient['language_code'] ?? '')),0,8) ?: null,
                ':department'=>mb_substr(trim((string)($recipient['department'] ?? '')),0,150) ?: null,':custom_fields'=>!empty($recipient['custom_fields']) ? $this->json((array)$recipient['custom_fields']) : null,':source'=>$recipient['source'] ?? 'excel',
                ':status'=>$suppressed->fetchColumn() ? 'suppressed' : 'active',':token'=>bin2hex(random_bytes(32)),
            ]);
        }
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

    private function campaignSenderSchemaReady(): bool
    {
        if (!\db_table_exists($this->pdo,'newsletter_campaigns')) { return false; }
        $required=['sender_mode','sender_user_id','sender_contact_id','sender_snapshot_json'];
        $columns=[];
        try { foreach ($this->pdo->query('SHOW COLUMNS FROM newsletter_campaigns')->fetchAll() ?: [] as $column) { $columns[(string)$column['Field']]=true; } }
        catch (Throwable) { return false; }
        return array_diff($required,array_keys($columns)) === [];
    }

    private function campaignScheduleSchemaReady(): bool
    {
        if (!\db_table_exists($this->pdo,'newsletter_campaigns')) { return false; }
        try {
            foreach ($this->pdo->query('SHOW COLUMNS FROM newsletter_campaigns')->fetchAll() ?: [] as $column) {
                if ((string)($column['Field'] ?? '') === 'scheduled_at') { return true; }
            }
        } catch (Throwable) {}
        return false;
    }

    private function normalizeScheduledAt(string $value): ?string
    {
        $value=trim($value);
        if ($value === '') { return null; }
        $timezone=new \DateTimeZone(date_default_timezone_get() ?: 'Europe/Vienna');
        $scheduledAt=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$timezone);
        $errors=\DateTimeImmutable::getLastErrors();
        if (!$scheduledAt || (is_array($errors) && ((int)$errors['warning_count']>0 || (int)$errors['error_count']>0)) || $scheduledAt->format('Y-m-d\TH:i') !== $value) {
            throw new RuntimeException('Bitte ein gültiges Versanddatum mit Uhrzeit eingeben.');
        }
        $now=new \DateTimeImmutable('now',$timezone);
        if ($scheduledAt < $now->modify('-1 minute')) {
            throw new RuntimeException('Das geplante Versanddatum darf nicht in der Vergangenheit liegen. Für sofortigen Versand das Feld leer lassen.');
        }
        return $scheduledAt->format('Y-m-d H:i:00');
    }

    private function sendMail(array $campaign, array $recipient, bool $test = false): void
    {
        $identity=$this->senderIdentity($campaign);
        $mailContext=$this->deliveryMailSenderContext($campaign,$identity);
        $centralEmail=trim((string)\offer_setting_value('offer_mail_from_email','angebote@wenzel-logistics.com'));
        $identityEmail=$this->normalizeEmail($identity['email'] ?? '');
        $fromEmail=$this->normalizeEmail($mailContext['mail_from_email'] ?? '') ?: $centralEmail;
        $fromName=trim((string)($campaign['sender_name'] ?? '')) ?: (trim((string)($mailContext['mail_from_name'] ?? '')) ?: (string)$identity['name']);
        $replyTo=trim((string)($campaign['reply_to'] ?? '')) ?: ($this->normalizeEmail($mailContext['mail_reply_to'] ?? '') ?: ($identityEmail ?: trim((string)\offer_setting_value('offer_mail_reply_to_email',$fromEmail))));
        $m365Sender=is_array($mailContext['m365_sender'] ?? null) ? $mailContext['m365_sender'] : null;
        $variables = $recipient + ['sender_name'=>$fromName,'sender_email'=>$identity['email'],'sender_phone'=>$identity['phone'],'sender_signature'=>$identity['signature'],'sender_signature_html'=>$identity['signature_html'] ?? '','signature_values'=>$identity['signature_values'] ?? []];
        $subject = $this->replaceVariables((string)$campaign['subject'], $variables);
        $html = $this->previewHtml($campaign, $variables);
        if ($test) { $subject = '[TEST] '.$subject; }
        $attachments = $this->mailAttachments((int)$campaign['id']);
        $sent = $attachments
            ? \wenzel_send_mail_with_attachments((string)$recipient['email'], $subject, $html, $fromEmail, $fromName, $replyTo, $attachments, '', '', true, $m365Sender)
            : \wenzel_send_mail_text((string)$recipient['email'], $subject, $html, $fromEmail, $fromName, $replyTo, '', '', true, $m365Sender);
        if (!$sent) {
            throw new RuntimeException('Die E-Mail konnte nicht an den Mailserver übergeben werden.');
        }
    }

    private function sampleRecipientForCampaign(array $campaign): array
    {
        $fallback=['email'=>'max@beispiel.at','first_name'=>'Max','last_name'=>'Mustermann','company_name'=>'Musterfirma','country_code'=>'AT','language_code'=>'de','department'=>'Einkauf','custom_fields_json'=>null,'unsubscribe_token'=>'preview'];
        if ((string)($campaign['recipient_mode'] ?? 'list') !== 'list' || (int)($campaign['list_id'] ?? 0) <= 0) { return $fallback; }
        try {
            $statement=$this->pdo->prepare('SELECT email,first_name,last_name,company_name,country_code,language_code,department,custom_fields_json,unsubscribe_token FROM newsletter_recipients WHERE list_id=:list AND status<>"invalid" ORDER BY id LIMIT 1');
            $statement->execute([':list'=>(int)$campaign['list_id']]);
            $sample=$statement->fetch();
            return $sample ? array_merge($fallback,$sample) : $fallback;
        } catch (Throwable $exception) {
            error_log('Newsletter personalization sample fallback: '.$exception->getMessage());
            return $fallback;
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

    private function senderContact(int $id, bool $activeOnly = true): ?array
    {
        if ($id < 1) { return null; }
        $statement=$this->pdo->prepare('SELECT id,name,role_title,email,phone,mobile,signature_text FROM wenzel_contacts WHERE id=:id'.($activeOnly?' AND is_active=1':'').' LIMIT 1');
        $statement->execute([':id'=>$id]);
        return $statement->fetch() ?: null;
    }

    private function senderIdentity(array $campaign): array
    {
        $snapshot=json_decode((string)($campaign['sender_snapshot_json'] ?? ''),true);
        if (is_array($snapshot) && isset($snapshot['name'],$snapshot['email'],$snapshot['phone'],$snapshot['signature'])) {
            $snapshot['signature_values']=is_array($snapshot['signature_values'] ?? null) ? $snapshot['signature_values'] : $this->signatureValues($snapshot);
            $snapshot['signature_html']=trim((string)($snapshot['signature_html'] ?? '')) ?: $this->centralSignatureHtml($snapshot['signature_values']);
            $snapshot['signature_values']['signature_html']=$snapshot['signature_html'];
            if (trim((string)($snapshot['mail_from_email'] ?? '')) === '') {
                $mailContext=$this->configuredMailSenderContext($snapshot,0);
                $snapshot=array_merge($snapshot,$mailContext);
            }
            return $snapshot;
        }
        $mode=$this->allowed($campaign['sender_mode'] ?? 'weconnect',['user','contact','weconnect'],'weconnect');
        $identity=null;
        $signatureUserId=0;
        if ($mode==='contact') {
            $contactId=(int)($campaign['sender_contact_id'] ?? 0);
            $identity=$this->senderContact($contactId,false);
            $signatureUserId=$this->linkedUserIdForContact($contactId);
        }
        elseif ($mode==='user' && (int)($campaign['sender_user_id'] ?? $campaign['created_by'] ?? 0)>0) {
            $signatureUserId=(int)($campaign['sender_user_id'] ?? $campaign['created_by']);
            $statement=$this->pdo->prepare('SELECT u.name,u.email,COALESCE(NULLIF(u.signature_text,""),wc.signature_text) signature_text,wc.role_title,wc.phone,wc.mobile FROM users u LEFT JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id WHERE u.id=:id LIMIT 1');
            $statement->execute([':id'=>$signatureUserId]);
            $identity=$statement->fetch() ?: null;
        }
        if (!$identity) {
            $identity=['name'=>trim((string)\offer_setting_value('offer_mail_from_name','WeConnect')) ?: 'WeConnect','email'=>trim((string)\offer_setting_value('offer_mail_from_email','angebote@wenzel-logistics.com')),'phone'=>'','mobile'=>'','role_title'=>'','signature_text'=>trim((string)\offer_setting_value('offer_mail_signature_text',''))];
        }
        $signatureValues=$this->signatureValues($identity,$signatureUserId);
        $signatureHtml=$this->centralSignatureHtml($signatureValues);
        $signatureValues['signature_html']=$signatureHtml;
        return array_merge([
            'name'=>trim((string)($identity['name'] ?? '')) ?: 'Wenzel Logistics',
            'email'=>$this->normalizeEmail($identity['email'] ?? ''),
            'phone'=>trim((string)($identity['mobile'] ?? '')) ?: trim((string)($identity['phone'] ?? '')),
            'signature'=>trim((string)($identity['signature_text'] ?? '')),
            'signature_values'=>$signatureValues,
            'signature_html'=>$signatureHtml,
        ],$this->configuredMailSenderContext($identity,$signatureUserId));
    }

    private function configuredMailSenderContext(array $identity, int $userId): array
    {
        $user=$identity;
        if ($userId > 0 && \db_table_exists($this->pdo,'users')) {
            try {
                $columns=\db_table_columns($this->pdo,'users');
                $select=array_values(array_filter(['id','name','email','send_as_email','send_as_name','reply_to_email'],static fn(string $column): bool => isset($columns[$column])));
                if ($select) {
                    $statement=$this->pdo->prepare('SELECT '.implode(',',$select).' FROM users WHERE id=:id LIMIT 1');
                    $statement->execute([':id'=>$userId]);
                    $user=array_merge($user,$statement->fetch() ?: []);
                }
            } catch (Throwable $exception) { error_log('Newsletter configured sender context fallback: '.$exception->getMessage()); }
        }
        if (function_exists('wenzel_mail_sender_context')) {
            try {
                [$email,$name,$replyTo]=\wenzel_mail_sender_context($user);
                return ['mail_from_email'=>$this->normalizeEmail($email),'mail_from_name'=>trim((string)$name),'mail_reply_to'=>$this->normalizeEmail($replyTo)];
            } catch (Throwable $exception) { error_log('Newsletter shared mail sender context failed: '.$exception->getMessage()); }
        }
        $email=$this->normalizeEmail(\offer_setting_value('offer_mail_from_email','angebote@wenzel-logistics.com'));
        return ['mail_from_email'=>$email,'mail_from_name'=>trim((string)\offer_setting_value('offer_mail_from_name','Wenzel Logistics')),'mail_reply_to'=>$this->normalizeEmail($identity['email'] ?? '')];
    }

    private function deliveryMailSenderContext(array $campaign, array $identity): array
    {
        $fallback=[
            'mail_from_email'=>$this->normalizeEmail($identity['mail_from_email'] ?? ''),
            'mail_from_name'=>trim((string)($identity['mail_from_name'] ?? '')),
            'mail_reply_to'=>$this->normalizeEmail($identity['mail_reply_to'] ?? ''),
            'm365_sender'=>null,
        ];
        $mode=$this->allowed($campaign['sender_mode'] ?? 'weconnect',['user','contact','weconnect'],'weconnect');
        $userId=0;
        if ($mode === 'user') {
            $userId=(int)($campaign['sender_user_id'] ?? $campaign['created_by'] ?? 0);
        } elseif ($mode === 'contact') {
            $userId=$this->linkedUserIdForContact((int)($campaign['sender_contact_id'] ?? 0));
        }
        if ($userId < 1 || !function_exists('wenzel_m365_sender_context')) { return $fallback; }
        try {
            [$email,$name,$replyTo,$m365Sender]=\wenzel_m365_sender_context($this->pdo,$userId,0,$identity);
            if (is_array($m365Sender)) {
                return [
                    'mail_from_email'=>$this->normalizeEmail($email),
                    'mail_from_name'=>trim((string)$name),
                    'mail_reply_to'=>$this->normalizeEmail($replyTo),
                    'm365_sender'=>$m365Sender,
                ];
            }
        } catch (Throwable $exception) {
            error_log('Newsletter Microsoft sender resolution failed: '.$exception->getMessage());
            throw new RuntimeException('Das Microsoft-Postfach des gewählten Newsletter-Absenders ist nicht versandbereit: '.$exception->getMessage(),0,$exception);
        }
        return $fallback;
    }

    private function linkedUserIdForContact(int $contactId): int
    {
        if ($contactId < 1 || !\db_table_exists($this->pdo,'users') || !\db_column_exists('users','wenzel_contact_id')) { return 0; }
        try {
            $statement=$this->pdo->prepare("SELECT id FROM users WHERE wenzel_contact_id=:contact_id ORDER BY FIELD(status,'active','invited','locked','disabled'),id LIMIT 1");
            $statement->execute([':contact_id'=>$contactId]);
            return (int)($statement->fetchColumn() ?: 0);
        } catch (Throwable $exception) {
            error_log('Newsletter signature linked user lookup failed: '.$exception->getMessage());
            return 0;
        }
    }

    private function signatureValues(array $identity, int $userId = 0): array
    {
        $values=[];
        if ($userId > 0 && function_exists('wenzel_signature_effective_values')) {
            try { $values=(array)\wenzel_signature_effective_values($this->pdo,$userId); }
            catch (Throwable $exception) { error_log('Newsletter signature variables fallback: '.$exception->getMessage()); }
        }
        $websiteValues=function_exists('wenzel_signature_website_values')
            ? (array)\wenzel_signature_website_values()
            : ['website'=>'wenzel-logistics.com','url'=>'https://wenzel-logistics.com'];
        $fallback=[
            'name'=>trim((string)($identity['name'] ?? '')),
            'position'=>trim((string)($identity['role_title'] ?? '')),
            'email'=>$this->normalizeEmail($identity['email'] ?? ''),
            'phone'=>trim((string)($identity['phone'] ?? '')),
            'mobile'=>trim((string)($identity['mobile'] ?? '')),
            'office'=>'',
            'company'=>trim((string)\offer_setting_value('signature_company_name',\offer_setting_value('offer_mail_from_name','Wenzel Logistics'))),
            'website'=>trim((string)($websiteValues['website'] ?? 'wenzel-logistics.com')),
            'url'=>trim((string)($websiteValues['url'] ?? 'https://wenzel-logistics.com')),
            'logo_url'=>trim((string)\offer_setting_value('signature_logo_url','/asset/public-logo')),
            'extra'=>'',
            'photo_url'=>trim((string)\offer_setting_value('signature_default_photo_url','')),
        ];
        foreach (self::SIGNATURE_VARIABLES as $key) {
            if (!isset($values[$key]) || trim((string)$values[$key]) === '') { $values[$key]=$fallback[$key] ?? ''; }
        }
        return array_intersect_key($values,array_fill_keys(self::SIGNATURE_VARIABLES,true));
    }

    private function centralSignatureHtml(array $values): string
    {
        if (!function_exists('wenzel_signature_render_html')) { return ''; }
        try { $html=(string)\wenzel_signature_render_html($values); }
        catch (Throwable $exception) {
            error_log('Newsletter central signature render failed: '.$exception->getMessage());
            return '';
        }
        $html=preg_replace_callback('/\b(src|href)=("|\')(.*?)\2/isu',function(array $match): string {
            $url=trim(html_entity_decode((string)$match[3],ENT_QUOTES | ENT_HTML5,'UTF-8'));
            if (str_starts_with($url,'/')) { $url=$this->absoluteMailUrl($url); }
            return (string)$match[1].'='.$match[2].htmlspecialchars($url,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').$match[2];
        },$html) ?? $html;
        return preg_replace_callback('/<img\b([^>]*)>/isu',static function(array $match): string {
            $attributes=(string)$match[1];
            if (preg_match('/\sstyle=("|\')(.*?)\1/isu',$attributes,$styleMatch) === 1) {
                $style=rtrim(trim((string)$styleMatch[2]),';').';margin:0;padding:0;';
                $attributes=str_replace((string)$styleMatch[0],' style='.$styleMatch[1].$style.$styleMatch[1],$attributes);
            } else {
                $attributes.=' style="display:block;margin:0;padding:0;border:0"';
            }
            return '<img'.$attributes.'>';
        },$html) ?? $html;
    }

    private function absoluteMailUrl(string $path): string
    {
        if (str_starts_with($path,'/admin/asset')) {
            $query=[];
            parse_str((string)(parse_url($path,PHP_URL_QUERY) ?? ''),$query);
            $fallback=trim((string)($query['fallback'] ?? ''));
            if (str_starts_with($fallback,'/asset/')) { $path=$fallback; }
            else { $path=(string)($query['key'] ?? '') === 'main_logo_dark' ? '/asset/public-logo-dark' : '/asset/public-logo'; }
        }
        if (in_array((string)(parse_url($path,PHP_URL_PATH) ?? ''),['/asset/public-logo','/asset/public-logo-dark'],true)) {
            $path='/assets/branding/wenzel-logo-mail-v2.png';
        }
        $baseUrl=rtrim(trim((string)\offer_setting_value('app_base_url','https://weconnect.wenzel-logistics.com')),'/');
        if (filter_var($baseUrl,FILTER_VALIDATE_URL) && str_starts_with(strtolower($baseUrl),'https://')) { return $baseUrl.'/'.ltrim($path,'/'); }
        return \wenzel_absolute_admin_url('/'.ltrim($path,'/'));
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

    private function findImage(int $id): ?array
    {
        if ($id < 1) { return null; }
        $statement = $this->pdo->prepare('SELECT * FROM newsletter_images WHERE id=:id LIMIT 1');
        $statement->execute([':id'=>$id]);
        $image = $statement->fetch() ?: null;
        if ($image) { $image['url'] = $this->imageUrl((string)$image['public_token']); }
        return $image;
    }

    private function imageUrl(string $token): string
    {
        return \wenzel_absolute_admin_url('/newsletter/image?token='.rawurlencode($token));
    }

    private function imageAbsolutePath(string $relative): string
    {
        $relative=ltrim(str_replace('\\','/',$relative),'/');
        if (!preg_match('#^newsletters/images/[a-f0-9]{64}\.(jpg|png|webp|gif)$#',$relative)) { throw new RuntimeException('Ungültiger Newsletter-Bildpfad.'); }
        return dirname(__DIR__,2).'/storage/'.$relative;
    }

    private function normalizeBlocks(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) { throw new RuntimeException('Der Newsletter-Inhalt ist ungültig.'); }
        $blocks = [];
        $signature = null;
        foreach (array_slice($decoded, 0, 100) as $block) {
            if (!is_array($block)) { continue; }
            $type = $this->allowed($block['type'] ?? 'text', self::BLOCK_TYPES, 'text');
            $text = in_array($type,['text','signature'],true)
                ? $this->sanitizeRichText(mb_substr(trim((string)($block['text'] ?? '')),0,50000))
                : mb_substr(trim((string)($block['text'] ?? '')), 0, 10000);
            $url = in_array($type,['button','image'],true) ? $this->normalizeTemplateUrl((string)($block['url'] ?? '')) : '';
            $imageId = $type === 'image' ? max(0,(int)($block['image_id'] ?? 0)) : 0;
            if ($type === 'image') {
                $image = $this->findImage($imageId);
                if (!$image) { throw new RuntimeException('Bitte für jeden Bildblock ein Bild aus der Bildverwaltung auswählen.'); }
                $blocks[] = ['type'=>'image','text'=>'','url'=>$url,'image_id'=>$imageId,'alt'=>mb_substr(trim((string)($block['alt'] ?? $image['alt_text'] ?? '')),0,255)];
                continue;
            }
            if ($type !== 'divider' && trim(strip_tags($text)) === '') { continue; }
            if ($type === 'button' && $url === '') { throw new RuntimeException('Ein Button benötigt eine gültige https://-Adresse.'); }
            if ($type === 'signature') { $signature=['type'=>'signature','text'=>$text,'url'=>'']; continue; }
            $blocks[] = ['type'=>$type,'text'=>$text,'url'=>$url];
        }
        if ($blocks === []) { throw new RuntimeException('Bitte mindestens einen Inhaltsblock anlegen.'); }
        $blocks[] = $signature ?? ['type'=>'signature','text'=>'<p>Freundliche Grüße</p><p><strong>{absender}</strong><br>{absender_email}<br>{absender_telefon}</p>','url'=>''];
        return $blocks;
    }

    private function sanitizeRichText(string $html): string
    {
        if ($html === '') { return ''; }
        if (!str_contains($html,'<')) { return htmlspecialchars($html,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
        $html = strip_tags($html,'<p><br><strong><b><em><i><u><s><ul><ol><li><blockquote><a><h3><h4>');
        $html = preg_replace('/\s+on[a-z]+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/isu','',$html) ?? $html;
        $html = preg_replace('/\s+(style|class|id|src|data-[a-z0-9_-]+)\s*=\s*(".*?"|\'.*?\'|[^\s>]+)/isu','',$html) ?? $html;
        $html = preg_replace_callback('/<a\b([^>]*)>/isu',function(array $match): string {
            $href = '';
            if (preg_match('/href\s*=\s*(["\'])(.*?)\1/isu',(string)$match[1],$hrefMatch) === 1) {
                $candidate = trim(html_entity_decode((string)$hrefMatch[2],ENT_QUOTES | ENT_HTML5,'UTF-8'));
                if ((filter_var($candidate,FILTER_VALIDATE_URL) && str_starts_with(strtolower($candidate),'https://')) || str_starts_with(strtolower($candidate),'mailto:')) { $href=$candidate; }
            }
            return $href === '' ? '<a>' : '<a href="'.htmlspecialchars($href,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'" target="_blank" rel="noopener noreferrer">';
        },$html) ?? $html;
        $html = preg_replace('/<(p|br|strong|b|em|i|u|s|ul|ol|li|blockquote|h3|h4)\b[^>]*>/isu','<$1>',$html) ?? $html;
        return trim($html);
    }

    private function renderRichText(string $html, array $variables, bool $signatureContext = false): string
    {
        if (!preg_match('/<[a-z][^>]*>/i',$html)) {
            if ($signatureContext) { $html=strtr($html,$this->signatureVariableMap($variables,false)); }
            $rendered=nl2br(htmlspecialchars($this->replaceVariables($html,$variables),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'));
            return $signatureContext ? $this->replaceSignatureContentTokens($this->replaceSignatureLogoTokens($rendered,$variables),$variables) : $rendered;
        }
        $safe = $this->sanitizeRichText($html);
        $replacements=$this->recipientVariableMap($variables,true)+[
            '{jahr}'=>date('Y'),
            '{absender}'=>htmlspecialchars((string)($variables['sender_name'] ?? ''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'),
            '{absender_email}'=>htmlspecialchars((string)($variables['sender_email'] ?? ''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'),
            '{absender_telefon}'=>htmlspecialchars((string)($variables['sender_phone'] ?? ''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'),
            '{absender_signatur}'=>nl2br(htmlspecialchars((string)($variables['sender_signature'] ?? ''),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8')),
        ];
        if ($signatureContext) { $replacements=$this->signatureVariableMap($variables,true)+$replacements; }
        $rendered=strtr($safe,$replacements);
        return $signatureContext ? $this->replaceSignatureContentTokens($this->replaceSignatureLogoTokens($rendered,$variables),$variables) : $rendered;
    }

    private function signatureVariableMap(array $variables, bool $escape): array
    {
        $values=is_array($variables['signature_values'] ?? null) ? $variables['signature_values'] : [];
        if (trim((string)($variables['sender_name'] ?? '')) !== '') { $values['name']=(string)$variables['sender_name']; }
        $map=[];
        foreach (self::SIGNATURE_VARIABLES as $key) {
            $value=(string)($values[$key] ?? '');
            $map['{'.$key.'}']=$escape ? htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8') : $value;
        }
        return $map;
    }

    private function replaceSignatureLogoTokens(string $html, array $variables): string
    {
        $values=is_array($variables['signature_values'] ?? null) ? $variables['signature_values'] : [];
        $logoUrl=trim((string)($values['logo_url'] ?? ''));
        if (str_starts_with($logoUrl,'/')) {
            $logoUrl=$this->absoluteMailUrl($logoUrl);
        }
        $validLogoUrl=filter_var($logoUrl,FILTER_VALIDATE_URL) && str_starts_with(strtolower($logoUrl),'https://') ? $logoUrl : '';
        return preg_replace_callback('/\{logo:(\d{1,3})\}/i',static function(array $match) use ($validLogoUrl): string {
            if ($validLogoUrl === '') { return ''; }
            $height=max(10,min(300,(int)$match[1]));
            return '<img src="'.htmlspecialchars($validLogoUrl,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8').'" alt="" height="'.$height.'" style="display:block;height:'.$height.'px;width:auto;max-width:100%;margin:0;padding:0;border:0">';
        },$html) ?? $html;
    }

    private function replaceSignatureContentTokens(string $html, array $variables): string
    {
        $signatureHtml=trim((string)($variables['sender_signature_html'] ?? ''));
        return str_ireplace('{signatur}',$signatureHtml,$html);
    }

    private function excelImport(array $file): array
    {
        if (!\db_column_exists('newsletter_recipients','custom_fields_json')) { throw new RuntimeException('Die freien Excel-Personalisierungsfelder sind noch nicht installiert. Bitte Migration 282 ausführen.'); }
        $error=(int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $size=(int)($file['size'] ?? 0);
        $filename=mb_substr(basename((string)($file['name'] ?? 'Import.xlsx')),0,255);
        $path=(string)($file['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || $path === '' || !is_file($path)) { throw new RuntimeException('Die Excel-Datei konnte nicht hochgeladen werden.'); }
        if ($size < 1 || $size > SpreadsheetWorkbookService::MAX_FILE_SIZE || strtolower(pathinfo($filename,PATHINFO_EXTENSION)) !== 'xlsx') { throw new RuntimeException('Bitte eine .xlsx-Datei mit maximal 20 MB hochladen.'); }

        $inspection=(new SpreadsheetWorkbookService())->inspect($path);
        $headerRow=(int)$inspection['header_row'];
        $rows=(array)$inspection['rows'];
        $headers=(array)($rows[$headerRow] ?? []);
        $mapping=$this->importColumnMapping($headers);
        $sourceFields=$this->importSourceFields($headers);
        if (!isset($mapping['email'])) { throw new RuntimeException('Keine E-Mail-Spalte erkannt. Verwenden Sie eine Überschrift wie „E-Mail“ oder „Email“.'); }
        $recipients=[];
        foreach ($rows as $rowNumber=>$row) {
            if ((int)$rowNumber <= $headerRow) { continue; }
            if (count($recipients) >= self::MAX_IMPORT_ROWS) { throw new RuntimeException('Die Excel-Liste darf höchstens '.number_format(self::MAX_IMPORT_ROWS,0,',','.').' Empfänger enthalten.'); }
            $email=$this->normalizeEmail($row[$mapping['email']] ?? '');
            if ($email === '') { continue; }
            $customFields=[];
            foreach ($sourceFields as $field) { $customFields[(string)$field['key']]=mb_substr(trim((string)($row[(int)$field['column']] ?? '')),0,32767); }
            $recipients[]=[
                'email'=>$email,'first_name'=>$this->cell($row,$mapping,'first_name',120),'last_name'=>$this->cell($row,$mapping,'last_name',120),
                'company_name'=>$this->cell($row,$mapping,'company_name',255),'country_code'=>strtoupper($this->cell($row,$mapping,'country_code',8)),
                'language_code'=>strtolower($this->cell($row,$mapping,'language_code',8)),'department'=>$this->cell($row,$mapping,'department',150),
                'custom_fields'=>$customFields,'source'=>'excel',
            ];
        }
        if ($recipients === []) { throw new RuntimeException('Die Excel-Datei enthält keine gültigen E-Mail-Adressen.'); }
        return ['filename'=>$filename,'filters'=>['header_row'=>$headerRow,'mapping'=>$mapping,'source_fields'=>$sourceFields],'recipients'=>$recipients];
    }

    private function assertListManagementSchema(): void
    {
        if (!\db_column_exists('newsletter_recipient_lists','archived_at')) { throw new RuntimeException('Die Bearbeitung von Newsletter-Empfängerlisten ist noch nicht installiert. Bitte Migration 283 ausführen.'); }
        foreach (['country_code','language_code','department'] as $column) {
            if (!\db_column_exists('newsletter_deliveries',$column)) { throw new RuntimeException('Die Bearbeitung von Newsletter-Empfängerlisten ist noch nicht installiert. Bitte Migration 283 ausführen.'); }
        }
    }

    private function importColumnMapping(array $headers): array
    {
        $aliases = [
            'email'=>['email','e-mail','mail','emailadresse','e-mail-adresse'], 'first_name'=>['vorname','firstname','first name'],
            'last_name'=>['nachname','lastname','last name','familienname'], 'company_name'=>['firma','firmenname','ausstellername','unternehmen','company','company name'],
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

    private function importSourceFields(array $headers): array
    {
        $fields=[];
        $used=[];
        foreach ($headers as $column=>$header) {
            $label=trim((string)$header);
            if ($label === '') { continue; }
            $base=$this->personalizationKey($label);
            if ($base === '') { $base='spalte_'.((int)$column+1); }
            $key=$base;
            $suffix=2;
            while (isset($used[$key])) { $key=$base.'_'.$suffix++; }
            $used[$key]=true;
            $fields[]=['column'=>(int)$column,'key'=>$key,'label'=>mb_substr($label,0,190)];
        }
        return $fields;
    }

    private function personalizationKey(string $label): string
    {
        $key=mb_strtolower(trim($label));
        $key=strtr($key,['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $key=preg_replace('/[^a-z0-9]+/u','_',$key) ?? '';
        $key=trim($key,'_');
        if ($key !== '' && ctype_digit($key[0])) { $key='feld_'.$key; }
        if (in_array($key,['jahr','absender','absender_email','absender_telefon','absender_signatur'],true)) { $key='daten_'.$key; }
        return mb_substr($key,0,80);
    }

    private function cell(array $row, array $mapping, string $field, int $length): string
    {
        return isset($mapping[$field]) ? mb_substr(trim((string)($row[$mapping[$field]] ?? '')), 0, $length) : '';
    }

    private function replaceVariables(string $text, array $recipient): string
    {
        return strtr($text, $this->recipientVariableMap($recipient)+[
            '{jahr}'=>date('Y'), '{absender}'=>(string)($recipient['sender_name'] ?? ''),
            '{absender_email}'=>(string)($recipient['sender_email'] ?? ''), '{absender_telefon}'=>(string)($recipient['sender_phone'] ?? ''),
            '{absender_signatur}'=>(string)($recipient['sender_signature'] ?? ''),
        ]);
    }

    private function recipientVariableMap(array $recipient, bool $escape = false): array
    {
        $map = [
            '{vorname}'=>(string)($recipient['first_name'] ?? ''), '{nachname}'=>(string)($recipient['last_name'] ?? ''),
            '{firma}'=>(string)($recipient['company_name'] ?? ''), '{email}'=>(string)($recipient['email'] ?? ''),
            '{land}'=>(string)($recipient['country_code'] ?? ''), '{sprache}'=>(string)($recipient['language_code'] ?? ''),
            '{abteilung}'=>(string)($recipient['department'] ?? ''),
        ];
        $custom=is_array($recipient['custom_fields'] ?? null) ? $recipient['custom_fields'] : json_decode((string)($recipient['custom_fields_json'] ?? ''),true);
        if (is_array($custom)) {
            foreach ($custom as $key=>$value) {
                $key=(string)$key;
                if (preg_match('/^[a-z][a-z0-9_]{0,79}$/',$key) !== 1 || is_array($value) || is_object($value)) { continue; }
                $map['{'.$key.'}']=(string)$value;
            }
        }
        if ($escape) {
            foreach ($map as $key=>$value) { $map[$key]=htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
        }
        return $map;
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

    private function normalizeTemplateUrl(string $url): string
    {
        $url=mb_substr(trim($url),0,2000);
        if ($url === '') { return ''; }
        if (preg_match('/^\{[a-z][a-z0-9_]{0,79}\}$/',$url) === 1) { return $url; }
        $probe=preg_replace('/\{[a-z][a-z0-9_]{0,79}\}/','wert',$url) ?? '';
        return $this->safeUrl($probe) !== '' ? $url : '';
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
