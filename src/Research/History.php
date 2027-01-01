<?php
declare(strict_types=1);
namespace AIVisiory\Research;
use AIVisiory\Security\Security;
use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/GoogleSerp.php';
require_once __DIR__.'/ResearchImport.php';

require_once __DIR__.'/Study.php';
require_once __DIR__.'/DecisionLab.php';
require_once __DIR__.'/HistoryGrids.php';
require_once __DIR__.'/ScheduledResults.php';
final class History {
    use HistoryGrids,ScheduledResults;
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
    public function saveSignals(int $kind,string $label,string $body):int {
        require_once __DIR__.'/ProjectSignals.php';
        $label=ResearchImport::text($label,100);
        $rows=ProjectSignals::validate($kind,$this->host,ResearchImport::decode($body));
        $payload=compact('label','rows');
        return $this->transaction(fn()=>$this->write($kind,$payload,hash('sha256',serialize($payload))));
    }

    /** Compare only scoped observations. An appended version already contains the earlier rows. */
    public function observations(int $kind):array {
        require_once __DIR__.'/ProjectSignals.php';
        if(!isset(Study::TYPES[$kind])&&!isset(ProjectSignals::FIELDS[$kind]))throw new \InvalidArgumentException();
        // Keep the membership lock only while taking the scoped snapshot.
        $records=$this->transaction(function()use($kind){
            $limit=$kind===109?7:2;
            return $this->query('SELECT id,payload FROM research_history WHERE '.self::SCOPE.
                " AND kind=? ORDER BY id DESC LIMIT $limit",[$kind])->fetchAll(\PDO::FETCH_ASSOC);
        });
        $versions=[];
        $study=new Study($this->host);
        foreach($records as $record){
            $data=json_decode($record['payload'],true,16,JSON_THROW_ON_ERROR);
            if(str_starts_with($data['label'],'DEMO · '))break;
            if(isset(Study::TYPES[$kind])){
                $parsed=$study->run($kind,$data['rows']);
                if($parsed['rows']==$study->run($kind,$study->examples($kind))['rows'])break;
                $rows=$parsed['result'];
            }else $rows=ProjectSignals::validate($kind,$this->host,$data['rows']);
            $versions[]=['id'=>(int)$record['id'],'label'=>$data['label'],'rows'=>$rows];
            if(!empty($data['base']))break;
        }
        return $versions;
    }

    public function saveDecision(int $type,array $rows):int {
        if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')throw new \RuntimeException('FORBIDDEN');
        $analysis=DecisionLab::run($type,$this->host,$rows,'en');
        // MySQL JSON may reorder keys. Replaying the same input must reuse its saved version.
        foreach($rows as &$row)ksort($row,SORT_STRING);
        unset($row);
        $payload=['label'=>$analysis['date'],'rows'=>$rows,'algorithm'=>1];
        return $this->transaction(fn()=>$this->write($type,$payload,hash('sha256',serialize($payload))));
    }
    public function decisions(int $type,int $version,int $before,bool $listVersions=true):array {
        if(!isset(DecisionLab::NAMES[$type]))throw new \InvalidArgumentException();
        return $this->transaction(function()use($type,$version,$before,$listVersions){
            $versions=$listVersions?$this->query("SELECT id,created_at,JSON_UNQUOTE(payload->'$.label') label,JSON_LENGTH(payload,'$.rows') size
                FROM research_history WHERE ".self::SCOPE.' AND kind=? AND (?=0 OR id<?) ORDER BY id DESC LIMIT 11',[$type,$before,$before])->fetchAll(\PDO::FETCH_ASSOC):[];
            return [$versions,$version?$this->read($version,$type):null];
        });
    }
    public function saveStudy(int $type,string $label,array $rows,int $append=0):int {
        $study=new Study($this->host);
        $label=ResearchImport::text($label,100);
        return $this->transaction(function()use($type,$label,$rows,$append,$study){
            if($append){
                $old=$this->read($append,$type);
                $rows=array_merge($old['rows'],$rows);
            }
            $data=$study->run($type,$rows);
            $payload=['label'=>$label,'rows'=>$data['rows'],'duplicates'=>$data['duplicates'],'base'=>$append];
            return $this->write($type,$payload,hash('sha256',serialize($payload)));
        });
    }
    public function studyPage(int $type,int $version,int $before,int $planId=0,bool $listVersions=true,bool $listAlerts=true):array {
        if(!isset(Study::TYPES[$type]))throw new \InvalidArgumentException();
        if($planId && ($type!==16 || $planId<1 || $planId>=$version))throw new \InvalidArgumentException();
        return $this->transaction(function()use($type,$version,$before,$planId,$listVersions,$listAlerts){
            $versions=$listVersions?$this->query("SELECT id,created_at,JSON_UNQUOTE(payload->'$.label') label,JSON_LENGTH(payload,'$.rows') size
                FROM research_history WHERE ".self::SCOPE.' AND kind=? AND (?=0 OR id<?) ORDER BY id DESC LIMIT 21',[$type,$before,$before])->fetchAll(\PDO::FETCH_ASSOC):[];
            $selected=$version?$this->read($version,$type):null;
            $due=$this->query('SELECT due_at FROM research_history WHERE '.self::SCOPE.' AND kind=? AND due_at IS NOT NULL',[$type+20])->fetchColumn();
            $alerts=$listAlerts?$this->query('SELECT created_at,payload FROM research_history WHERE '.self::SCOPE.' AND kind=? ORDER BY id DESC LIMIT 10',[$type+40])->fetchAll(\PDO::FETCH_ASSOC):[];
            $page=compact('versions','selected','due','alerts');
            if($planId)$page['plan']=$this->read($planId,16);
            return $page;
        });
    }
    public function subscribe(int $type,int $days):void {
        if(!in_array($type,[11,13,14],true)||!in_array($days,[0,1,7],true))throw new \InvalidArgumentException();
        $this->transaction(function()use($type,$days){
            $this->query('UPDATE research_history SET due_at=NULL WHERE '.self::SCOPE.' AND kind=? AND due_at IS NOT NULL',[$type+20]);
            if($days)$this->write($type+20,compact('days','type'),bin2hex(random_bytes(16)),gmdate('Y-m-d H:i:s'));
        });
    }
    private function digest(int $type,int $last):array {
        $ids=$this->query('SELECT id FROM research_history WHERE '.self::SCOPE.' AND kind=? AND id>? ORDER BY id LIMIT 5',[$type,$last])->fetchAll(\PDO::FETCH_COLUMN);
        $metrics=[];
        foreach($ids as $id){
            try{
                $rows=$this->read((int)$id,$type)['rows'];
                $items=(new Study($this->host))->run($type,$rows)['result'];
            }catch(\InvalidArgumentException|\JsonException|\TypeError){
                // A legacy snapshot must not block every other user's scheduled checks.
                $metrics[]=['version'=>$id,'count'=>0,'retry'=>0,'failed'=>true];
                $last=(int)$id;
                continue;
            }
            $count=0;$retry=0;
            foreach($items as $r){
                if($type===13&&$r['action']==='retry'){$retry++;continue;}
                if(($r['alert']??$r['conflict']??$r['changed']??false)||($r['anomaly']??false))$count++;
                elseif($type===13&&$r['action']!=='monitor')$count++;
            }
            $metrics[]=['version'=>$id,'count'=>$count,'retry'=>$retry];
            $last=(int)$id;
        }
        return ['metrics'=>$metrics,'overviews'=>[],'last'=>$last,'more'=>count($ids)===5];
    }
    public static function tick(\PDO $db):string {
        $job=$db->query('SELECT * FROM research_history WHERE kind IN (3,31,33,34) AND due_at<=UTC_TIMESTAMP() ORDER BY due_at,id LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        if(!$job)return 'IDLE';
        $store=new self($db,(int)$job['tenant_id'],(int)$job['user_id'],(int)$job['project_id'],$job['hostname']);
        try{
            return $store->transaction(function()use($store,$job){
                $rule=$store->query('SELECT payload FROM research_history WHERE '.self::SCOPE.' AND kind IN (3,31,33,34) AND id=? AND due_at=? AND due_at<=UTC_TIMESTAMP() FOR UPDATE',[$job['id'],$job['due_at']])->fetchColumn();
                if(!$rule)return 'STALE';
                $rule=json_decode($rule,true,8,JSON_THROW_ON_ERROR);
                $check=isset($rule['type'])?$store->digest($rule['type'],$rule['last']??0):$store->measure($rule['last']??0);
                $rule['last']=$check['last'];
                unset($rule['retry']);
                $minutes=$check['more']?1:1440*$rule['days'];
                if(isset($rule['type'])){
                    // A temporary HTTP failure triggers one earlier inspection for fresh uploads.
                    if(!$check['more']&&array_sum(array_column($check['metrics'],'retry'))>0)$minutes=15;
                    foreach($check['metrics'] as $metric){
                        $store->write($rule['type']+40,['metrics'=>[$metric]],'digest/'.$metric['version']);
                    }
                }else $store->write(4,$check,$job['id'].'/'.$job['due_at']);
                $store->db->prepare("UPDATE research_history SET payload=?,due_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? MINUTE) WHERE id=? AND kind IN (3,31,33,34)")->execute([json_encode($rule,JSON_THROW_ON_ERROR),$minutes,$job["id"]]);
                return $check['metrics']||$check['overviews']?'CHECKED':'NO_DATA';
            });
        }catch(\RuntimeException $e){
            if($e->getMessage()!=='FORBIDDEN'){
                // Back off once, then defer a full interval. Never retry a provider call.
                $rule=json_decode($job['payload'],true,8,JSON_THROW_ON_ERROR);
                $minutes=empty($rule['retry'])?15:1440*$rule['days'];
                $rule['retry']=empty($rule['retry']);
                $db->prepare('UPDATE research_history SET payload=?,due_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? MINUTE) WHERE id=? AND kind IN (3,31,33,34) AND due_at=?')
                    ->execute([json_encode($rule,JSON_THROW_ON_ERROR),$minutes,$job['id'],$job['due_at']]);
                throw $e;
            }
            $db->prepare('UPDATE research_history SET due_at=NULL WHERE id=? AND kind IN (3,31,33,34) AND due_at=?')->execute([$job['id'],$job['due_at']]);
            return 'REVOKED';
        }
    }
}
