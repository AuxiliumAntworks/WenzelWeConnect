<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DatabaseSchema;
use PDO;
use Throwable;

/** Offer-wide PDF role overrides; absent roles retain individual contact defaults. */
final class OfferContactPdfService
{
    public const LABELS = ['area_lead'=>'Bereichsleitung','sales'=>'Kundenbetreuer','processor'=>'Innendienst','dispatcher'=>'Disponent','warehouse'=>'Lagerverwaltung'];

    public static function ensureSchema(PDO $pdo): void
    {
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'contact_pdf_roles_json')) { return; }
        try { $pdo->exec('ALTER TABLE offers ADD COLUMN contact_pdf_roles_json LONGTEXT NULL'); }
        catch (Throwable $e) { if (!DatabaseSchema::hasColumn($pdo, 'offers', 'contact_pdf_roles_json')) { throw $e; } }
    }

    /** null means an untouched historical offer, [] means intentional use of individual defaults. */
    public static function stored(PDO $pdo, int $offerId): ?array
    {
        if ($offerId <= 0 || !DatabaseSchema::hasColumn($pdo, 'offers', 'contact_pdf_roles_json')) { return null; }
        $stmt=$pdo->prepare('SELECT contact_pdf_roles_json FROM offers WHERE id=:id');
        $stmt->execute([':id'=>$offerId]);
        $raw=json_decode((string)($stmt->fetchColumn() ?: ''), true);
        return is_array($raw) ? self::normalize($raw) : null;
    }

    public static function forPdf(PDO $pdo, int $offerId, array $blockData): array
    {
        return self::stored($pdo, $offerId) ?? (is_array($blockData['contact_output_roles'] ?? null)
            ? OfferContactBlockService::outputRoles($blockData) : []);
    }

    public static function forForm(PDO $pdo, int $offerId): array
    {
        // Only new offers start with area leadership hidden; preserve historical output.
        if ($offerId <= 0) { return ['area_lead' => 0]; }
        $stored=self::stored($pdo, $offerId);
        if ($stored !== null) { return $stored; }
        if ($offerId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) {
            $stmt=$pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=:id AND COALESCE(is_enabled,1)=1 ORDER BY sort_order,id');
            $stmt->execute([':id'=>$offerId]);
            $roles=null;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $block) {
                $data=json_decode((string)($block['data_json'] ?? ''),true);
                if (!is_array($data)) { continue; }
                if (!OfferContactBlockService::isPersons($block) || !is_array($data['contact_output_roles'] ?? null)) { continue; }
                $current=OfferContactBlockService::outputRoles($data);
                // Multiple historical person blocks: preserve every previously enabled role.
                if ($roles===null) { $roles=$current; }
                else { foreach ($current as $role=>$value) { $roles[$role]=max($roles[$role],$value); } }
            }
            if ($roles!==null) { return self::normalize($roles); }
        }
        return [];
    }

    public static function save(PDO $pdo, int $offerId, array $post): void
    {
        if ($offerId<=0 || (!isset($post['offer_contact_pdf_present']) && !isset($post['offer_order_mail_pdf_present']) && !isset($post['offer_sales_order_mail_present']) && !isset($post['offer_daily_order_mail_present']) && !isset($post['offer_contact_function_present']))) { return; }
        $previous=self::forForm($pdo,$offerId);
        $posted=is_array($post['offer_contact_pdf'] ?? null) ? $post['offer_contact_pdf'] : [];
        $roles=$previous;
        foreach (isset($post['offer_contact_pdf_present']) ? self::LABELS : [] as $role=>$label) {
            // Lagerverwaltung wird nur nach Migration 499 angeboten; ohne Schalter nichts speichern.
            if ($role === 'warehouse' && !OfferContactRoleService::warehouseReady($pdo)) { continue; }
            $enabled=isset($posted[$role]) && is_scalar($posted[$role]) && !empty($posted[$role]) ? 1 : 0;
            // An unchanged checked role without an override keeps per-contact preferences.
            if ($enabled !== ($previous[$role] ?? 1)) { $roles[$role]=$enabled; }
        }
        $hidden = OfferOrderMailPdfService::fromPost($pdo, $offerId, $post);
        if ($hidden) $roles[OfferOrderMailPdfService::KEY] = $hidden;
        $salesOrderMails=OfferSalesOrderMailService::fromPost($pdo,$offerId,$post);
        if ($salesOrderMails) $roles[OfferSalesOrderMailService::KEY]=$salesOrderMails;
        $dailyOrderMail=OfferDailyOrderMailService::fromPost($pdo,$offerId,$post);
        if ($dailyOrderMail!==null) $roles[OfferDailyOrderMailService::KEY]=$dailyOrderMail;
        $functionDisplay=OfferContactFunctionPdfService::fromPost($pdo,$offerId,$post);
        if ($functionDisplay!==null) $roles[OfferContactFunctionPdfService::KEY]=$functionDisplay;
        self::ensureSchema($pdo);
        $stmt=$pdo->prepare('UPDATE offers SET contact_pdf_roles_json=:roles WHERE id=:id');
        $stmt->execute([':roles'=>json_encode($roles,JSON_THROW_ON_ERROR), ':id'=>$offerId]);
    }

    private static function normalize(array $raw): array
    {
        $roles=[];
        foreach (self::LABELS as $role=>$label) {
            if (array_key_exists($role,$raw)) { $roles[$role]=is_scalar($raw[$role]) && !empty($raw[$role]) ? 1 : 0; }
        }
        return $roles;
    }
}
