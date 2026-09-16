<?php
declare(strict_types=1);
require_once __DIR__.'/offer_text_content_bootstrap.php';
require_once __DIR__.'/offer_pdf_document_bootstrap.php';

function current_user_id(): ?int { return $GLOBALS['pdfGenerationActor'] ?? 104; }

$contactPdo->query('ALTER TABLE customers ADD COLUMN load_securing_requirements TEXT');
foreach (['load_securing_mode TEXT', 'load_securing_requirements TEXT', 'show_load_securing INTEGER'] as $column) {
    $contactPdo->query('ALTER TABLE offers ADD COLUMN '.$column);
}
$contactPdo->exec('CREATE TABLE customer_load_securing_images (id INTEGER PRIMARY KEY,customer_id INTEGER,original_name TEXT,storage_path TEXT,mime_type TEXT,size_bytes INTEGER,sort_order INTEGER,created_at TEXT)');

// Recipient assets and PDF components use their real autoloaded classes.

function pdfGenerationTestOffer(array $overrides = []): array {
    return $overrides + pdfDocumentTestOffer() + [
        'title'=>'Logistik & Transport', 'project_name'=>'Regressionsprüfung',
        'street'=>'Musterstraße 1', 'street_addition'=>'Halle Süd', 'zip'=>'8010', 'city'=>'Graz',
        'country_code'=>'AT', 'contact_email'=>'test@example.test', 'valid_until'=>'2026-09-30',
        'customer_logo_path'=>'', 'show_load_securing'=>0,
    ];
}

function pdfGenerationTestRows(string $flow = 'none'): array {
    return ['blocks'=>[
        pdfDocumentTestBlock('intro.signature','Einleitung','free_text',['page_break_mode'=>$flow],['id'=>1,'offer_id'=>10,'content'=>pdfGenerationTestText('Guten Tag, Grüße aus Österreich.')]),
        pdfDocumentTestBlock('custom.text','Leistungen','free_text',[],['id'=>2,'offer_id'=>10,'display_number'=>'1','content'=>pdfGenerationTestText('Dąbek &amp; Åström: Transport und Lagerung.')]),
        pdfDocumentTestBlock('custom.table','Konditionen','table',['table_headers'=>['Leistung','Preis'],'table_rows'=>[['Transport','EUR 100,00'],['Lagerung','EUR 50,00']]],['id'=>3,'offer_id'=>10,'display_number'=>'2']),
    ],'freight'=>[]];
}

function pdfGenerationTestText(string $text): string {
    return json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$text]]]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}
