<?php
declare(strict_types=1);
require_once __DIR__.'/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;

/** Own disposable scope; independent P1 fixtures are reused without deriving numerical oracles from execution. */
final class P2ServiceFixture {
 private LargeDatasetFixture $scope;
 public PDO $db;public int $tenant,$user,$other;public array $projects;
 public static function selectedModes(array $manifest,?string $raw=null):array {
  $selected=$raw===null||$raw===''?['metadata/html','content/html','geo_readiness/html']:array_map('trim',explode(',',$raw));
  if(count($selected)>5)throw new InvalidArgumentException('P2_STAGE_TOO_LARGE');
  if(in_array('',$selected,true)||count(array_unique($selected))!==count($selected))throw new InvalidArgumentException('INVALID_P2_SELECTION');
  $known=[];foreach($manifest['services'] as $row)foreach(array_merge($row['modes'],$row['feature_modes']) as $mode){$key=($mode['service_id']??$row['service_id']).'/'.$mode['id'];if(isset($known[$key]))throw new InvalidArgumentException('DUPLICATE_P2_MODE');$known[$key]=true;}
  foreach($selected as $key)if(!isset($known[$key]))throw new InvalidArgumentException('UNKNOWN_P2_MODE');
  return $selected;
 }
 public int $urlId,$baselineId;public string $service,$parent,$modeKey;public array $case;
 public function __construct(array $row,array $mode,array $case,array $base){
  $copilot=($mode['service_id']??$row['service_id'])==='seo_copilot';if($copilot&&(($case['saved_producer']['service']??null)!=='action_plan'||!is_array($case['saved_producer']['input']??null)||!is_array($case['saved_producer']['expected_paths']??null)))throw new LogicException('P2_COPILOT_REAL_BASELINE_REQUIRED');
  $this->scope=new LargeDatasetFixture();foreach(['db','tenant','user','other','projects'] as $property)$this->$property=$this->scope->$property;$this->parent=$row['service_id'];$this->service=$mode['service_id']??$this->parent;$this->modeKey=$this->service.'/'.$mode['id'];$this->case=$case;
  try{$p=$this->projects[0];$this->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$this->tenant,$p,$base['url'],hash('sha256',$base['url'],true)]);$this->urlId=(int)$this->db->lastInsertId();$producer=$copilot?$case['saved_producer']:['service'=>'page_seo','input'=>['html'=>$base['html_baseline']]];$this->baselineId=Store::save($this->db,$this->tenant,$this->user,$p,$producer['service'],$producer['input'],bin2hex(random_bytes(16)),'en',$this->urlId)['report_id'];

  }catch(Throwable $e){$this->cleanup();throw $e;}
 }
 public function input(array $data):array {
  if(in_array($this->service,['reports','seo_copilot','fix_verification'],true)&&$data!==[]){if($this->service==='fix_verification'&&!array_key_exists('report_id',$data)||isset($data['report_id'])&&is_int($data['report_id'])&&$data['report_id']>0)$data['report_id']=$this->baselineId;}
  return $data;
 }
 public function resetReports():void {
  foreach($this->projects as $p){foreach(['service_alerts','service_monitor_rules'] as $table)$this->db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$this->db->prepare('DELETE FROM service_runs WHERE project_id=? AND id<>?')->execute([$p,$this->baselineId]);}
 }
 public function cleanup():void {
  foreach($this->projects as $p)foreach(['service_alerts','service_monitor_rules','service_runs','project_urls'] as $table)$this->db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$this->scope->cleanup();
 }
}
