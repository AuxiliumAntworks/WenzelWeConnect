<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(in_array('--help',$argv,true)){
    echo "Vorschau: php tools/lead-microsoft-legacy-adopt.php --actor=ID --kind=lead --id=ID --binding=ID\n";
    echo "Nach eigener Prüfung der historischen Quelle: Vorschau-JSON außerhalb public speichern, historical_source_verified auf true setzen.\n";
    echo "Einzelne Übernahme: php tools/lead-microsoft-legacy-adopt.php --actor=ID --apply=/absoluter/privater/plan.json --reason='Nachweis der historischen Quelle'\n";
    echo "Nur aktiver globaler Sysadmin. Pro Aufruf ein Datensatz, aktuelle Rechte und unveränderter Prüfstand erforderlich. Keine Microsoft-Abfrage, keine automatische Kandidatenauswahl. Keine Inhalte/Objekt-IDs in der Ausgabe.\n";exit;
}
require dirname(__DIR__).'/vendor/autoload.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');
try {
    $options=getopt('',['actor:','kind:','id:','binding:','apply:','reason:']);
    $positive=static function(mixed $value):int{
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false)throw new InvalidArgumentException('Positive ID erforderlich.');return $id;
    };
    $actor=$positive($options['actor']??0);
    $service=new \App\Services\LeadLegacyMicrosoftAdoption(\App\Core\Database::pdo());
    if(isset($options['apply'])){
        $path=realpath($options['apply']);$public=realpath(dirname(__DIR__).'/public');
        if(!$path||!is_file($path)||filesize($path)>16384||($public&&str_starts_with($path,$public.DIRECTORY_SEPARATOR)))throw new InvalidArgumentException('Kleines privates Vorschau-JSON außerhalb public erforderlich.');
        $proposal=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($proposal))throw new InvalidArgumentException('Ungültiges Vorschau-JSON.');
        $result=$service->apply($actor,$proposal,(string)($options['reason']??''));
    } else $result=$service->proposal($actor,(string)($options['kind']??''),$positive($options['id']??0),$positive($options['binding']??0));
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
} catch(Throwable $error) {
    // SQL duplicate-key messages can contain Microsoft IDs; do not expose them in rollout logs.
    $message=$error instanceof PDOException?'Datenbankkonflikt: keine Übernahme. Bestehende Zielzuordnung prüfen.':$error->getMessage();
    fwrite(STDERR,'Bestandsübernahme abgebrochen: '.$message."\n");exit(1);
}
