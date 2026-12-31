<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\ServiceWorkbench\{Store,SavedMetricComparison};
require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
require_once __DIR__.'/../../scripts/assert_disposable_mysql_v228.php';
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Google/PageSpeedPanel.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
function checkPsi(bool $ok,string $case):void{if(!$ok)throw new \RuntimeException($case);}
function rejectsPsi(\Closure $fn,string $code):void{
 try{$fn();}catch(\Throwable $e){if($e->getMessage()===$code)return;throw $e;}
 throw new \RuntimeException('Expected '.$code);
}
// Capture the real request builder without allowing network activity.
function curl_init($url){return (object)['url'=>$url];}
function curl_setopt_array($ch,$opts){$ch->opts=$opts;return true;}
function curl_getinfo($ch,$field){return $GLOBALS['http'];}
function curl_exec($ch){
 global $key,$target,$device,$wrong,$requests,$during;
 ++$requests;
 checkPsi(str_starts_with($ch->url,'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?')
   &&!str_contains($ch->url,$key)&&!$ch->opts[CURLOPT_FOLLOWLOCATION]
   &&in_array('X-Goog-Api-Key: '.$key,$ch->opts[CURLOPT_HTTPHEADER],true),'Credential transport');
 parse_str(parse_url($ch->url,PHP_URL_QUERY),$args);
 checkPsi($args['url']===$target&&$args['strategy']===$device,'Request selection');
 if($during)$during();
 $body=json_encode(['lighthouseResult'=>['requestedUrl'=>$target,'finalUrl'=>$wrong?$target.'2':$target,
  'fetchTime'=>gmdate('Y-m-d\TH:i:s.000\Z'),'configSettings'=>['formFactor'=>$device],
  'categories'=>['performance'=>['score'=>0.83]],'audits'=>[
   'first-contentful-paint'=>['numericValue'=>1400.25,'numericUnit'=>'millisecond'],
   'cumulative-layout-shift'=>['numericValue'=>0.001,'numericUnit'=>'unitless'],
   'total-blocking-time'=>['numericValue'=>0,'numericUnit'=>'millisecond'],
   'largest-contentful-paint'=>['numericValue'=>2345,'numericUnit'=>'millisecond']]]]);
 return $ch->opts[CURLOPT_WRITEFUNCTION]($ch,$body)===strlen($body);
}
putenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY='.bin2hex(random_bytes(32)));
$f=new \LargeDatasetFixture();
$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];
$target='https://large.example/p?item=42&lang=uk';$key=bin2hex(random_bytes(20));
$device='mobile';$wrong=false;$http=200;$requests=0;$during=null;
try{
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$target,hash('sha256',$target,true)]);
 $page=(int)$db->lastInsertId();
 $a=new ClientPageSpeed($db,$t,$u,$p);
 $b=new ClientPageSpeed($db,$t,$f->other,$p);
 $c=new ClientPageSpeed($db,$t,$u,$f->projects[1]);
 rejectsPsi(fn()=>$a->save('invalid'),'KEY_FORMAT');
 $a->save($key);
 checkPsi($a->state()==='saved'&&$b->state()==='empty'&&$c->state()==='empty','Member/project isolation');
 rejectsPsi(fn()=>$b->run($page,$device,'en'),'NO_PERSONAL_KEY');
 rejectsPsi(fn()=>$c->run($page,$device,'en'),'FORBIDDEN');
 rejectsPsi(fn()=>$a->run($page,'tablet','en'),'INVALID_STRATEGY');
 checkPsi($requests===0,'Unexpected request');
 $q=$db->prepare('SELECT sealed_key FROM client_pagespeed_keys WHERE project_id=? AND user_id=?');
 $q->execute([$p,$u]);$sealed=$q->fetchColumn();
 checkPsi(!str_contains($sealed,$key),'Plaintext key');
 $b->save(bin2hex(random_bytes(20)));
 $db->prepare('UPDATE client_pagespeed_keys SET sealed_key=? WHERE project_id=? AND user_id=?')->execute([$sealed,$p,$f->other]);
 rejectsPsi(fn()=>$b->run($page,$device,'en'),'DECRYPT_FAILED');
 checkPsi($b->state()==='unreadable','Wrong owner must require key replacement');
 ob_start();PageSpeedPanel::render($b,$p,['id'=>$page,'url'=>$target],str_repeat('f',64),'en',true);$broken=ob_get_clean();
 checkPsi(!str_contains($broken,'id="psi-run"')&&str_contains($broken,'value="remove"'),'Invalid key actions');
 $b->remove();
 $reset=fn()=>$db->prepare('UPDATE client_pagespeed_keys SET next_run=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);
 foreach(['mobile','desktop'] as $device){
  $reset();
  $run=$a->run($page,$device,'ru');
  $stored=Store::get($db,$t,$u,$p,$run['id']);
  checkPsi($a->state()==='verified'&&$run['score']==83&&$run['lcp']==2345&&$stored['result']['url']===$target
   &&$stored['result']['detail']['pagespeed_lab']['device']===$device&&!str_contains(json_encode($stored),$key),'Stored measurement');
  $html=\AIVisiory\ServiceWorkbench\View::render($stored,'ru');
  checkPsi(str_contains($html,'Lighthouse · '.$device.' · 83/100 · LCP 2345 ms')&&!str_contains($html,$key),'Report HTML');
  $savedMetrics=$stored['result']['detail']['pagespeed_lab']['lab_metrics'];
  ksort($savedMetrics);
  checkPsi($run['lab_metrics']===['fcp_ms'=>1400.25,'cls'=>0.001,'tbt_ms'=>0]
   &&$savedMetrics===['cls'=>0.001,'fcp_ms'=>1400.25,'tbt_ms'=>0]
   &&str_contains($html,'FCP 1400 ms · CLS 0.001 · TBT 0 ms'),'Lab metrics lost or wrong units');
  checkPsi(str_contains($html,'полевые данные реальных пользователей (p75)'),'Lab and field scope');
  $pdf=\AIVisiory\ServiceWorkbench\Pdf::render($stored,'ru');
  checkPsi(str_starts_with($pdf,'%PDF-1.4')&&str_ends_with($pdf,"%%EOF\n"),'PDF');
  rejectsPsi(fn()=>$a->run($page,$device,'ru'),'PSI_WAIT');
 }
 $sample=['requestedUrl'=>$target,'finalUrl'=>$target,'fetchTime'=>gmdate('Y-m-d\TH:i:s.000\Z'),
  'configSettings'=>['formFactor'=>'mobile'],'categories'=>['performance'=>['score'=>0.9]]];
 $read=fn($audits)=>OfflinePageSpeed::read(200,json_encode(['lighthouseResult'=>$sample+['audits'=>$audits]]),$target,'mobile');
 checkPsi(OfflinePageSpeed::metricSuffix($read([])['lab_metrics'])==='','Missing audits must not show as zero');
 $err=['errorMessage'=>'missing','numericValue'=>0,'numericUnit'=>'millisecond'];
 checkPsi($read(['total-blocking-time'=>$err])['lab_metrics']['tbt_ms']===null,'Failed audit must not show as zero');
 rejectsPsi(fn()=>$read(['cumulative-layout-shift'=>['numericValue'=>1,'numericUnit'=>'millisecond']]),'INVALID_LAB_UNIT');
 $master=getenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY');
 putenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY');
 rejectsPsi(fn()=>$a->state(),'PLATFORM_KEY_REQUIRED');
 putenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY='.bin2hex(random_bytes(32)));
 checkPsi($a->state()==='unreadable','Rotated key must not appear verified');
 putenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY='.$master);
 foreach(['ru','uk','en'] as $lang){
  $_SESSION['psi'][$p]=[$page,$run];
  ob_start();PageSpeedPanel::render($a,$p,['id'=>$page,'url'=>$target],str_repeat('f',64),$lang,true);$html=ob_get_clean();
  checkPsi(str_contains($html,'FCP 1400 ms · CLS 0.001 · TBT 0 ms'),'Missing panel metrics');
  checkPsi(str_contains($html,'data-page="'.$page.'"')&&!str_contains($html,$key)&&str_contains($html,'type="password"')&&str_contains($html,'value="remove"')
   &&str_contains($html,'item=42&amp;lang=uk'),'Key exposure or bad controls');
 }
 foreach([403=>'PSI_ACCESS',429=>'PSI_QUOTA',500=>'PSI_NETWORK'] as $http=>$error){
  $reset();rejectsPsi(fn()=>$a->run($page,$device,'en'),$error);
 }
 $http=200;$wrong=true;$reset();rejectsPsi(fn()=>$a->run($page,$device,'en'),'PAGESPEED_SCOPE_MISMATCH');
 $wrong=false;$reset();$during=fn()=>$a->remove();
 rejectsPsi(fn()=>$a->run($page,$device,'en'),'PSI_CHANGED');
 checkPsi($a->state()==='empty','Disconnect');
 $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$q->execute([$p]);
 checkPsi((int)$q->fetchColumn()===2,'Unexpected history entry');
 $lab=['kind'=>'lab','lighthouse_performance'=>0.34,'observed_at'=>'2025-01-01T00:00:00Z',
  'lighthouse'=>['device'=>'mobile','version'=>'12.8.2','throttling'=>'simulate','url'=>$target,'metrics'=>['LCP'=>5953,'CLS'=>0]]];
 $save=fn($data)=>Store::save($db,$t,$u,$p,'pagespeed',$data,bin2hex(random_bytes(16)),'ru',$page)['report_id'];
 $wrongPage=$lab;$wrongPage['lighthouse']['url'].='2';
 rejectsPsi(fn()=>$save($wrongPage),'SELECTED_PAGE_MISMATCH');
 $first=$save($lab);
 $saved=Store::get($db,$t,$u,$p,$first);
 checkPsi($saved['result']['url']===$target&&$saved['result']['detail']['pagespeed_lab']['lab_metrics']['cls']===0
  &&str_contains(\AIVisiory\ServiceWorkbench\View::render($saved,'ru'),'LCP 5953'),'Imported lab history');
 $lab['observed_at']='2025-01-02T00:00:00Z';
 $lab['lighthouse_performance']=0.56;
 $second=$save($lab);
 checkPsi(SavedMetricComparison::get($db,$t,$u,$p,$first,$second)['status']==='COMPARABLE','Same lab settings');
 $lab['lighthouse']['device']='desktop';
 $third=$save($lab);
 checkPsi(SavedMetricComparison::get($db,$t,$u,$p,$first,$third)['status']==='INCOMPARABLE','Changed device');
 $q->execute([$p]);checkPsi((int)$q->fetchColumn()===5,'Rejected comparison input persisted');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND project_id=?')->execute([$u,$p]);
 rejectsPsi(fn()=>$a->save($key),'FORBIDDEN');
 echo "PASS isolated personal PageSpeed keys, device, scope, report, quota, revoke and disconnect\n";
}finally{
 foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}
