<?php
declare(strict_types=1);
require_once __DIR__.'/portal_reminder_lead_bootstrap.php';
function packageFixture(): MailTestPdo {
    $pdo = domainFixture();
    foreach (['parent_customer_id','city','country_code','status','legal_name','uid_number','street','zip','website'] as $column) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN '.$column.' TEXT');
    }
    $pdo->exec("UPDATE customers SET status='active',city='Graz',country_code='AT',main_customer_number='K00001',phone='+43 316 123456'");
    $pdo->exec('ALTER TABLE customer_contacts ADD COLUMN is_primary INTEGER DEFAULT 0');
    App\Services\CustomerAddressSchemaService::ensure($pdo);
    App\Services\LeadCalendarSchemaService::ensure($pdo);
    return $pdo;
}
function packageCalendarConnection(PDO $pdo, int $userId = 8): void {
    App\Services\M365LegacyCalendarConnectionService::save($pdo, $userId, ['access_token'=>'controlled-calendar', 'refresh_token'=>'controlled-refresh', 'expires_in'=>3600], ['mail'=>'calendar@example.test']);
    $pdo->prepare('UPDATE user_m365_calendar_connections SET appointment_calendar_id="appointments",appointment_calendar_name="Wenzel WeConnect",lead_calendar_id="leads",lead_calendar_name="Wenzel WeLead" WHERE user_id=:id')->execute([':id'=>$userId]);
}
