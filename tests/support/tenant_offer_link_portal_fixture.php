<?php
declare(strict_types=1);
// Synthetic customer link of a further tenant for tenant_offer_link_portal_browser_test.js (decision V4).
// Runs ONLY against the local synthetic web instance (marker check). Actions: create <offer-id> | cleanup <link-id> <offer-id> <status>.
$runtime = '/private/tmp/weconnect-web-'.posix_geteuid();
if (trim((string)@file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-web-synthetic-only-v1') { fwrite(STDERR, "Synthetic web instance required\n"); exit(2); }
$site = $runtime.'/site';
spl_autoload_register(static function (string $class) use ($site): void {
    if (str_starts_with($class, 'App\\')) { $file = $site.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require $file; }
});
App\Core\Env::load($site.'/.env');
ini_set('pdo_mysql.default_socket', '/private/tmp/weconnect-mariadb-'.posix_geteuid().'/mysql.sock');
$pdo = App\Core\Database::pdo();
$action = $argv[1] ?? '';
if ($action === 'create') {
    $offer = (int)($argv[2] ?? 0);
    $row = $pdo->query('SELECT o.id,o.tenant_id,o.status,o.customer_contact_id,t.code FROM offers o JOIN app_tenants t ON t.id=o.tenant_id WHERE o.id='.$offer)->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['code'] === 'wenzel') { fwrite(STDERR, "Offer of a further tenant required\n"); exit(1); }
    $actor = (int)$pdo->query("SELECT id FROM users WHERE username='local-admin' LIMIT 1")->fetchColumn();
    $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    $sha = hash('sha256', $pdf);
    $relative = date('Y/m').'/'.$offer.'/'.bin2hex(random_bytes(24)).'.pdf';
    $path = $site.'/storage/offer_public_documents/'.$relative;
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
    file_put_contents($path, $pdf);
    $s = $pdo->prepare("INSERT INTO offer_documents(offer_id,document_type,archive_event,offer_status_snapshot,file_name,file_path,mime_type,file_size,sha256,archived_at,is_immutable,created_by,created_at) VALUES(?,'pdf','approved',?,?,?,'application/pdf',?,?,NOW(),1,?,NOW())");
    $s->execute([$offer, $row['status'], 'Angebot-Linktest.pdf', 'storage/offer_public_documents/'.$relative, strlen($pdf), $sha, $actor]);
    $document = (int)$pdo->lastInsertIdForTable('offer_documents');
    $token = bin2hex(random_bytes(32));
    $s = $pdo->prepare('INSERT INTO tenant_offer_customer_links(tenant_id,offer_id,document_id,created_by,recipient_contact_id,recipient_name,recipient_email,request_key,payload_hash,token_hash,storage_path,file_name,size_bytes,document_sha256,business_hash,expires_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6)+INTERVAL 7 DAY,UTC_TIMESTAMP(6))');
    $s->execute([(int)$row['tenant_id'], $offer, $document, $actor, (int)$row['customer_contact_id'], 'Linktest', 'linktest@example.invalid', bin2hex(random_bytes(16)), hash('sha256','p'), hash('sha256',$token), $relative, 'Angebot-Linktest.pdf', strlen($pdf), $sha, hash('sha256','b')]);
    $link = (int)$pdo->lastInsertIdForTable('tenant_offer_customer_links');
    // Synthetic exclusive test domain of the tenant (local DB only); the real domain is locked data-driven via enforceWorkspaceLock.
    $pdo->prepare('INSERT IGNORE INTO tenant_domains(domain,tenant_id,is_exclusive,requires_workspace,login_branding) VALUES(?,?,1,0,0)')->execute(['kunden.globalmind.test',(int)$row['tenant_id']]);
    echo json_encode(['link'=>$link, 'token'=>$token, 'offer'=>$offer, 'document'=>$document, 'status'=>$row['status'], 'sha256'=>$sha]);
    exit(0);
}
if ($action === 'cleanup') {
    [$link, $offer, $status] = [(int)($argv[2] ?? 0), (int)($argv[3] ?? 0), (string)($argv[4] ?? '')];
    $s = $pdo->prepare('SELECT document_id,storage_path FROM tenant_offer_customer_links WHERE id=?');$s->execute([$link]);$row = $s->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $pdo->prepare('DELETE FROM tenant_offer_customer_link_accesses WHERE link_id=?')->execute([$link]);
        $pdo->prepare('DELETE FROM tenant_offer_customer_links WHERE id=?')->execute([$link]);
        $pdo->prepare('DELETE FROM offer_documents WHERE id=?')->execute([(int)$row['document_id']]);
        @unlink($site.'/storage/offer_public_documents/'.$row['storage_path']);
    }
    $pdo->prepare('DELETE FROM offer_customer_actions WHERE offer_id=? AND customer_email=?')->execute([$offer, 'linktest@example.invalid']);
    $pdo->prepare("DELETE FROM offer_documents WHERE offer_id=? AND archive_event='accepted' AND created_at>=NOW()-INTERVAL 1 HOUR")->execute([$offer]);
    if ($status !== '') $pdo->prepare('UPDATE offers SET status=?,customer_response_status=NULL,customer_response_reason=NULL,customer_response_at=NULL,accepted_at=NULL WHERE id=?')->execute([$status, $offer]);
    $pdo->prepare('DELETE FROM tenant_domains WHERE domain=?')->execute(['kunden.globalmind.test']);
    echo "cleanup ok\n";
    exit(0);
}
fwrite(STDERR, "Unknown action\n");
exit(1);
