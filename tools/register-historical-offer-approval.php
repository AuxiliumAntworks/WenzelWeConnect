<?php
declare(strict_types=1);

// Administrative one-off transition. No feature activation, approval decision or mail delivery.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$usage = <<<'TEXT'
Historische Angebotsfreigabe: ausdrücklichen Bestandsübergang vorbereiten/registrieren.
Erfasst genehmigte/versendete Altstände oder eindeutige offene historische Runden.

Nur-Lese-Vorschau (Standard):
  php tools/register-historical-offer-approval.php --actor=ID --tenant=ID --offer=ID
Registrierung ausschließlich des zuvor geprüften Einzelstands:
  php tools/register-historical-offer-approval.php --actor=ID --tenant=ID --offer=ID --apply --expected=HASH --request=32_HEX_ZEICHEN

Erfordert einen aktiven globalen Sysadmin als Akteur. Ausgabe immer JSON.
Die Registrierung schreibt einen Übergangsnachweis, keine Freigabe und keine PDF-Bindung.
Sie aktiviert keinen Mandantenpfad. Historische PDFs/Entscheidungen bleiben unverändert.
TEXT;
if ($argc === 2 && $argv[1] === '--help') { echo $usage.PHP_EOL; exit(0); }

try {
    $options=[];
    foreach (array_slice($argv,1) as $arg) {
        if ($arg === '--apply') { $key='apply'; $value=true; }
        elseif (preg_match('/^--(actor|tenant|offer|expected|request)=(.+)$/D',$arg,$match)) { $key=$match[1]; $value=$match[2]; }
        else throw new InvalidArgumentException('Unbekanntes Argument. Hilfe: --help');
        if (array_key_exists($key,$options)) throw new InvalidArgumentException('Argument doppelt: '.$key);
        $options[$key]=$value;
    }
    foreach (['actor','tenant','offer'] as $key) {
        $value=$options[$key]??'';
        if (!is_string($value)||!preg_match('/^[1-9][0-9]*$/D',$value)||filter_var($value,FILTER_VALIDATE_INT)===false) throw new InvalidArgumentException('Positive ID erforderlich: --'.$key);
        $options[$key]=(int)$value;
    }
    $apply=$options['apply']??false;
    if ($apply) {
        if (!preg_match('/^[a-f0-9]{64}$/D',$options['expected']??'')||!preg_match('/^[a-f0-9]{32}$/D',$options['request']??'')) throw new InvalidArgumentException('Anwenden erfordert den Vorschau-Hash und einen eindeutigen Auftragsschlüssel.');
    } elseif (isset($options['expected'])||isset($options['request'])) throw new InvalidArgumentException('--expected/--request sind nur zusammen mit --apply zulässig.');

    require dirname(__DIR__).'/app/bootstrap.php';
    \App\Core\Env::load(dirname(__DIR__).'/.env');
    $pdo=\App\Core\Database::pdo();
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
    $service=new \App\Tenancy\TenantOfferLegacyApprovalTransition($pdo);
    $result=$apply
        ? ['mode'=>'registered','tenant_id'=>$options['tenant'],'offer_id'=>$options['offer'],
            'audit_id'=>$service->register($options['actor'],$options['tenant'],$options['offer'],$options['expected'],$options['request'])]
        : $service->preview($options['actor'],$options['tenant'],$options['offer']);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR,'Bestandsübergang fehlgeschlagen: '.$error->getMessage().PHP_EOL);
    exit(1);
}
