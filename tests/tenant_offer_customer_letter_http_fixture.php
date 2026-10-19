<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('TENANT_OFFER_CUSTOMER_LETTER_HTTP_TEST',true);
require __DIR__.'/tenant_offer_customer_letter_pdf_mariadb_test.php';
