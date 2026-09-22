<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Stores references only. Labels and access are resolved afresh for every response. */
final class WorkspacePinService
{
    public function __construct(private PDO $pdo,private int $user,private int $tenant) {}
    private function key(): string { return 'workspace.pins.'.$this->tenant; }
    public function read(): array
    {
        $s=$this->pdo->prepare('SELECT preference_value FROM user_preferences WHERE user_id=? AND preference_key=?');
        $s->execute([$this->user,$this->key()]);
        $raw=$s->fetchColumn();return is_string($raw)?self::validate(json_decode($raw,true,512,JSON_THROW_ON_ERROR)):[];
    }
    public static function validate(mixed $items): array
    {
        if(!is_array($items)||!array_is_list($items)||count($items)>50)throw new \InvalidArgumentException('Maximal 50 angeheftete Einträge sind möglich.');
        $result=[];$seen=[];
        foreach($items as $item){
            if(!is_array($item)||!is_string($item['type']??null)||!isset(WorkspaceEntityService::TYPES[$item['type']])||!is_int($item['id']??null)||$item['id']<1)throw new \InvalidArgumentException('Ungültiger angehefteter Eintrag.');
            $key=$item['type'].':'.$item['id'];if(isset($seen[$key]))continue;$seen[$key]=true;
            $result[]=['type'=>$item['type'],'id'=>$item['id']];
        }return $result;
    }
    public static function revision(array $items): string { return hash('sha256',json_encode($items,JSON_THROW_ON_ERROR)); }
    public function save(array $items,string $revision): void
    {
        $items=self::validate($items);$this->pdo->beginTransaction();
        try {
            $s=$this->pdo->prepare("INSERT IGNORE INTO user_preferences(user_id,preference_key,preference_value,created_at,updated_at) VALUES (?,?,'[]',NOW(),NOW())");$s->execute([$this->user,$this->key()]);
            $s=$this->pdo->prepare('SELECT preference_value FROM user_preferences WHERE user_id=? AND preference_key=? FOR UPDATE');$s->execute([$this->user,$this->key()]);
            $existing=self::validate(json_decode((string)$s->fetchColumn(),true,512,JSON_THROW_ON_ERROR));
            if(!hash_equals(self::revision($existing),$revision))throw new \RuntimeException('Die Seitenleiste wurde in einem anderen Fenster geändert. Bitte erneut versuchen.',409);
            $s=$this->pdo->prepare('UPDATE user_preferences SET preference_value=?,updated_at=NOW() WHERE user_id=? AND preference_key=?');$s->execute([json_encode($items,JSON_THROW_ON_ERROR),$this->user,$this->key()]);
            $this->pdo->commit();
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
