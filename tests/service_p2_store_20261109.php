<?php
declare(strict_types=1);
require_once __DIR__.'/support/P2ServiceFixture_20261109.php';
use AIVisiory\ServiceWorkbench\{Store,Executor};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$root=dirname(__DIR__);$manifest=json_decode(file_get_contents($root.'/config/service_input_modes_20261106.json'),true,64,JSON_THROW_ON_ERROR);$selected=P2ServiceFixture::selectedModes($manifest,getenv('AIVISIORY_P2_MODES')?:null);
$local=in_array('--local', $argv,true)||!getenv('AIVISIORY_P2_OUT');
if($local){
    $out=sys_get_temp_dir().'/p2-'.bin2hex(random_bytes(10));
    if(!mkdir($out,0700))throw new RuntimeException('P2_TEMP_DIR');
}else{
$relative=getenv('AIVISIORY_P2_OUT')?:'verification/service-p2-html-2026-11-09';if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$relative)||str_contains($relative,'..'))throw new RuntimeException('INVALID_OUTPUT');$out=$root.'/'.$relative;
for($dir=$out;$dir!==$root;$dir=dirname($dir))if(is_link($dir)||is_file($dir.'/receipt.json')||is_file($dir.'/ledger.json'))throw new RuntimeException('REFUSE_SEALED_OR_SYMLINK_OUTPUT');
if(file_exists($out.'/store.json'))throw new RuntimeException('NEW_PROOF_REQUIRED');if(!is_dir($out))mkdir($out,0775,true);
}
$cache=[];$n=0;$results=[];$failures=[];$foreign=new LargeDatasetFixture();
function p2check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function p2value(array $r,string $path):mixed{foreach(explode('.',$path) as $key){if(str_starts_with($key,'@')){$a=array_values(array_filter($r,static fn($v)=>is_array($v)&&($v['code']??null)===substr($key,1)));if(count($a)!==1)throw new RuntimeException('ambiguous oracle '.$path);$r=$a[0];}else{if(!is_array($r)||!array_key_exists($key,$r))throw new RuntimeException('missing oracle '.$path);$r=$r[$key];}}return $r;}
function p2oracle(array $r,array $expected,string $name):void{foreach($expected as $path=>$value){$actual=p2value($r,$path);p2check(is_int($value)||is_float($value)?(is_int($actual)||is_float($actual))&&abs($actual-$value)<1e-10:$actual===$value,$name.' oracle '.$path);}}
function p2denied(callable $fn,string $expected):void{try{$fn();throw new LogicException('unexpected success '.$expected);}catch(Throwable $e){p2check($e->getMessage()===$expected,'expected '.$expected.' got '.$e->getMessage());}}
try{
 foreach($manifest['services'] as $row)foreach(array_merge($row['modes'],$row['feature_modes']) as $mode){$id=($mode['service_id']??$row['service_id']).'/'.$mode['id'];if(!in_array($id,$selected,true))continue;$f=null;$startN=$n;
  try{
   // The older input-only file is shared with other suites. Keep its contents intact.
   if($mode['fixture']==='tests/fixtures/p1_input_modes_20261106/extra.json')$mode['fixture']='tests/fixtures/p2_saved_modes.json';
   if(!is_file($root.'/'.$mode['fixture']))throw new RuntimeException('MISSING_FIXTURE '.$mode['fixture']);
   $cache[$mode['fixture']]??=json_decode(file_get_contents($root.'/'.$mode['fixture']),true,64,JSON_THROW_ON_ERROR);if(!isset($cache[$mode['fixture']]['cases'][$mode['case']]))throw new RuntimeException('MISSING_CASE '.$mode['case']);
   $case=$cache[$mode['fixture']]['cases'][$mode['case']];$f=new P2ServiceFixture($row,$mode,$case);$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];$data=$f->input($case['input']);if(isset($case['saved_producer']))p2oracle(Store::get($db,$t,$u,$p,$f->baselineId)['result'],$case['saved_producer']['expected_paths'],$id.' saved producer');
   // The saved GSC sample is a domain property with two example.org URLs.
   // Bind only its disposable project, keeping the second host as a denial control.
   if($id==='cannibalization/native_envelope'){
      $db->prepare("UPDATE projects SET hostname='example.org' WHERE tenant_id=? AND id=?")
         ->execute([$t,$p]);
   }
   foreach(['en','ru','uk'] as $lang){
    if($id==='cannibalization/native_envelope'){
        p2denied(fn()=>Store::save($db,$t,$u,$f->projects[1],$f->service,$data,bin2hex(random_bytes(16)),$lang,null),'INVALID_SOURCE_CONTEXT');
        $mixed=$data;
        $mixed['response']['rows'][1]['keys'][1]='https://shop.example.org/b';
        p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$mixed,bin2hex(random_bytes(16)),$lang,null),'INVALID_SOURCE_CONTEXT');
    }
    $f->resetReports();
    if(isset($data['html'])){
        $wrong=$data;
        $wrong['url']='https://large.example/another-page';
        p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$wrong,bin2hex(random_bytes(16)),$lang,$f->urlId),'INVALID_HTML_INPUT');
        p2denied(fn()=>Store::save($db,$t,$u,$f->projects[1],$f->service,$data,bin2hex(random_bytes(16)),$lang,$f->urlId),'FORBIDDEN');
        p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$data,bin2hex(random_bytes(16)),$lang,null),'SAVED_URL_REQUIRED');
    }
    $key=bin2hex(random_bytes(16));$saved=Store::save($db,$t,$u,$p,$f->service,$data,$key,$lang,$f->urlId);$rid=$saved['report_id'];$r=Store::get($db,$t,$u,$p,$rid)['result'];p2oracle($r,$case['expected_paths'],$id.' '.$lang);if($f->service==='seo_copilot'){ $producer=Store::get($db,$t,$u,$p,$f->baselineId)['result'];foreach($r['detail']['answers']??[] as $answer){$matches=array_values(array_filter($producer['recommendations'],static fn($rec)=>$rec['recommendation_id']===$answer['recommendation_id']));p2check(count($matches)===1&&$matches[0]['priority']===$answer['priority']&&$matches[0]['problem']===$answer['problem']&&$matches[0]['recommended_fix']===$answer['recommended_fix'],'copilot copies authorized producer action');}if(isset($r['detail']['report_id']))p2check($r['detail']['report_id']===$f->baselineId,'copilot actual saved report binding');}
    p2check($r['service']===$f->service&&$r['parent_service']===$f->parent&&$r['project_id']===$p,'service/project binding');p2check($r['version']===Executor::version($f->service,$data)&&strlen($r['version'])<=40,'stored method');p2check($r['billing_status']==='NOT_BILLABLE','local save never bills');
    $replay=Store::save($db,$t,$u,$p,$f->service,$data,$key,$lang,$f->urlId);p2check($replay['report_id']===$rid&&$replay['replayed'],'same request replay');p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$data,$key,$lang==='en'?'ru':'en',$f->urlId),'IDEMPOTENCY_CONFLICT');
    p2denied(fn()=>Store::get($db,$t,$f->other,$p,$rid),'LOCAL_REPORT_NOT_FOUND');p2denied(fn()=>Store::get($db,$t,$u,$f->projects[1],$rid),'LOCAL_REPORT_NOT_FOUND');p2denied(fn()=>Store::get($db,$foreign->tenant,$foreign->user,$foreign->projects[0],$rid),'LOCAL_REPORT_NOT_FOUND');
    if(in_array($f->service,['reports','seo_copilot','fix_verification'],true))p2denied(fn()=>Store::save($db,$t,$f->other,$p,$f->service,$data,bin2hex(random_bytes(16)),$lang,$f->urlId),'LOCAL_REPORT_NOT_FOUND');
    $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$u]);p2denied(fn()=>Store::get($db,$t,$u,$p,$rid),'FORBIDDEN');p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$data,bin2hex(random_bytes(16)),$lang,$f->urlId),'FORBIDDEN');$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);
    foreach($case['negative_cases']??[] as $negative){$q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$q->execute([$p]);$before=(int)$q->fetchColumn();$bad=$f->input($negative['input']);p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$bad,bin2hex(random_bytes(16)),$lang,$f->urlId),$negative['error']);$q->execute([$p]);p2check((int)$q->fetchColumn()===$before&&!$db->inTransaction(),'negative capture atomic rejection '.$negative['name']);}
    $counter=$f->input($case['counterexample_input']);
    if(isset($case['counterexample_error'])){$q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$q->execute([$p]);$before=(int)$q->fetchColumn();p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$counter,bin2hex(random_bytes(16)),$lang,$f->urlId),$case['counterexample_error']);$q->execute([$p]);p2check((int)$q->fetchColumn()===$before&&!$db->inTransaction(),'counterexample atomic rejection');}
    else{$cp=$f->service==='history'?$f->projects[1]:$p;$cs=Store::save($db,$t,$u,$cp,$f->service,$counter,bin2hex(random_bytes(16)),$lang,$cp===$p?$f->urlId:null);p2oracle(Store::get($db,$t,$u,$cp,$cs['report_id'])['result'],$case['counterexample_expected_paths'],$id.' counterexample');}
    $again=Store::save($db,$t,$u,$p,$f->service,$data,bin2hex(random_bytes(16)),$lang,$f->urlId);$ar=Store::get($db,$t,$u,$p,$again['report_id'])['result'];p2check($again['report_id']!==$rid,'new analysis new id');p2check(Store::get($db,$t,$u,$p,$rid)['result']===$r,'original immutable');
    if($f->service==='history')p2check($ar['metrics']['records']===$r['metrics']['records']+1,'history includes its previous saved analysis');else p2check($ar['metrics']===$r['metrics'],'reanalysis metrics stable');
    p2check(Store::get($db,$t,$u,$p,$rid)['result']===$r,'reanalysis changed original report');
    $archive=$db->prepare('UPDATE projects SET archived_at=? WHERE tenant_id=? AND id=?');
    $archive->execute([gmdate('Y-m-d H:i:s'),$t,$p]);
    try {
        p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$data,$key,$lang,$f->urlId),'FORBIDDEN');
        p2denied(fn()=>Store::save($db,$t,$u,$p,$f->service,$data,bin2hex(random_bytes(16)),$lang,$f->urlId),'FORBIDDEN');
    }finally{
        $archive->execute([null,$t,$p]);
    }
    p2check(Store::get($db,$t,$u,$p,$rid)['result']===$r,'restored report changed');
    p2check(!$db->inTransaction(),'transaction closed');
   }
   $results[$id]=['status'=>'PASS','parent'=>$row['service_id'],'locales'=>['en','ru','uk'],'assertions'=>$n-$startN,'oracle'=>$mode['fixture'].'#cases.'.$mode['case'],'saved_context_fixture_only'=>false,'saved_producer'=>$case['saved_producer']['service']??null];
  }catch(Throwable $e){$failures[]=['mode'=>$id,'error'=>$e->getMessage()];$results[$id]=['status'=>'FAIL','parent'=>$row['service_id'],'assertions'=>$n-$startN];}
  finally{if($f){if($f->db->inTransaction())$f->db->rollBack();$f->cleanup();}}
 }
 foreach(array_diff($selected,array_keys($results)) as $missing)$failures[]=['mode'=>$missing,'error'=>'SELECTED_MODE_NOT_EXECUTED'];
}finally{$foreign->cleanup();file_put_contents($out.'/store.json',json_encode(['status'=>$failures?'FAIL':'PASS','scope'=>'Current saved-mode oracles/counterexamples,locales,owner/project/tenant/revocation,replay,immutable history. Not all numeric/source predicates or full acceptance.','assertions'=>$n,'selected_modes'=>$selected,'modes'=>$results,'failures'=>$failures],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL);}
echo json_encode(['status'=>$failures?'FAIL':'PASS','assertions'=>$n,'modes'=>count($results),'failures'=>$failures],JSON_UNESCAPED_UNICODE).PHP_EOL;if($failures)exit(1);
