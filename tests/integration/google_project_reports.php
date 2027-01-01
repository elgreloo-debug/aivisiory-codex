<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
ob_start();
require __DIR__.'/../../scripts/assert_disposable_mysql_v228.php';
ob_end_clean();
require_once __DIR__.'/../../src/Dashboard/ProjectCreator.php';
require_once __DIR__.'/../../src/Dashboard/UrlIntake.php';
require_once __DIR__.'/../../src/Google/ProjectReports.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Dashboard\{ProjectCreator,UrlIntake};
use AIVisiory\Google\ProjectReports;
use AIVisiory\Security\Security;

function expectBlocked(callable $call):void {
    try {$call();} catch (InvalidArgumentException) {return;}
    catch (RuntimeException $e) {if($e->getMessage()==='FORBIDDEN')return;throw $e;}
    throw new RuntimeException('Access unexpectedly allowed');
}
$db->exec("INSERT INTO tenants(name) VALUES('Reports fixture')");
$t=(int)$db->lastInsertId();
$users=[];
foreach(['owner','member'] as $role) {
    $db->prepare('INSERT INTO users(email) VALUES(?)')->execute([bin2hex(random_bytes(10)).'@example.test']);
    $users[]=$u=(int)$db->lastInsertId();
    $db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$t,$u,$role]);
}
[$u,$other]=$users;
$a=ProjectCreator::create($db,$t,$u,'one.test');
$b=ProjectCreator::create($db,$t,$u,'two.test');
$itemUrls=array_map(fn($i)=>"https://one.test/item?x=$i",range(1,22));
UrlIntake::store($db,$t,$u,$a,array_slice($itemUrls,0,21));
$old=ProjectReports::pages($db,$t,$a,'one.test',1,'','url','asc');
UrlIntake::store($db,$t,$u,$a,[$itemUrls[21]]);
$continued=ProjectReports::pages($db,$t,$a,'one.test',2,'','url','asc',$old['snapshot']);
$original=['https://one.test/',...array_slice($itemUrls,0,21)];
sort($original,SORT_STRING);
if($continued['total']!==22||$continued['snapshot']!==$old['snapshot']
    ||array_column([...$old['items'],...$continued['items']],'url')!==$original)
    throw new RuntimeException('New insert shifted the saved URL window');
foreach(['id','url'] as $sort)foreach(['asc','desc'] as $dir){
    $first=ProjectReports::pages($db,$t,$a,'one.test',1,'',$sort,$dir);
    $last=ProjectReports::pages($db,$t,$a,'one.test',2,'',$sort,$dir,$first['snapshot']);
    $expected=['https://one.test/',...$itemUrls];
    if($sort==='url')sort($expected,SORT_STRING);
    if($dir==='desc')$expected=array_reverse($expected);
    if(count($first['items'])!==20||count($last['items'])!==3
        ||$first['pages']!==2||$last['snapshot']!==$first['snapshot']
        ||$first['sort']!==$sort||$first['dir']!==$dir
        ||array_column([...$first['items'],...$last['items']],'url')!==$expected)
        throw new RuntimeException('Invalid saved URL order or pagination');
}
foreach([[0,''],[100001,''],[1,'','created'],[1,'','id','ASC'],[1,'','url','asc',-1],
    [1,str_repeat('я',201)],[1,"a\nb"],[1,"\xff"]] as $bad)
    expectBlocked(fn()=>ProjectReports::pages($db,$t,$a,'one.test',...$bad));
UrlIntake::store($db,$t,$u,$b,['https://two.test/']);
foreach([['',2,23,3],['0',1,2,2],['%',1,0,0],['_',1,0,0],[' X=22 ',1,1,1],['x=22',1,1,1]] as [$term,$page,$total,$count]){
    $result=ProjectReports::pages($db,$t,$a,'one.test',$page,$term);
    if($result['total']!==$total||count($result['items'])!==$count||$result['page']!==$page)
        throw new RuntimeException('Unexpected project URL filter result');
}
if(ProjectReports::pages($db,$t,$a,'two.test',1,'')['total']!==0||
   ProjectReports::pages($db,$t+1,$a,'one.test',1,'')['total']!==0)
    throw new RuntimeException('Unscoped project URL count');
$foreign=(int)$db->query("SELECT id FROM project_urls WHERE project_id=$b")->fetchColumn();
expectBlocked(fn()=>ProjectReports::target($db,$t,$a,'one.test',$foreign));
$write=fn($tenant,$project,$user,$s,$key)=>ProjectReports::save($db,$tenant,$project,$user,'one.test',$s,$key);
expectBlocked(fn()=>$write($t,$a,$other,'merchant','accounts/7'));
expectBlocked(fn()=>$write($t,$a,$u,'merchant','accounts/7/products'));
$write($t,$a,$u,'merchant','accounts/7');
if(ProjectReports::choices($db,$t,$a,$u)!==['merchant'=>'accounts/7']||ProjectReports::choices($db,$t,$b,$u)!==[])throw new RuntimeException('Merchant isolation');
$write($t,$a,$u,'merchant','');
expectBlocked(fn()=>$write($t,$a,$other,'ga4','properties/1'));
expectBlocked(fn()=>$write($t+1,$a,$u,'ga4','properties/1'));
expectBlocked(fn()=>$write($t,$a,$u,'ga4','properties/1?redirect'));
expectBlocked(fn()=>$write($t,$a,$u,'gsc','sc-domain:notone.test'));
expectBlocked(fn()=>$write($t,$a,$u,'gsc','https://one.test.evil.test/'));
$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$a,$other]);
$write($t,$a,$other,'ga4','properties/5');
$write($t,$a,$u,'ga4','properties/1');
require_once __DIR__.'/../../src/Google/TrendHistory.php';
require_once __DIR__.'/../../src/Dashboard/ProjectRepository.php';
$history=fn($who,$input)=>\AIVisiory\Google\TrendHistory::run($db,$t,$a,$who,$input);
$sample=['trend'=>'save','source'=>'ga4','key'=>'properties/1','days'=>'28','group'=>'events',
 'period_end'=>gmdate('Y-m-d',time()-86400),'total'=>'12','matched'=>'10','falling'=>'2','rising'=>'3',
 'before'=>'100','now'=>'80','limited'=>'1'];
foreach([['days'=>'7'],['group'=>'/secret'],['source'=>'merchant'],['matched'=>'0'],['limited'=>'0'],
         ['period_end'=>'2026-02-30'],['now'=>'-4'],['rising'=>'10'],['before'=>'1.5']] as $bad)
    expectBlocked(fn()=>$history($u,$bad+$sample));
$history($u,$sample);
$history($u,['now'=>'79']+$sample);
$read=['trend'=>'list']+$sample;
$list=$history($u,$read);
if(count($list)!==1||(int)$list[0]['current_value']!==79||$history($u,['days'=>'90']+$read)||
   $history($u,['group'=>'']+$read)) throw new RuntimeException('Snapshot upsert or segmentation');
$write($t,$a,$other,'ga4','properties/1');
if($history($other,$read)) throw new RuntimeException('Cross-user history');

$alerts=fn($who)=>\AIVisiory\Google\TrendHistory::alerts($db,$t,$a,$who);
if ($alerts($other) || ($alerts($u)[0]['current_value']??null)!==79) throw new RuntimeException('Dashboard isolation');
// Move the test observation across the seven UTC day boundary.
$age=$db->prepare("UPDATE research_history SET
 request_hash=UNHEX(SHA2(CONCAT('google-trend/',JSON_UNQUOTE(JSON_EXTRACT(payload,'$.series')),'/',?),256)),
 payload=JSON_SET(payload,'$.saved_day',?) WHERE tenant_id=? AND project_id=? AND user_id=? AND kind=80");
foreach ([7=>0,6=>1] as $days=>$expected) {
    $date=gmdate('Y-m-d',time()-86400*$days);
    $age->execute([$date,$date,$t,$a,$u]);
    if (count($alerts($u))!==$expected) throw new RuntimeException('Dashboard age boundary');
}
$history($u,['now'=>'81']+$sample);
if ($alerts($u)) throw new RuntimeException('Recovery must clear warning');
$history($u,$sample);
if (count($alerts($u))!==1) throw new RuntimeException('20 percent boundary');
$write($t,$a,$other,'ga4','properties/5');
$write($t,$a,$u,'ga4','properties/2');
if ($alerts($u)) throw new RuntimeException('Stale resource alert');
expectBlocked(fn()=>$history($u,$read));
if($history($u,['key'=>'properties/2']+$read)) throw new RuntimeException('Cross-property history');
$write($t,$a,$u,'gsc','sc-domain:one.test');
$write($t,$a,$u,'ga4','');
if(ProjectReports::choices($db,$t,$a,$other)!==['ga4'=>'properties/5'] ||
   ProjectReports::choices($db,$t,$a,$u)!==['gsc'=>'sc-domain:one.test'] ||
   ProjectReports::choices($db,$t,$b,$u)!==[]) throw new RuntimeException('Preference isolation');
$db->exec("UPDATE project_memberships SET revoked_at=NOW() WHERE project_id=$a AND user_id=$other");
expectBlocked(fn()=>$write($t,$a,$other,'ga4',''));
expectBlocked(fn()=>$history($other,['key'=>'properties/5']+$read));
expectBlocked(fn()=>$history($u,$read));
$db->exec("UPDATE projects SET archived_at=NOW() WHERE id=$b");
expectBlocked(fn()=>$write($t,$b,$u,'ga4','properties/1'));
$db->exec("UPDATE projects SET archived_at=NULL WHERE id=$b");
if(getenv('REPORT_BROWSER_SESSION')==='1'){
    require_once __DIR__.'/../../src/Google/FixWindow.php';
    require_once __DIR__.'/../../src/Seo/PageAnalyzer.php';
    $address='https://one.test/item?x=1';
    $pageId=(int)$db->query("SELECT id FROM project_urls WHERE project_id=$a AND url='$address'")->fetchColumn();
    foreach (['2026-05-10'=>'','2026-05-15'=>'<h1>Product</h1>'] as $day=>$heading) {
        $sample=\AIVisiory\Seo\PageAnalyzer::analyze('<html><body>'.$heading.'</body></html>',$address);
        $check=\AIVisiory\Seo\PageCheckHistory::save($db,$t,$a,$pageId,$u,$sample);
        $db->prepare('UPDATE seo_page_checks SET checked_at=? WHERE id=?')->execute([$day.' 11:00:00',$check]);
    }
    $window=\AIVisiory\Google\FixWindow::forPage($db,$t,$a,$pageId,$address);
    if (($window['check']??null)!==$check || ($window['periods'][1]['endDate']??null)!=='2026-05-23' ||
        \AIVisiory\Google\FixWindow::forPage($db,$t,$b,$pageId,$address) ||
        \AIVisiory\Google\FixWindow::forPage($db,$t,$a,$pageId,$address.'0')) throw new RuntimeException('Impact scope');
    session_start(Security::sessionOptions(false));
    $_SESSION=['credentials_version'=>1,'authenticated_at'=>time(),'last_seen_at'=>time(),'user_id'=>$u,'tenant_id'=>$t];
    echo json_encode(['session'=>session_id(),'first'=>$a,'second'=>$b,'foreign'=>$foreign]);
    session_write_close();
} else echo "PASS project, user, tenant, URL isolation, revocation and archive\n";
