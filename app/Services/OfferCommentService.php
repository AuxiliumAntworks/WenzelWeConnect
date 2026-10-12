<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use Throwable;
use InvalidArgumentException;
use RuntimeException;

final class OfferCommentService
{
    public static function createLead(\PDO $pdo, int $offerId, string $commentText, int $userId, string $offerLink): int
    {
        \App\Services\LeadSchemaService::ensure($pdo);
        try { \App\Services\LeadCalendarSchemaService::ensure($pdo); } catch (Throwable $ignored) {}

        $offerId = max(0, $offerId);
        $commentText = self::normalizeForStorage($commentText);
        if ($offerId < 1) { throw new InvalidArgumentException('Angebot fehlt.'); }
        if ($commentText === '') { throw new InvalidArgumentException('Kommentar fehlt.'); }

        $offerStmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.main_customer_number FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id LIMIT 1');
        $offerStmt->execute([':id' => $offerId]);
        $offer = $offerStmt->fetch();
        if (!$offer) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }

        $customerId = (int)($offer['customer_id'] ?? 0);
        if ($customerId < 1) { throw new RuntimeException('Angebot ist keinem Kunden zugeordnet.'); }

        if ($userId < 1) { $userId = (int)($offer['updated_by'] ?? 0); }
        if ($userId < 1) { $userId = (int)($offer['created_by'] ?? 0); }
        if ($userId < 1 && self::tableExists($pdo, 'users')) {
            try { $userId = (int)($pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0); } catch (Throwable $ignored) {}
        }
        if ($userId < 1) { throw new RuntimeException('Kein verantwortlicher Benutzer für den Lead ermittelbar.'); }

        $offerNumber = trim((string)($offer['offer_number'] ?? ''));
        $offerTitle = trim((string)($offer['title'] ?? ''));
        $subjectBase = 'Kommentar zu Angebot '.($offerNumber !== '' ? $offerNumber : 'ohne Angebotsnummer');
        $subject = $offerTitle !== '' ? $subjectBase.' · '.mb_substr($offerTitle, 0, 120) : $subjectBase;
        $sourceRef = 'offer-comment:'.$offerId.':'.bin2hex(random_bytes(16));
        $meta = json_encode([
            'origin' => 'offer_detail_comment',
            'offer_id' => $offerId,
            'offer_link' => $offerLink,
            'offer_number' => $offerNumber !== '' ? $offerNumber : null,
            'customer_id' => $customerId,
            'customer_name' => $offer['customer_name'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $pdo->beginTransaction();
        try {
            $leadTenantInsert = \App\Tenancy\LeadCreationTenant::parts($pdo, 'offer', $offerId);
            $leadInsert = $pdo->prepare('INSERT INTO leads (customer_id'.$leadTenantInsert['column'].',customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id'.$leadTenantInsert['value'].',:customer_contact_id,:offer_id,:responsible_user_id,:created_by,:updated_by,"comment","open",:subject,NULL,:description,NULL,NULL,NULL,NULL,NULL,"offer_comment",:source_reference,:metadata_json,NOW(),NOW())');
            $leadInsert->execute([
                ':customer_id' => $customerId,
                ':customer_contact_id' => ((int)($offer['customer_contact_id'] ?? 0) > 0) ? (int)$offer['customer_contact_id'] : null,
                ':offer_id' => $offerId,
                ':responsible_user_id' => $userId,
                ':created_by' => $userId,
                ':updated_by' => $userId,
                ':subject' => $subject,
                ':description' => $commentText,
                ':source_reference' => $sourceRef,
                ':metadata_json' => $meta,
            ]);
            $leadLookup = $pdo->prepare('SELECT id, offer_id, metadata_json FROM leads WHERE source=:source AND source_reference=:source_reference LIMIT 1');
            $leadLookup->execute([':source' => 'offer_comment', ':source_reference' => $sourceRef]);
            $createdLead = $leadLookup->fetch(PDO::FETCH_ASSOC) ?: [];
            $leadId = (int)($createdLead['id'] ?? 0);
            if ($leadId < 1) { throw new RuntimeException('Lead konnte nicht ermittelt werden.'); }
            $createdMeta = json_decode((string)($createdLead['metadata_json'] ?? ''), true);
            if ((int)($createdLead['offer_id'] ?? 0) !== $offerId
                || !is_array($createdMeta)
                || (string)($createdMeta['offer_link'] ?? '') !== $offerLink) {
                throw new RuntimeException('Der Link zum Angebot konnte im Lead nicht verifiziert werden.');
            }

            $entryInsert = $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())');
            $entryInsert->execute([
                ':lead_id' => $leadId,
                ':user_id' => $userId,
                ':entry_text' => $commentText,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }

        Audit::log('offer.comment.lead_created', $userId, 'offer', (string)$offerId, ['lead_id' => $leadId, 'offer_link' => $offerLink, 'comment_length' => mb_strlen($commentText)]);
        CustomerActivityNotificationService::notify($pdo,'customer_lead_created',$leadId,$userId);
        return $leadId;
    }

    public static function plainText(?string $value): string
    {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
            if (function_exists('editorjs_plain_text')) { return trim((string)editorjs_plain_text($value)); }
            if (is_callable([\App\Services\MailEditorService::class, 'plain'])) { return trim((string)\App\Services\MailEditorService::plain($value)); }
        }
        $decoded = json_decode($value, true);
        if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
            $parts = [];
            foreach ($decoded['blocks'] as $block) {
                if (!is_array($block)) { continue; }
                $data = isset($block['data']) && is_array($block['data']) ? $block['data'] : [];
                $text = trim((string)($data['text'] ?? ''));
                if ($text !== '') { $parts[] = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
                if (isset($data['items']) && is_array($data['items'])) {
                    foreach ($data['items'] as $item) {
                        $itemText = is_array($item) ? (string)($item['content'] ?? '') : (string)$item;
                        $itemText = trim(html_entity_decode(strip_tags($itemText), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                        if ($itemText !== '') { $parts[] = '• '.$itemText; }
                    }
                }
            }
            return trim(implode("\n", $parts));
        }
        return trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $value)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    /** Existing normalization is applied at both the HTTP and persistence boundaries. */
    public static function normalizeForStorage(?string $value): string
    {
        $text = self::plainText($value);
        $text = preg_replace('/[\t ]+\R/u', "\n", $text) ?? $text;
        return preg_replace('/\R{3,}/u', "\n\n", $text) ?? $text;
    }

    public static function forOffer(PDO $pdo, int $offerId): array
    {
        try {
            \App\Services\LeadSchemaService::ensure($pdo);
            $where = ['l.offer_id=:offer_id', 'l.source="offer_comment"'];
            if (self::hasDeletedColumn($pdo)) { $where[] = 'l.deleted_at IS NULL'; }
            $statement = $pdo->prepare('SELECT l.*, u.name AS user_name FROM leads l LEFT JOIN users u ON u.id=l.created_by WHERE '.implode(' AND ', $where).' ORDER BY l.created_at DESC, l.id DESC LIMIT 12');
            $statement->execute([':offer_id' => $offerId]);
            return $statement->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Offer comment leads could not be loaded: '.$e->getMessage());
            return [];
        }
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $statement = $pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));
            return $statement && (bool)$statement->fetchColumn();
        } catch (Throwable) { return false; }
    }

    private static function hasDeletedColumn(PDO $pdo): bool
    {
        try {
            $statement = $pdo->query('SHOW COLUMNS FROM leads LIKE '.$pdo->quote('deleted_at'));
            return $statement && (bool)$statement->fetchColumn();
        } catch (Throwable) { return false; }
    }
}
