<?php
declare(strict_types=1);
use App\Core\{Database,Env};
use App\Services\MailLogService;
use App\Tenancy\TenantTenderMailActivation;
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
$root=dirname(__DIR__);require $root.'/app/bootstrap.php';Env::load($root.'/.env');
$options=getopt('',['apply','json','actor:','internal-log:','external-log:','mail-revision:','receipt-confirmed','confirm:']);
try {
    foreach (['internal-log','external-log','mail-revision'] as $name) if (!isset($options[$name]) || !ctype_digit((string)$options[$name])) throw new RuntimeException('Parameter --'.$name.'=<Zahl> erforderlich.');
    $activation=new TenantTenderMailActivation(Database::pdo(),new MailLogService());
    $arguments=[(int)$options['internal-log'],(int)$options['external-log'],(int)$options['mail-revision']];
    $preview=$activation->inspect(...$arguments);
    if (isset($options['apply'])) {
        if (($options['confirm']??'')!=='ACTIVATE_WENZEL_TENDER_MAIL_V1') throw new RuntimeException('--confirm=ACTIVATE_WENZEL_TENDER_MAIL_V1 erforderlich.');
        $parent=dirname($root).'/private';
        if (!is_dir($parent) || is_link($parent)) throw new RuntimeException('Privates Nachweisverzeichnis fehlt.');
        $directory=$parent.'/tenant-tender-mail-activation-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
        if (!mkdir($directory,0700)) throw new RuntimeException('Nachweisverzeichnis nicht angelegt.');
        $result=$activation->apply((int)($options['actor']??0),...array_merge($arguments,[isset($options['receipt-confirmed']),$directory]));
        $result['evidence_directory']=$directory;
    } else $result=$preview;
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) { fwrite(STDERR,'Ausschreibungs-Mailfreigabe fehlgeschlagen: '.$error->getMessage().PHP_EOL);exit(1); }
