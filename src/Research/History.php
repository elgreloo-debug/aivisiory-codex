<?php
declare(strict_types=1);
namespace AIVisiory\Research;
use AIVisiory\Security\Security;
use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/GoogleSerp.php';
require_once __DIR__.'/ResearchImport.php';

final class History {
    private const SCOPE='tenant_id=? AND user_id=? AND project_id=? AND hostname=?';
    public function __construct(private \PDO $db,private int $tenant,private int $user,private int $project,private string $host){}
    private function scope():array {return [$this->tenant,$this->user,$this->project,$this->host];}
    private function transaction(callable $op):mixed {
        $this->db->beginTransaction();
        try{
            Security::lockProjectAccess($this->db,$this->tenant,$this->user,$this->project,true);
            if((ProjectRepository::activeProject($this->db,$this->tenant,$this->user,$this->project)['hostname']??null)!==$this->host)
                throw new \RuntimeException('FORBIDDEN');
            $result=$op();
            $this->db->commit();
            return $result;
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    private function query(string $sql,array $args=[]):\PDOStatement {
        $q=$this->db->prepare($sql);
        $q->execute([...$this->scope(),...$args]);
        return $q;
    }
    private function write(int $kind,array $payload,string $key,?string $due=null):int {
        $json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(strlen($json)>1200000)throw new \InvalidArgumentException('LIMIT');
        $hash=hash('sha256',json_encode([$this->scope(),$kind,$key],JSON_THROW_ON_ERROR),true);
        $this->query('INSERT INTO research_history(tenant_id,user_id,project_id,hostname,kind,payload,request_hash,due_at)
            VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',[$kind,$json,$hash,$due]);
        return (int)$this->db->lastInsertId();
    }
    public function save(int $kind,string $label,string $body,string $nonce):int {
        if(!in_array($kind,[1,2],true)||!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new \InvalidArgumentException();
        $label=ResearchImport::text($label,100);
        $raw=ResearchImport::decode($body);
        $rows=$kind===1?ResearchImport::keywords($raw,$this->host):ResearchImport::geo($raw,$this->host);
        $payload=compact('label','rows');
        return $this->transaction(fn()=>$this->write($kind,$payload,$nonce.hash('sha256',$label."\0".$body)));
    }
    private function read(int $id,int $kind):array {
        $data=$this->query('SELECT payload FROM research_history WHERE '.self::SCOPE.' AND id=? AND kind=?',[$id,$kind])->fetchColumn();
        if(!$data)throw new \RuntimeException('FORBIDDEN');
        return json_decode($data,true,16,JSON_THROW_ON_ERROR);
    }
    public function page(int $kind,int $id=0,int $before=0):array {
        if(!in_array($kind,[1,2],true))throw new \InvalidArgumentException();
        return $this->transaction(function()use($kind,$id,$before){
            $items=$this->query("SELECT id,created_at,JSON_UNQUOTE(payload->'$.label') label,JSON_LENGTH(payload,'$.rows') size
                FROM research_history WHERE ".self::SCOPE.' AND kind=? AND (?=0 OR id<?) ORDER BY id DESC LIMIT 21',[$kind,$before,$before])->fetchAll(\PDO::FETCH_ASSOC);
            $result=['items'=>$items,'selected'=>$id?$this->read($id,$kind):null];
            if($kind===2){
                $result['next']=$this->query('SELECT due_at FROM research_history WHERE '.self::SCOPE.' AND kind=3 AND due_at IS NOT NULL')->fetchColumn();
                $result['checks']=$this->query('SELECT created_at,payload FROM research_history WHERE '.self::SCOPE.' AND kind=4 ORDER BY id DESC LIMIT 20')->fetchAll(\PDO::FETCH_ASSOC);
            }
            return $result;
        });
    }
    public function schedule(int $days):void {
        if(!in_array($days,[0,7,14,28],true))throw new \InvalidArgumentException();
        $this->transaction(function()use($days){
            $this->query('UPDATE research_history SET due_at=NULL WHERE '.self::SCOPE.' AND kind=3 AND due_at IS NOT NULL');
            if($days)$this->write(3,['days'=>$days],bin2hex(random_bytes(16)),gmdate('Y-m-d H:i:s'));
        });
    }
    private function measure(int $last):array {
        $ids=$this->query('SELECT id FROM research_history WHERE '.self::SCOPE.' AND kind=2 AND id>? ORDER BY id LIMIT 10',[$last])->fetchAll(\PDO::FETCH_COLUMN);
        $metrics=[];
        foreach($ids as $id){
            $rows=$this->read((int)$id,2)['rows'];
            $sites=[$this->host];
            foreach($rows as $r)foreach($r['entities'] as $domain)$sites[]=$domain;
            $radar=Discovery::radar($rows,array_values(array_unique($sites)));
            unset($radar['keys'],$radar['gaps']);
            $metrics[]=['version'=>$id]+$radar;
            $last=(int)$id;
        }
        $sources=[];
        foreach(GoogleSerp::history($this->db,...$this->scope()) as $snap){
            if(!in_array('ai_overview',$snap['features'],true))continue;
            $sources[]=['at'=>$snap['at'],'keyword'=>$snap['keyword'],'sources'=>$snap['sources']];
        }
        return ['last'=>$last,'metrics'=>$metrics,'overviews'=>$sources,'more'=>count($ids)===10];
    }
    public static function tick(\PDO $db):string {
        $job=$db->query('SELECT * FROM research_history WHERE kind=3 AND due_at<=UTC_TIMESTAMP() ORDER BY due_at,id LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        if(!$job)return 'IDLE';
        $store=new self($db,(int)$job['tenant_id'],(int)$job['user_id'],(int)$job['project_id'],$job['hostname']);
        try{
            return $store->transaction(function()use($store,$job){
                $rule=$store->query('SELECT payload FROM research_history WHERE '.self::SCOPE.' AND kind=3 AND id=? AND due_at=? AND due_at<=UTC_TIMESTAMP() FOR UPDATE',[$job['id'],$job['due_at']])->fetchColumn();
                if(!$rule)return 'STALE';
                $rule=json_decode($rule,true,8,JSON_THROW_ON_ERROR);
                $check=$store->measure($rule['last']??0);
                $rule['last']=$check['last'];
                unset($rule['retry']);
                $minutes=$check['more']?1:1440*$rule['days'];
                $store->write(4,$check,$job['id'].'/'.$job['due_at']);
                $store->db->prepare("UPDATE research_history SET payload=?,due_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? MINUTE) WHERE id=? AND kind=3")->execute([json_encode($rule,JSON_THROW_ON_ERROR),$minutes,$job["id"]]);
                return $check['metrics']||$check['overviews']?'CHECKED':'NO_DATA';
            });
        }catch(\RuntimeException $e){
            if($e->getMessage()!=='FORBIDDEN'){
                // Back off once, then defer a full interval. Never retry a provider call.
                $rule=json_decode($job['payload'],true,8,JSON_THROW_ON_ERROR);
                $minutes=empty($rule['retry'])?15:1440*$rule['days'];
                $rule['retry']=empty($rule['retry']);
                $db->prepare('UPDATE research_history SET payload=?,due_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? MINUTE) WHERE id=? AND kind=3 AND due_at=?')
                    ->execute([json_encode($rule,JSON_THROW_ON_ERROR),$minutes,$job['id'],$job['due_at']]);
                throw $e;
            }
            $db->prepare('UPDATE research_history SET due_at=NULL WHERE id=? AND kind=3 AND due_at=?')->execute([$job['id'],$job['due_at']]);
            return 'REVOKED';
        }
    }
}
