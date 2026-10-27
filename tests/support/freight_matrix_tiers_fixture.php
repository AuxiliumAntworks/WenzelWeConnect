<?php
declare(strict_types=1);
// Synthetic socket-only fixture; never reads the project .env.
if(PHP_SAPI!=='cli')throw new RuntimeException('CLI only');
$runtime='/private/tmp/weconnect-design-mariadb-'.posix_geteuid();
if(is_link($runtime)||fileowner($runtime)!==posix_geteuid())throw new RuntimeException('Invalid fixture owner');
if(trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Not synthetic');
$db=trim(file_get_contents($runtime.'/fixture-db.txt'));if(!preg_match('/^weconnect_design_test_[a-f0-9]+$/D',$db))throw new RuntimeException('Invalid fixture');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db,posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('ALTER TABLE design_settings ADD COLUMN IF NOT EXISTS setting_type VARCHAR(20), ADD COLUMN IF NOT EXISTS label TEXT, ADD COLUMN IF NOT EXISTS description TEXT, ADD COLUMN IF NOT EXISTS created_at DATETIME');
$pdo->exec('ALTER TABLE branding_assets ADD COLUMN IF NOT EXISTS asset_type VARCHAR(40), ADD COLUMN IF NOT EXISTS name TEXT, ADD COLUMN IF NOT EXISTS mime_type TEXT, ADD COLUMN IF NOT EXISTS is_svg INT, ADD COLUMN IF NOT EXISTS created_at DATETIME, ADD COLUMN IF NOT EXISTS updated_at DATETIME');
$pdo->exec("DELETE FROM offer_settings WHERE setting_key='pdf_freight_matrix_row_spacing_tiers'");
$pdo->exec("INSERT INTO offer_settings(setting_key,setting_value) VALUES('pdf_freight_matrix_row_padding_mm','1'),('pdf_freight_matrix_large_row_padding_mm','0.35') ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
$pdo->exec("UPDATE design_settings SET setting_value='44' WHERE setting_key='button_height_px'");
echo 'Prepared synthetic full legacy design form';
