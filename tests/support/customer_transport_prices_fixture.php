<?php
declare(strict_types=1);
require_once __DIR__.'/transport_order_fixture.php';
function priceSchema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(255));INSERT INTO customers VALUES(1,'Synthetischer Kunde mit langem Unternehmensnamen'),(2,'Zweiter Kunde'),(3,'Kunde ohne Aufträge');
    CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(255) DEFAULT 'Synthetischer Benutzer',status VARCHAR(20),device_authentication_required TINYINT DEFAULT 1);INSERT INTO users(id,status) VALUES(1,'active'),(2,'active'),(3,'active');
    CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(80),name VARCHAR(80));INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'reader','Reader');
    CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id));INSERT INTO user_roles VALUES(1,1),(2,2),(3,3);
    CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80));INSERT INTO permissions VALUES(1,'customers.edit'),(2,'customers.view');
    CREATE TABLE role_permissions(role_id INT,permission_id INT,PRIMARY KEY(role_id,permission_id));INSERT INTO role_permissions VALUES(2,1),(2,2),(3,2);
    CREATE TABLE offer_settings(setting_key VARCHAR(255) PRIMARY KEY,setting_value LONGTEXT,is_active TINYINT DEFAULT 1);
    CREATE TABLE user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME);INSERT INTO user_webauthn_credentials VALUES(1,1,NULL),(2,2,NULL),(3,3,NULL);
    CREATE TABLE leads(id BIGINT UNSIGNED PRIMARY KEY,updated_by INT,updated_at DATETIME,status_code VARCHAR(40) DEFAULT 'completed',completed_at DATETIME DEFAULT '2026-10-20 10:00:00',customer_id INT,tenant_id INT,deleted_at DATETIME,start_at DATETIME NULL,created_at DATETIME DEFAULT '2026-10-23 10:00:00',source VARCHAR(30) DEFAULT 'public_request',metadata_json LONGTEXT,INDEX idx_customer(customer_id),INDEX idx_tenant_customer(tenant_id,customer_id));
    CREATE TABLE public_lead_requests(id BIGINT UNSIGNED PRIMARY KEY,token VARCHAR(80),lead_id BIGINT UNSIGNED,request_kind VARCHAR(20),pickup_zip VARCHAR(30),pickup_city VARCHAR(120),delivery_zip VARCHAR(30),delivery_city VARCHAR(120),INDEX idx_lead(lead_id));
    CREATE TABLE public_transport_order_parts(id BIGINT PRIMARY KEY,request_id BIGINT UNSIGNED,position_no INT,fields_json LONGTEXT,extracted_json LONGTEXT,order_document_id BIGINT,delivery_document_id BIGINT,UNIQUE KEY uq_position(request_id,position_no));
    CREATE TABLE lead_documents(id BIGINT PRIMARY KEY,lead_id BIGINT,original_name VARCHAR(255),storage_path VARCHAR(500),mime_type VARCHAR(120),file_size BIGINT);
    CREATE TABLE lead_entries(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,lead_id BIGINT UNSIGNED,user_id INT UNSIGNED,entry_text LONGTEXT,result_code VARCHAR(40),follow_up_at DATETIME,created_at DATETIME,updated_at DATETIME,INDEX idx_lead_entries_lead(lead_id,created_at,id));
    CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(40),entity_id VARCHAR(40),ip_address VARCHAR(45),user_agent VARCHAR(255),message TEXT,new_data TEXT,created_at DATETIME);
    CREATE TABLE app_tenants(id INT PRIMARY KEY,access_enabled TINYINT);INSERT INTO app_tenants VALUES(1,1),(2,1);
    CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(20));INSERT INTO user_tenant_memberships VALUES(2,1,'active'),(3,1,'active');
    CREATE TABLE tenant_workspace_releases(tenant_id INT,is_ready TINYINT);INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1);
    CREATE TABLE tenant_permission_scopes(tenant_id INT,scope_code VARCHAR(40),is_enabled TINYINT);INSERT INTO tenant_permission_scopes VALUES(1,'leads',1),(2,'leads',1);
    CREATE TABLE tenant_user_roles(user_id INT,tenant_id INT,role_id INT);INSERT INTO tenant_user_roles VALUES(2,1,2),(3,1,3);
    CREATE TABLE tenant_role_permissions(tenant_id INT,role_id INT,scope_code VARCHAR(40),access_level INT);INSERT INTO tenant_role_permissions VALUES(1,2,'leads',3),(1,3,'leads',2);
    CREATE TABLE tenant_user_permission_overrides(user_id INT,tenant_id INT,scope_code VARCHAR(40),access_level INT);");
    $lead=$pdo->prepare('INSERT INTO leads(id,customer_id,tenant_id,deleted_at) VALUES(?,?,?,NULL)');
    $req=$pdo->prepare("INSERT INTO public_lead_requests(id,lead_id,request_kind,pickup_zip,pickup_city,delivery_zip,delivery_city) VALUES(?,?,'order','8010','Graz','20095','Hamburg')");
    for($i=1;$i<=55;$i++) {$lead->execute([$i,$i===55?2:1,$i===54?2:1]);$req->execute([$i,$i]);}
    $pdo->exec("UPDATE leads SET start_at='2026-10-21 14:00:00' WHERE id=51;UPDATE leads SET deleted_at=NOW() WHERE id=53;UPDATE public_lead_requests SET request_kind='request' WHERE id=52");
    $pdo->exec("UPDATE public_lead_requests SET token=CONCAT('ORD-TEST-',id);UPDATE users SET name=CONCAT('Testperson ',id)");
    $part=$pdo->prepare('INSERT INTO public_transport_order_parts(id,request_id,position_no,fields_json) VALUES(?,?,?,?)');
    foreach([1,2] as $n) $part->execute([$n,51,$n,json_encode(['reference'=>'KUNDE-'.$n.'-'.str_repeat('1234',12),'pickup_zip'=>'8010','pickup_city'=>'Graz','delivery_zip'=>$n===1?'20095':'6068','delivery_city'=>$n===1?'Hamburg':str_repeat('Mils langer Ortsname ',5)])]);
    $pdo->exec("UPDATE public_transport_order_parts SET extracted_json='{\"extracted\":{\"order_date\":\"2026-10-22\"}}',order_document_id=id*10,delivery_document_id=id*10+1;INSERT INTO lead_documents VALUES(10,51,'CMR 1.pdf','synthetic/1.pdf','application/pdf',100),(11,51,'LS 1.pdf','synthetic/2.pdf','application/pdf',100),(20,51,'CMR 2.pdf','synthetic/3.pdf','application/pdf',100),(21,51,'LS 2.pdf','synthetic/4.pdf','application/pdf',100)");

}
