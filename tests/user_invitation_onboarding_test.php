<?php
declare(strict_types=1);
namespace App\Services {
    // Capture invitations in memory; this test must never deliver a real message.
    final class MailDeliveryService {
        public static array $messages = [];
        public static function text(mixed ...$args): bool { self::$messages[] = $args; return true; }
    }
}
namespace {
    require __DIR__.'/support/mail_communication_bootstrap.php';
    use App\Services\{UserInvitationService as Invitations, UserInvitationTemplateService as Templates, MailTemplateSettingsService, MailDeliveryService, OfferSettingStore};
    $pdo=mailFixture();
    $pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,email TEXT,name TEXT,status TEXT,deleted_at TEXT,password_hash TEXT,force_password_change INTEGER,updated_at TEXT)');
    $pdo->exec("INSERT INTO users VALUES(7,'new','new@example.test','Änne Muster','invited',NULL,'original',1,NULL)");
    foreach (['app_url'=>'https://onboarding.example.test','offer_mail_from_email'=>'system@example.test'] as $key=>$value) OfferSettingStore::save($pdo,$key,$value);
    Invitations::send(1,[],$pdo,7,[]);
    mailSame(1,count(MailDeliveryService::$messages),'Invitation captured');
    mailSame('invited',$pdo->query('SELECT status FROM users')->fetchColumn(),'Invited account requires acceptance');
    mailSame(0,(int)$pdo->query('SELECT force_password_change FROM users')->fetchColumn(),'No forced password change');
    mailSame('original',$pdo->query('SELECT password_hash FROM users')->fetchColumn(),'Sending preserves credentials');
    $body=html_entity_decode(MailDeliveryService::$messages[0][2],ENT_QUOTES,'UTF-8');
    mailCheck(str_contains($body,'Microsoft-365-Konto'),'Microsoft instructions sent');
    mailCheck(str_contains($body,'/system/login/invite?token='),'Single-use activation link sent');
    Invitations::send(1,[],$pdo,7,[]);
    mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM user_invitation_tokens WHERE used_at IS NULL')->fetchColumn(),'Resend revokes earlier invitations');
    foreach (['locked','disabled','archived','deleted'] as $status) {
        $pdo->prepare('UPDATE users SET status=?')->execute([$status]);
        mailThrows(fn()=>Invitations::send(1,[],$pdo,7,[]),'können nicht eingeladen werden');
    }
    $pdo->exec("UPDATE users SET status='active',deleted_at=NOW()");
    mailThrows(fn()=>Invitations::send(1,[],$pdo,7,[]),'können nicht eingeladen werden');
    mailSame(2,count(MailDeliveryService::$messages),'No invitation sent for blocked accounts');
    $pdo->exec('UPDATE users SET deleted_at=NULL');
    Invitations::send(1,[],$pdo,7,[]);
    mailSame('active',$pdo->query('SELECT status FROM users')->fetchColumn(),'Resend keeps active user active');

    foreach (['Bitte öffnen Sie folgenden Link und legen Sie Ihr Passwort fest:', 'Bitte legen Sie Ihr Passwort fest:'] as $legacy) {
        OfferSettingStore::save($pdo,'user_invitation_mail_body',"Individuelle Begrüßung\n\n".$legacy."\n{invite.link}\nIndividueller Abschluss");
        $rendered=Templates::body($pdo,['name'=>'Änne Muster'],'https://onboarding.example.test/invitation');
        mailCheck(str_contains($rendered,'Microsoft-365-Konto') && !str_contains($rendered,'Passwort fest'),'Legacy template upgraded');
        mailCheck(str_contains($rendered,'Individuelle Begrüßung') && str_contains($rendered,'Individueller Abschluss'),'Custom content preserved');
        $groups=MailTemplateSettingsService::pageData($pdo);
        mailCheck(str_contains($groups[1]['fields']['user_invitation_mail_body']['value'],'Microsoft-365-Konto'),'Editor uses upgraded template');
    }
    $custom="Hallo {user.name}, bitte öffnen: {invite.link}. Ihr persönlicher Kontakt.";
    mailSame($custom,Templates::templateSanitize($custom),'Other custom templates preserved');
    echo "user invitation onboarding tests passed\n";
}
