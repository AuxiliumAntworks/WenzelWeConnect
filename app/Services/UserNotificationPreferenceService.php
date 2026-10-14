<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

final class UserNotificationPreferenceService
{
    public const PDF_VISIBLE = 'offers.contact_pdf_visible';

    public static function definitions(): array
    {
        $labels = [
            'customer_offer_created'=>'Angebot für meinen Kunden angelegt (zusätzliche Vorabinformation)',
            'customer_lead_created'=>'Neuer Lead für meinen Kunden',
            'customer_lead_changed'=>'Änderungen an Leads meiner Kunden',
            'lead_responsible_changed'=>'Neue oder geänderte Leads, für die ich verantwortlich bin',
            'offer_sent'=>'Angebot an den Kunden versendet (Kundenbetreuerinformation)',
            'offer_mail_copy'=>'Kopie meiner versendeten Angebotsmails',
            'offer_approval_requested'=>'Angebotsfreigabe angefordert',
            'offer_approval_granted'=>'Angebotsfreigabe erteilt',
            'offer_customer_response'=>'Kundenreaktionen im Angebotsportal',
            'offer_reminder'=>'Erinnerungen an offene Angebote (Kundenbetreuer)',
            'tender_portal_login'=>'Login-Erinnerungen für meine Ausschreibungsportale',
            'tender_reminder'=>'Erinnerungen an Ausschreibungen und Fristen',
            'tender_price_request'=>'Ausschreibungen: Preisanfragen und Informationen',
            'tender_result'=>'Ausschreibungen: Ergebnisse und Rückmeldungen',
            'tender_approval'=>'Ausschreibungen: Freigabeanforderungen',
            'spot_price_request'=>'Neue oder aktualisierte Spot-Preisanfragen',
            'spot_price_changed'=>'Statusänderungen meiner Spot-Preisanfragen',
            'sales_assignment_requested'=>'Änderung einer Kundenbetreuer-Zuordnung angefordert',
            'improvement_received'=>'Neue Verbesserungsvorschläge (Systemadministration)',
            'improvement_confirmation'=>'Eingangsbestätigung meiner Verbesserungsvorschläge',
            'newsletter_status'=>'Statusmeldungen zum Newsletter-Versand',
            'public_request'=>'Neue öffentliche Kundenanfragen',
            'operational_report'=>'Automatische Prüf- und Importberichte',
        ];
        $definitions=[];
        foreach ($labels as $event=>$label) {
            $definitions['notifications.'.$event] = [
                'input_name'=>'notify_'.$event, 'type'=>'boolean', 'default'=>$event !== 'customer_offer_created',
                'label'=>$label, 'description'=>'E-Mail erhalten, wenn ich als Empfänger dieses Ereignisses vorgesehen bin.',
                'group'=>'Benachrichtigungen per E-Mail', 'permission'=>null,
            ];
        }
        foreach (['customer_offer_created','customer_lead_created','customer_lead_changed'] as $event) {
            $definitions['notifications.'.$event]['description']='Meine Kunden sind Unternehmen, bei denen mein verknüpfter Wenzel-Kontakt als Standard-Kundenbetreuer hinterlegt ist.';
        }
        $definitions['notifications.customer_offer_created']['description'] .= ' Zusätzliche E-Mail bereits beim Anlegen, vor dem Kundenversand. Standardmäßig ausgeschaltet; für reine Versandinformationen ausgeschaltet lassen.';
        $definitions['notifications.offer_sent']['description'] = 'E-Mail nach erfolgreichem Kundenversand, wenn ich dem Angebot als Kundenbetreuer zugeordnet bin. Standardmäßig eingeschaltet; eine eigene Kopie als An/CC/BCC-Empfänger ersetzt diese Information.';
        $definitions[self::PDF_VISIBLE]=[
            'input_name'=>'offer_contact_pdf_visible', 'type'=>'boolean', 'default'=>true,
            'label'=>'Meinen Ansprechpartner standardmäßig im Angebots-PDF anzeigen',
            'description'=>'Vorbelegung für neue Ansprechpartner-Zuordnungen. Die Auswahl im einzelnen Angebot kann davon abweichen; bestehende Zuordnungen bleiben erhalten.',
            'group'=>'Angebots-PDF', 'permission'=>null,
        ];
        return $definitions;
    }

    public static function enabled(PDO $pdo, int $userId, string $event): bool
    {
        return UserPreferenceService::boolean($pdo, $userId, 'notifications.'.$event);
    }

    /** Explicit contact links take precedence over the legacy email association. */
    public static function usersForContact(PDO $pdo, int $contactId): array
    {
        if ($contactId < 1 || !DatabaseSchema::tableExists($pdo, 'users')) { return []; }
        if (DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id')) {
            $stmt=$pdo->prepare('SELECT * FROM users WHERE wenzel_contact_id=:id ORDER BY id');
            $stmt->execute([':id'=>$contactId]);
            $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($rows) { return $rows; }
        }
        if (!DatabaseSchema::tableExists($pdo, 'wenzel_contacts')) { return []; }
        $unlinked=DatabaseSchema::hasColumn($pdo,'users','wenzel_contact_id') ? ' AND (u.wenzel_contact_id IS NULL OR u.wenzel_contact_id=0)' : '';
        $stmt=$pdo->prepare('SELECT u.* FROM users u JOIN wenzel_contacts wc ON LOWER(TRIM(u.email))=LOWER(TRIM(wc.email)) WHERE wc.id=:id AND TRIM(wc.email)<>\'\''.$unlinked.' ORDER BY u.id');
        $stmt->execute([':id'=>$contactId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function active(array $user): bool
    {
        return (!isset($user['status']) || $user['status']==='active') && (!isset($user['is_active']) || (bool)$user['is_active']);
    }

    public static function allowsEmail(PDO $pdo, string $email, string $event, int $contactId=0): bool
    {
        // Old installations without preferences retain their existing delivery behavior.
        if (!DatabaseSchema::tableExists($pdo, 'user_preferences') || !DatabaseSchema::tableExists($pdo, 'users')) { return true; }
        $users=$contactId>0 ? self::usersForContact($pdo,$contactId) : [];
        if (!$users) {
            $stmt=$pdo->prepare('SELECT * FROM users WHERE LOWER(TRIM(email))=LOWER(TRIM(:email))');
            $stmt->execute([':email'=>$email]);$users=$stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$users && DatabaseSchema::hasColumn($pdo,'users','wenzel_contact_id') && DatabaseSchema::tableExists($pdo,'wenzel_contacts')) {
                $stmt=$pdo->prepare('SELECT u.* FROM users u JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id WHERE LOWER(TRIM(wc.email))=LOWER(TRIM(:email))');
                $stmt->execute([':email'=>$email]);$users=$stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        foreach ($users as $user) {
            if (!self::active($user) || !self::enabled($pdo,(int)$user['id'],$event)) { return false; }
        }
        return true;
    }

    public static function filterEmails(PDO $pdo, string $emails, string $event): string
    {
        $result=[];
        foreach (preg_split('/[,;]+/', $emails) ?: [] as $email) {
            $email=trim($email);
            if ($email!=='' && self::allowsEmail($pdo,$email,$event)) { $result[]= $email; }
        }
        return implode(', ', $result);
    }

    public static function pdfVisible(PDO $pdo, int $contactId): bool
    {
        if (!DatabaseSchema::tableExists($pdo,'user_preferences')) { return true; }
        foreach (self::usersForContact($pdo,$contactId) as $user) {
            if (!UserPreferenceService::boolean($pdo,(int)$user['id'],self::PDF_VISIBLE)) { return false; }
        }
        return true;
    }
}
