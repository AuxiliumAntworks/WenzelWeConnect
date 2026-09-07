<?php
declare(strict_types=1);
require_once __DIR__.'/mail_communication_bootstrap.php';

function communicationFixture(): MailTestPdo
{
    $pdo = mailFixture();
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, username TEXT, email TEXT, m365_display_name TEXT, signature_text TEXT, wenzel_contact_id INTEGER)');
    $pdo->exec("INSERT INTO users VALUES (7,'Jörg Müller','joerg@example.test','joerg@example.test','Jörg Müller',NULL,11),(8,'Özlem Groß','ozlem@example.test','ozlem@example.test',NULL,NULL,12)");
    $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, email TEXT, customer_logo_path TEXT)');
    $pdo->exec("INSERT INTO customers VALUES (1,'Müller & Söhne','kunde@example.test','')");
    $pdo->exec('CREATE TABLE customer_contacts (id INTEGER PRIMARY KEY, email TEXT, salutation TEXT, title TEXT, first_name TEXT, last_name TEXT)');
    $pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, offer_number TEXT, title TEXT, status TEXT, customer_id INTEGER, customer_contact_id INTEGER, created_at TEXT, updated_at TEXT, updated_by INTEGER, sent_at TEXT, delivered_at TEXT, offer_company_id INTEGER)');
    $pdo->exec("INSERT INTO offers (id,offer_number,title,status,customer_id,created_at,updated_at) VALUES (21,'ANG-Ä-21','Überführung Österreich','draft',1,NOW(),NOW()),(22,'ANG-22','Zweites Angebot','draft',1,NOW(),NOW())");
    $pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY, name TEXT, email TEXT, is_active INTEGER, sort_order INTEGER, department_id INTEGER, area_id INTEGER, role_id INTEGER)');
    $pdo->exec("INSERT INTO wenzel_contacts VALUES (11,'Jörg Müller','joerg@example.test',1,1,NULL,NULL,NULL),(12,'Özlem Groß','ozlem@example.test',1,2,NULL,NULL,NULL),(13,'Inaktiv','inaktiv@example.test',0,3,NULL,NULL,NULL)");
    $pdo->exec('CREATE TABLE offer_contact_assignments (offer_id INTEGER, contact_id INTEGER, assignment_role TEXT)');
    $pdo->exec('CREATE TABLE offer_mail_log (id INTEGER PRIMARY KEY AUTOINCREMENT, offer_id INTEGER, sent_by INTEGER, to_email TEXT, cc_email TEXT, bcc_email TEXT, reply_to_email TEXT, subject TEXT, body TEXT, attachment_filename TEXT, status TEXT, error_message TEXT, sender_connection_id INTEGER, sender_mailbox_id INTEGER, from_email TEXT, created_at TEXT)');
    $pdo->exec('CREATE TABLE offer_documents (id INTEGER PRIMARY KEY AUTOINCREMENT, offer_id INTEGER, document_type TEXT, file_name TEXT, file_path TEXT, mime_type TEXT, file_size INTEGER, sha256 TEXT, is_immutable INTEGER, created_by INTEGER, created_at TEXT)');
    App\Services\OfferApprovalSchemaService::ensure($pdo);
    return $pdo;
}
function communicationOffer(PDO $pdo, int $id=21): array {
    $stmt=$pdo->prepare('SELECT o.*, c.name AS customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id');$stmt->execute([':id'=>$id]);return $stmt->fetch();
}
function communicationSetting(PDO $pdo,string $key,string $value): void {
    $GLOBALS['mail_settings'][$key]=$value;
    App\Services\OfferSettingStore::save($pdo,$key,$value);
}
final class RecordingOfferTransport implements App\Services\MailTransport {
    public array $messages=[];
    public array $responses=[];
    public function send(App\Services\MailMessage $message): bool {
        $this->messages[]=$message;
        $response=array_shift($this->responses) ?? true;
        if($response instanceof Throwable)throw $response;
        return $response;
    }
}
