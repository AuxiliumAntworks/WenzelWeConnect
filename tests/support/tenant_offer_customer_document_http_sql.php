<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/tenant_offer_customer_document_http_database.php';$p=documentHttpTestDatabase();$v=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$q=$p->prepare($v['sql']);$q->execute($v['params']??[]);echo json_encode($q->columnCount()?$q->fetchAll():[]);
