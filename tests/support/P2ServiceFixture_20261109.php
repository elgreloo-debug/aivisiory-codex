<?php
declare(strict_types=1);
require_once __DIR__.'/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';

/** Disposable scope for saved modes including an optional real saved baseline. */
final class P2ServiceFixture {
    public ?int $baselineId=null;
    private LargeDatasetFixture $scope;
    public PDO $db;
    public int $tenant,$user,$other;
    public array $projects;
    public string $service,$parent;
    public ?int $urlId=null;

    public static function selectedModes(array $manifest,?string $filter):array {
        $known=[];
        foreach($manifest['services'] as $row){
            foreach(array_merge($row['modes'],$row['feature_modes']) as $mode){
                $known[]=($mode['service_id']??$row['service_id']).'/'.$mode['id'];
            }
        }
        if(!$known||count($known)!==count(array_unique($known)))throw new RuntimeException('INVALID_MODE_INVENTORY');
        if($filter===null)return $known;
        $selected=array_map('trim',explode(',',$filter));
        if(array_diff($selected,$known)||count($selected)!==count(array_unique($selected)))throw new RuntimeException('INVALID_MODE_SELECTION');
        return $selected;
    }

    public function __construct(array $row,array $mode,array $case){
        $this->parent=$row['service_id'];
        $this->service=$mode['service_id']??$this->parent;
        if(empty($case['expected_paths'])||(empty($case['counterexample_expected_paths'])&&empty($case['counterexample_error'])))
            throw new RuntimeException('MISSING_ORACLE');
        $this->scope=new LargeDatasetFixture();
        foreach(['db','tenant','user','other','projects'] as $key)$this->$key=$this->scope->$key;
        if(isset($case['input']['html'])||isset($case['saved_producer'])||
            in_array($this->service,['competitor_analysis','content_gaps','technical_seo','keyword_recommendations'],true)){
            try {
                $url=isset($case['input']['site_graph'])||isset($case['input']['url_inventory'])?'https://example.org/page':'https://large.example/a';
                if($url==='https://example.org/page')$this->db->prepare("UPDATE projects SET hostname='example.org' WHERE tenant_id=? AND id=?")
                    ->execute([$this->tenant,$this->projects[0]]);
                $this->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
                    ->execute([$this->tenant,$this->projects[0],$url,hash('sha256',$url,true)]);
                $this->urlId=(int)$this->db->lastInsertId();
                if(isset($case['saved_producer'])){
                    $producer=$case['saved_producer'];
                    $this->baselineId=AIVisiory\ServiceWorkbench\Store::save($this->db,$this->tenant,$this->user,$this->projects[0],
                        $producer['service'],$producer['input'],bin2hex(random_bytes(16)),'en',$this->urlId)['report_id'];
                }
            }catch(Throwable $e){
                $this->cleanup();
                throw $e;
            }
        }
    }
    public function input(array $input):array{
        if($this->baselineId!==null&&in_array($this->service,['reports','fix_verification','seo_copilot'],true)
            &&($input['report_id']??1)===1)$input['report_id']=$this->baselineId;
        return $input;
    }
    public function resetReports():void {
        foreach(['service_alerts','service_monitor_rules'] as $table)
            $this->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$this->tenant]);
        $this->db->prepare('DELETE FROM service_runs WHERE tenant_id=? AND id<>?')->execute([$this->tenant,$this->baselineId??0]);
    }
    public function cleanup():void {
        $this->baselineId=null;
        $this->resetReports();
        $this->db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$this->tenant]);
        $this->scope->cleanup();
    }
}
