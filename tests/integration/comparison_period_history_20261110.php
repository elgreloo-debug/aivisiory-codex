<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';require_once __DIR__.'/../../src/ServiceWorkbench/ReportComparison.php';
use AIVisiory\ServiceWorkbench\{Store,ReportComparison as C};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];$n=0;
function ph(bool $v,string $why):void{global $n;$n++;if(!$v)throw new RuntimeException($why);}
try{
 $case=json_decode(file_get_contents(__DIR__.'/../fixtures/series_acceptance_20261104/cases.json'),true,64,JSON_THROW_ON_ERROR)['cases']['postfix_fractional'];$data=$case['input'];$next=$data;$next['baseline_period']=['start'=>'2026-11-01','end'=>'2026-11-30'];$next['current_period']=['start'=>'2026-12-01','end'=>'2026-12-30'];
 foreach(['en','ru','uk'] as $lang){$first=Store::save($db,$t,$u,$p,'post_fix_impact',$data,bin2hex(random_bytes(16)),$lang);$second=Store::save($db,$t,$u,$p,'post_fix_impact',$next,bin2hex(random_bytes(16)),$lang);$a=Store::get($db,$t,$u,$p,$first['report_id']);$b=Store::get($db,$t,$u,$p,$second['report_id']);$r=C::compare($a['result'],$b['result']);ph($r['status']==='COMPARABLE','saved producer periods comparable '.$lang);$keys=[];foreach($a['result']['metric_provenance'] as $key=>$prov)if($prov['period']['kind']==='COMPARISON_RANGE')$keys[]=$key;ph(count($keys)===8,'expected eight compound metric periods');
  $bad=$b['result'];foreach($keys as $key)$bad['metric_provenance'][$key]['period']['start']='2026-10-31';$r=C::compare($a['result'],$bad);$reasons=array_column($r['not_measured'],'reason','metric');foreach($keys as $key)ph(($reasons[$key]??null)==='PERIOD_SCOPE_MISMATCH','invalid persisted shape never compared '.$key);ph(count(array_intersect($keys,array_column($r['changes'],'metric')))===0,'no compound changes invented');ph(Store::get($db,$t,$u,$p,$second['report_id'])===$b&&Store::get($db,$t,$u,$p,$first['report_id'])===$a,'stored history immutable after corrupt-copy check');
  foreach([[$f->other,$p],[$u,$f->projects[1]]] as [$actor,$project])try{Store::get($db,$t,$actor,$project,$first['report_id']);throw new LogicException('foreign history read');}catch(RuntimeException $e){ph($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','owner/project isolation');}
 }
 echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Actual stored post_fix_impact producers,valid andcorrupted-copy period comparisons,immutable history andACL inthree locales'])."\n";
}finally{$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$f->cleanup();}
