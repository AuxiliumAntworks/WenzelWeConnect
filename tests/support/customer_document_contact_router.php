<?php
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/document-contact'){require __DIR__.'/customer_document_contact_page.php';return;}
return false;
