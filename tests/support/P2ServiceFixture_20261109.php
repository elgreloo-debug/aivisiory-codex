<?php
declare(strict_types=1);
require_once __DIR__.'/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';

/** Disposable scope for saved modes that need no persisted producer or URL. */
final class P2ServiceFixture {
    public const PILOT_MODES=[
        'decline_detection/observations','decline_detection/content_daily',
        'gsc/observations','gsc/native_envelope','gsc/csv_envelope',
        'ga4/observations','ga4/native_envelope','ga4/csv_envelope',
        'gsc_queries/observations','gsc_queries/native_envelope','gsc_queries/csv_envelope',
        'ctr_opportunities/observations',
        'ranking_opportunities/observations',
        'conversion_opportunities/observations',
        'growth_opportunities/observations',
        'pagespeed/field_samples','pagespeed/lab',
    ];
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
        if(isset($case['saved_producer'])||isset($case['input']['html'])||!in_array($this->service.'/'.$mode['id'],self::PILOT_MODES,true))
            throw new RuntimeException('SAVED_CONTEXT_FIXTURE_REQUIRED');
        if(empty($case['expected_paths'])||empty($case['counterexample_expected_paths']))throw new RuntimeException('MISSING_ORACLE');
        $this->scope=new LargeDatasetFixture();
        foreach(['db','tenant','user','other','projects'] as $key)$this->$key=$this->scope->$key;
    }
    public function input(array $input):array{return $input;}
    public function resetReports():void {
        $this->db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$this->tenant]);
    }
    public function cleanup():void {
        $this->resetReports();
        $this->scope->cleanup();
    }
}
