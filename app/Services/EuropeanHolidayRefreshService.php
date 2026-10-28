<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Core\AuditedPDO;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

final class EuropeanHolidayRefreshService
{
    public function __construct(private readonly PDO $pdo, private readonly ?EuropeanHolidayAiService $ai = null, private readonly ?EuropeanHolidayVerificationService $verification = null) {}

    public static function years(?DateTimeImmutable $now = null): array
    {
        $year=(int)($now ?? new DateTimeImmutable('now',new DateTimeZone('Europe/Vienna')))->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y');
        return range($year,$year+3);
    }

    public static function coverage(PDO $pdo): array
    {
        $years=self::years();$total=count($years)*count(EuropeanHolidayService::countryNames());
        if(!DatabaseSchema::tableExists($pdo,'european_holiday_ai_state')){return ['total'=>$total,'verified'=>0,'open'=>$total];}
        $stmt=$pdo->prepare("SELECT COUNT(*) FROM european_holiday_ai_state WHERE holiday_year BETWEEN ? AND ? AND status='ok' AND next_attempt_at>UTC_TIMESTAMP()");
        $stmt->execute([$years[0],$years[3]]);$verified=(int)$stmt->fetchColumn();
        return ['total'=>$total,'verified'=>$verified,'open'=>max(0,$total-$verified)];
    }

    public function run(?DateTimeImmutable $now = null, ?array $configuration = null): array
    {
        if ($this->pdo->inTransaction()) { throw new RuntimeException('Feiertagslauf benötigt eine eigene Transaktion.'); }
        foreach (['european_holidays','european_holiday_ai_state','european_holiday_ai_sources','european_holiday_ai_runs'] as $table) {
            if (!DatabaseSchema::tableExists($this->pdo,$table)) { return ['ok'=>false,'status'=>'migration_required']; }
        }
        $settings=$configuration ?? (new AiSettingsService($this->pdo))->runtime('european_holidays');
        if (empty($settings['enabled']) || empty($settings['api_key'])) { return ['ok'=>false,'status'=>'disabled']; }
        $lock='european_holiday_ai_'.substr(hash('sha256',(string)$this->pdo->query('SELECT DATABASE()')->fetchColumn()),0,32);
        $get=$this->pdo->prepare('SELECT GET_LOCK(?,0)');$get->execute([$lock]);
        if ((int)$get->fetchColumn()!==1) { return ['ok'=>true,'status'=>'busy']; }
        try {
            $now=($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('UTC'));
            $years=self::years($now);
            $read=$this->pdo->prepare('SELECT * FROM european_holiday_ai_state WHERE holiday_year BETWEEN ? AND ?');
            $read->execute([$years[0],$years[3]]);$states=[];
            foreach($read->fetchAll(PDO::FETCH_ASSOC) as $row){$states[$row['country_code'].'|'.$row['holiday_year']]=$row;}
            $due=[];
            foreach($years as $year) foreach(EuropeanHolidayService::countryNames() as $country=>$name){
                $state=$states[$country.'|'.$year] ?? null;
                if(!$state || $state['next_attempt_at']<=$now->format('Y-m-d H:i:s')) {$due[]=['country'=>$country,'year'=>$year,'last'=>$state['checked_at'] ?? '','next'=>$state['next_attempt_at'] ?? ''];}
            }
            usort($due,static fn(array $a,array $b):int=>[$a['last'],$a['next'],$a['year'],$a['country']]<=>[$b['last'],$b['next'],$b['year'],$b['country']]);
            if(!$due){return ['ok'=>true,'status'=>'current','years'=>$years];}
            ['country'=>$country,'year'=>$year]=$due[0];
            // Durable retry reservation also survives process termination. No long DB transaction across HTTP.
            $state=$this->pdo->prepare('INSERT INTO european_holiday_ai_state (country_code,holiday_year,next_attempt_at,status) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE next_attempt_at=VALUES(next_attempt_at),status=VALUES(status)');
            $state->execute([$country,$year,$now->modify('+1 day')->format('Y-m-d H:i:s'),'running']);
            try {
                $read=$this->pdo->prepare('SELECT id,holiday_date,holiday_name,is_active FROM european_holidays WHERE country_code=? AND holiday_year=? ORDER BY holiday_date,id');
                $read->execute([$country,$year]);$existing=$read->fetchAll(PDO::FETCH_ASSOC);
                $verification=$this->verification ?? new EuropeanHolidayVerificationService(null,$settings['official_sources']??EuropeanHolidaySourceSettings::defaults());
                $calendar=$verification->calendar($country,$year);
                $proposed=($this->ai ?? new EuropeanHolidayAiService())->research($country,$year,$existing,$settings,$calendar);
                $verified=$verification->verify($country,$proposed,$calendar);
                $rows=$verified['rows'];
                $coverage=[]; foreach ($rows as $row) { $coverage[$row['date'].'|'.$row['provider_name']]=true; }
                $missing=0; foreach ($calendar['rows'] as $entry) { if (!isset($coverage[$entry['date'].'|'.$entry['provider_name']])) { $missing++; } }
                $status=($missing>0 || $verified['rejected']>0) ? 'unverified' : 'ok';
                $this->pdo->beginTransaction();
                $read=$this->pdo->prepare('SELECT id,holiday_date,holiday_name,is_active FROM european_holidays WHERE country_code=? AND holiday_year=? ORDER BY holiday_date,id FOR UPDATE');
                $read->execute([$country,$year]);
                if($read->fetchAll(PDO::FETCH_ASSOC)!==$existing){throw new RuntimeException('Feiertagsbestand wurde während der Recherche geändert.');}
                $insert=$this->pdo->prepare('INSERT INTO european_holidays (holiday_year,holiday_date,country_code,country_name,holiday_name,holiday_type,is_active,created_at,updated_at) VALUES (?,?,?,?,?,\'national\',1,NOW(),NOW())');
                $source=$this->pdo->prepare('INSERT INTO european_holiday_ai_sources (holiday_id,source_url,checked_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url),checked_at=VALUES(checked_at)');
                $count=0;$stamp=$now->format('Y-m-d H:i:s');
                foreach($rows as $row){
                    $id=$row['existing_id'];
                    if($id===0){$insert->execute([$year,$row['date'],$country,EuropeanHolidayService::countryNames()[$country],$row['name']]);$id=(int)($this->pdo instanceof AuditedPDO && $this->pdo->auditEnabled() ? $this->pdo->lastInsertIdForTable('european_holidays') : $this->pdo->lastInsertId());
                        if($id<1){throw new RuntimeException('Feiertags-ID fehlt; Import wird zurückgerollt.');}
                        $count++;}
                    $source->execute([$id,$row['source_url'],$stamp]);
                }
                // Evidence and imports commit together; a logging failure rolls back all calendar changes.
                $this->pdo->prepare('INSERT INTO european_holiday_ai_runs (country_code,holiday_year,checked_at,inserted_count,evidence_json) VALUES (?,?,?,?,?)')->execute([$country,$year,$stamp,$count,json_encode(['verified'=>$rows,'missing'=>$missing,'rejected'=>$verified['rejected'],'provider'=>$calendar],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
                $this->pdo->prepare('UPDATE european_holiday_ai_state SET checked_at=?,next_attempt_at=?,status=? WHERE country_code=? AND holiday_year=?')->execute([$stamp,$now->modify($status==='ok'?'+30 days':'+7 days')->format('Y-m-d H:i:s'),$status,$country,$year]);
                $this->pdo->commit();
                return ['ok'=>$status==='ok','status'=>$status,'unverified'=>$missing,'rejected'=>$verified['rejected'],'country'=>$country,'year'=>$year,'inserted'=>$count,'remaining'=>count($due)-1,'years'=>$years];
            } catch(Throwable $e) {
                if($this->pdo->inTransaction()){$this->pdo->rollBack();}
                $this->pdo->prepare('UPDATE european_holiday_ai_state SET status=\'error\' WHERE country_code=? AND holiday_year=?')->execute([$country,$year]);
                // No provider body, credential, database error text or public source content in cron output.
                return ['ok'=>false,'status'=>'error','country'=>$country,'year'=>$year,'message'=>'Recherche oder Speicherung fehlgeschlagen. Bestand erhalten; nächster Versuch nach 24 Stunden.'];
            }
        } finally {$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
}
