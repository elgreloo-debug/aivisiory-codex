<?php
declare(strict_types=1);
use AIVisiory\Platform\DataForSeoAdapter;
use AIVisiory\Google\ProjectReports;
use AIVisiory\Dashboard\UrlIntake;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once 'tests/support/LargeDatasetFixture.php';
foreach(['Security','Google/ProjectReports','Dashboard/UrlIntake','Platform/DataForSeoAdapter'] as $file)
    require_once 'src/'.$file.'.php';
function scopeCheck(bool $ok):void{
    if(!$ok)throw new RuntimeException('Scope check line '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);
}
function rejectScope(Closure $call):void{
    try{$call();}catch(InvalidArgumentException|DomainException $error){return;}
    catch(RuntimeException $error){if($error->getMessage()==='FORBIDDEN')return;throw $error;}
    throw new RuntimeException('Invalid scope accepted');
}
require_once 'src/Google/GoogleSignIn.php';
use AIVisiory\Google\GoogleOAuth;
use AIVisiory\Google\GoogleSignIn;
function denyGoogle(Closure $call,string $reason):void{
 try{$call();}catch(RuntimeException $e){scopeCheck($e->getMessage()===$reason);return;}
 throw new RuntimeException('Expected Google denial');
}
$token=['access_token'=>'offline-test.123','token_type'=>'Bearer','expires_in'=>3600];
scopeCheck(GoogleOAuth::bearer($token)==='offline-test.123');
foreach([['access_token'=>''],['access_token'=>"x\r\ny"],['token_type'=>'Basic'],['expires_in'=>0],['error'=>'invalid_grant']] as $bad)
 denyGoogle(fn()=>GoogleOAuth::bearer($bad+$token),'GOOGLE_LOGIN_TOKEN_INVALID');
$profile=['sub'=>'123456789','email'=>'Test@example.test','email_verified'=>true];
scopeCheck(GoogleSignIn::verifiedProfile($profile)===['123456789','test@example.test']);
denyGoogle(fn()=>GoogleSignIn::verifiedProfile(['email_verified'=>false]+$profile),'GOOGLE_LOGIN_IDENTITY_INVALID');
$session=['google_login_pending'=>['state'=>'single-use','created'=>time(),'verifier'=>str_repeat('a',43)]];
scopeCheck(GoogleSignIn::consume($session,'single-use')===str_repeat('a',43));
denyGoogle(fn()=>GoogleSignIn::consume($session,'single-use'),'GOOGLE_LOGIN_STATE_INVALID');
foreach([time()-601,time()+60] as $invalidTime){
 $session=['google_login_pending'=>['state'=>'expired','created'=>$invalidTime,'verifier'=>str_repeat('a',43)]];
 denyGoogle(fn()=>GoogleSignIn::consume($session,'expired'),'GOOGLE_LOGIN_STATE_INVALID');
}
echo "PASS Google login bearer, verified profile, expired, future and replayed states\n";
$url='https://large.example/clients/start/?lang=uk';
require_once 'src/ServiceWorkbench/Executor.php';
$runTab=static fn($service,$data)=>\AIVisiory\ServiceWorkbench\Executor::run($service,$data,1,'en',['url'=>$url]);
$probe=static function(int $status)use($runTab){
 $html='<html><head><title>Links</title></head><body><a href="/ok">One</a><a href="https://example.org/test">Two</a></body></html>';
 $at='2026-01-01T10:00:00Z';
 return $runTab('broken_links',['html'=>$html,'link_responses'=>[
  ['url'=>'https://large.example/ok','status'=>200,'observed_at'=>$at],
  ['url'=>'https://example.org/test','status'=>$status,'observed_at'=>$at],
 ]]);
};
$links=$probe(999);
scopeCheck($links['metrics']['unresolved_link_responses']===1&&$links['metrics']['available_link_observations']===1&&
 $links['metrics']['broken_observations']===0&&str_contains(json_encode($links),'HTTP_UNRESOLVED'));
scopeCheck($probe(404)['metrics']['broken_observations']===1);
foreach([99,600,998,1000] as $invalid)rejectScope(fn()=>$probe($invalid));
$sample=['gsc'=>['clicks'=>1,'impressions'=>5],'ga4'=>['sessions'=>1,'conversions'=>0]];
$impact=$sample+['baseline'=>$sample,'change_date'=>'2026-02-01','baseline_period'=>['start'=>'2026-01-30','end'=>'2026-01-31'],'current_period'=>['start'=>'2026-02-02','end'=>'2026-02-03']];
$comparison=$runTab('post_fix_impact',$impact);
scopeCheck($comparison['status']==='PARTIAL'&&str_contains(json_encode($comparison),'"days_per_period":2'));
foreach(['2026-01-31','2026-02-02','2026-02-30'] as $bad)
 rejectScope(fn()=>$runTab('post_fix_impact',array_replace($impact,['change_date'=>$bad])));
$impact['current_period']['end']='2026-02-04';
rejectScope(fn()=>$runTab('post_fix_impact',$impact));
$day=['url'=>$url,'date'=>'2026-01-01','clicks'=>2,'impressions'=>10,'position'=>4];
$export=['gsc_export'=>'date','start'=>'2026-01-01','end'=>'2026-01-02','factor_context'=>[],
 'rows'=>[$day,['date'=>'2026-01-02','clicks'=>0,'impressions'=>30,'position'=>8]+$day]];
$summary=$runTab('gsc',$export);
scopeCheck($summary['metrics']['position']==7&&$summary['metrics']['ctr']===0.05&&$summary['url']===$url);
$term=['query'=>'example','url'=>$url,'clicks'=>0,'impressions'=>1,'position'=>3];
$queries=['gsc_export'=>'query','rows'=>[$term]]+$export;
scopeCheck($runTab('gsc_queries',$queries)['metrics']['impressions']===1);
rejectScope(fn()=>$runTab('gsc',$queries));
rejectScope(fn()=>$runTab('gsc_queries',['rows'=>[$term,$term]]+$queries));
foreach([['date'=>'2025-12-31'],['query'=>'mixed'],['url'=>$url.'x'],['clicks'=>11],['position'=>0]] as $bad)
 rejectScope(fn()=>$runTab('gsc',['rows'=>[$bad+$day]]+$export));
rejectScope(fn()=>$runTab('gsc',['factor_context'=>['baseline'=>[]]]+$export));
echo "PASS separate GSC tabs, exact URL, duplicate and date checks\n";
$scope=['keyword'=>'запчастини','location_name'=>'Ukraine','language_name'=>'Ukrainian','device'=>'mobile','depth'=>10];
$task=DataForSeoAdapter::prepare('organic_serp',$scope);
scopeCheck(!$task['send_allowed']&&!$task['network_called']);
$items=[['type'=>'paid'],['type'=>'organic','url'=>$url,'rank_absolute'=>2,
    'title'=>'X'.str_repeat('ї',520),'description'=>'X'.str_repeat('ю',1510)]];
$data=['_fixture'=>['status'=>'DEMO','provider'=>'dataforseo','live'=>false,'cost_is_synthetic'=>true],
    'status_code'=>20000,'cost'=>0,'tasks'=>[['data'=>$task['body'][0],'status_code'=>20000,'result'=>[['items'=>$items]]]]];
$result=DataForSeoAdapter::scopedSerpFixture($scope,$data);
scopeCheck(!$result['billing_eligible']&&count($result['items'])===1&&$result['items'][0]['url']===$url);
scopeCheck($result['items'][0]['position']===2&&strlen($result['items'][0]['title'])<=1000);
json_encode($result,JSON_THROW_ON_ERROR);
rejectScope(fn()=>DataForSeoAdapter::scopedSerpFixture(['device'=>'desktop']+$scope,$data));
$f=new LargeDatasetFixture();
$db=$f->db;$tenant=$f->tenant;$project=$f->projects[0];$user=$f->user;
try{
    UrlIntake::store($db,$tenant,$user,$project,[$url,'https://large.example/']);
    $pages=ProjectReports::pages($db,$tenant,$project,'large.example',1,'/clients/start/');
    scopeCheck($pages['total']===1);
    $id=(int)$pages['items'][0]['id'];
    scopeCheck(ProjectReports::target($db,$tenant,$project,'large.example',$id)===$url);
    rejectScope(fn()=>ProjectReports::target($db,$tenant,$f->projects[1],'second.example',$id));
    $save=fn($source,$key)=>ProjectReports::save($db,$tenant,$project,$user,'large.example',$source,$key);
    $save('gsc','sc-domain:large.example');
    $save('ga4','properties/123');
    rejectScope(fn()=>$save('gsc','sc-domain:other.example'));
    rejectScope(fn()=>$save('ga4','properties/0'));
    scopeCheck(ProjectReports::choices($db,$tenant,$project,$f->other)===[]);
    $save('ga4','');
    scopeCheck(ProjectReports::choices($db,$tenant,$project,$user)===['gsc'=>'sc-domain:large.example']);
    $db->prepare('UPDATE project_memberships SET revoked_at=NOW() WHERE project_id=? AND user_id=?')->execute([$project,$user]);
    rejectScope(fn()=>$save('ga4','properties/456'));
}finally{
    $db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);
    $f->cleanup();
}
echo "PASS synthetic SERP UTF-8 and exact URL, Google choices, isolation, disconnect and revoked access\n";
