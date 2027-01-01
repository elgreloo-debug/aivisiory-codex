<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
use AIVisiory\Google\SearchExportHistory;
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Google/SearchExportHistory.php';

function assertSearchHistory(bool $value):void {
    if (!$value) throw new RuntimeException('Unexpected Search Console history');
}
$f=new LargeDatasetFixture();
$db=$f->db;
$project=$f->projects[0];
try {
    $input=[
        'start'=>'2026-12-01','end'=>'2026-12-14',
        'queries'=>['tea'=>['clicks'=>1,'impressions'=>120,'position'=>5]],
        'windows'=>[['end'=>'2026-12-07','clicks'=>70],['end'=>'2026-12-14','clicks'=>35]]
    ];
    for ($day=1;$day<=14;$day++) $input['days'][sprintf('2026-12-%02d',$day)]=['clicks'=>$day<=7?10:5,'impressions'=>100,'position'=>$day<=7?4:6];
    $count=static function() use ($db,$project):int {
        $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');
        $q->execute([$project]);
        return (int)$q->fetchColumn();
    };
    $save=static fn($input,$key,$host='large.example')=>SearchExportHistory::save(
        $db,$f->tenant,$f->user,$project,$host,'ru',$input,$key
    );
    $key=bin2hex(random_bytes(16));
    $bad=$input;
    $bad['windows'][1]['end']='invalid';
    try {
        $save($bad,$key);
        throw new LogicException('Accepted a malformed final service');
    } catch (InvalidArgumentException) {}
    assertSearchHistory(!$db->inTransaction() && $count()===0);
    $first=$save($input,$key);
    $again=$save($input,$key);
    assertSearchHistory($count()===6 && count(array_filter(array_column($again,'replayed')))===6);
    assertSearchHistory(array_column($first,'id')===array_column($again,'id'));
    foreach ($first as $row) {
        $record=Store::get($db,$f->tenant,$f->user,$project,$row['id']);
        if (in_array($row['service'],['gsc','gsc_queries'],true)) {
            $result=$record['result'];
            $daily=$row['service']==='gsc';
            $facts=$result['detail']['dataset_factor_observations'];
            assertSearchHistory(array_keys($facts)===($daily?['K01','K02','K03','K04']:['K05']));
            foreach ($facts as $fact) assertSearchHistory($fact['status']==='OBSERVED' && $fact['source']==='USER_IMPORTED_DATA');
            assertSearchHistory($daily?$facts['K01']['evidence']['impressions']===1400:$facts['K05']['evidence']['disclosed_only']===true);
            assertSearchHistory($result['metrics']['clicks']===($daily?105:1)
                && $result['metrics']['impressions']===($daily?1400:120)
                && $result['metrics']['position']==5
                && !array_key_exists('url',$result['detail']['rows'][0])
                && !array_key_exists($daily?'query':'date',$result['detail']['rows'][0]));
        }
        assertSearchHistory($record['source']==='USER_IMPORTED' && $record['url_id']===null
            && $record['result']['billing_status']==='NOT_BILLABLE');
    }
    $zero=$input;
    $zero['days']['2026-12-08']=['clicks'=>0,'impressions'=>0,'position'=>null];
    $zero['windows'][1]['clicks']=30;
    $zero['pages']=['https://large.example/private'=>['clicks'=>130,'impressions'=>2000,'position'=>3]];
    $zero['devices']=['Sensitive Device'=>['clicks'=>100,'impressions'=>1300,'position'=>5]];
    $zero['countries']=['Sensitive Country'=>['clicks'=>90,'impressions'=>1100,'position'=>4]];
    $zero['projections']=['page'=>array_values($zero['pages']),'device'=>array_values($zero['devices']),
        'country'=>array_values($zero['countries'])];
    $secondKey=bin2hex(random_bytes(16));
    $second=$save($zero,$secondKey);
    assertSearchHistory(array_column($second,'id')===array_column($save($zero,$secondKey),'id'));
    $dailyId=array_column($second,'id','service')['gsc'];
    $saved=Store::get($db,$f->tenant,$f->user,$project,$dailyId)['result'];
    $day=$saved['detail']['rows'][7];
    $facts=$saved['detail']['dataset_factor_observations'];
    assertSearchHistory($facts['K06']['evidence']['impressions']===2000
        && $facts['K07']['evidence']['clicks']===100 && $facts['K08']['evidence']['clicks']===90
        && !str_contains(json_encode($saved),'Sensitive') && !str_contains(json_encode($saved),'large.example/private'));
    assertSearchHistory($day['date']==='2026-12-08' && array_key_exists('position',$day) && $day['position']===null
        && $saved['metrics']['impressions']===1300 && $saved['metrics']['clicks']===100
        && abs($saved['metrics']['position']-6400/1300)<1e-10);
    assertSearchHistory($count()===12);
    $ga=['start'=>'2026-12-01','end'=>'2026-12-14','views'=>81,'events'=>104,'keys'=>2.5,
        'titles'=>['Private title'=>81]];
    $saveGa=static fn($search,$ga,$nonce)=>SearchExportHistory::save(
        $db,$f->tenant,$f->user,$project,'large.example','ru',$search,$nonce,$ga
    );
    try {
        $saveGa($input,['views'=>-1]+$ga,bin2hex(random_bytes(16)));
        throw new LogicException('Accepted invalid GA4 totals');
    } catch (InvalidArgumentException) {}
    assertSearchHistory(!$db->inTransaction() && $count()===12);
    $gaReport=$saveGa(null,$ga,$key);
    assertSearchHistory(count($gaReport)===1 && $gaReport[0]['service']==='ga4');
    $row=Store::get($db,$f->tenant,$f->user,$project,$gaReport[0]['id']);
    assertSearchHistory($row['source']==='USER_IMPORTED' && $row['url_id']===null &&
        $row['result']['billing_status']==='NOT_BILLABLE' && !str_contains(json_encode($row),'Private title')
        && $row['result']['metrics']['views']===81 && $row['result']['metrics']['key_events']===2.5
        && !isset($row['result']['metrics']['sessions']));
    $both=$saveGa($input,$ga,$key);
    assertSearchHistory($count()===13 && count(array_filter(array_column($both,'replayed')))===7);
    require_once __DIR__.'/../../src/Seo/PageKeywordStore.php';
    require_once __DIR__.'/../../src/Dashboard/ProjectOverview.php';
    $url='https://large.example/Tea';
    $pageInput=['scope'=>['kind'=>'page','url'=>$url]]+$input;
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$f->tenant,$project,$url,hash('sha256',$url,true)]);
    $id=(int)$db->lastInsertId();
    foreach ([['kind'=>'filtered'],['kind'=>'page','url'=>strtolower($url)]] as $badScope) {
        try {
            $save(['scope'=>$badScope]+$input,$key);
            throw new LogicException('Accepted ambiguous page assignment');
        } catch (InvalidArgumentException $error) {
            assertSearchHistory(in_array($error->getMessage(),['GSC_FILTERED_PREVIEW','GSC_PAGE_NOT_REGISTERED'],true));
        }
        assertSearchHistory(!$db->inTransaction() && $count()===13);
    }
    try {
        SearchExportHistory::save($db,$f->tenant,$f->user,$project,'large.example','ru',$pageInput,$key,null,['search'=>$pageInput,'landing'=>[]]);
        throw new LogicException('Mixed project and page inputs');
    } catch (InvalidArgumentException $error) {
        assertSearchHistory($error->getMessage()==='GSC_MIXED_SCOPE');
    }
    $pageRuns=$save($pageInput,$key);
    assertSearchHistory($count()===15 && array_column($pageRuns,'service')===['gsc','gsc_queries']);
    $repeat=$save($pageInput,$key);
    assertSearchHistory(array_column($repeat,'id')===array_column($pageRuns,'id') && count(array_filter(array_column($repeat,'replayed')))===2);
    foreach ($pageRuns as $savedRun) {
        $pageRow=Store::get($db,$f->tenant,$f->user,$project,$savedRun['id']);
        assertSearchHistory((int)$pageRow['url_id']===$id && $pageRow['result']['url']===$url && $pageRow['source']==='USER_IMPORTED');
    }
    $keywordState=\AIVisiory\Seo\PageKeywordStore::read($db,$f->tenant,$f->user,$project,$id);
    assertSearchHistory($keywordState['queries']===['tea']);
    $overview=\AIVisiory\Dashboard\ProjectOverview::load($db,$f->tenant,$f->user,$project,'all',1);
    assertSearchHistory((int)$overview['imports']['gsc']['id']!==$pageRuns[0]['id']);
    echo "PASS Exact GSC URL, same-page keyword suggestions, independent imports and safe replay\n";
    $closed=['scope'=>$pageInput['scope'],'start'=>'2020-03-06','end'=>'2020-03-11','queries'=>$input['queries'],
        'pages'=>[$url=>['clicks'=>453,'impressions'=>600,'position'=>5]]];
    foreach([3,100,95,90,85,80] as $i=>$clicks){
        $closed['days'][sprintf('2020-03-%02d',6+$i)]=['clicks'=>$clicks,'impressions'=>100,'position'=>5];
    }
    $confirmedKey=bin2hex(random_bytes(16));
    $saveConfirmed=static fn($report,$nonce,$comparison=null)=>SearchExportHistory::save(
        $db,$f->tenant,$f->user,$project,'large.example','ru',$report,$nonce,
        conversion:$comparison,confirmPageDays:true
    );
    foreach(['https://large.example/tea','https://other.example/Tea'] as $badUrl){
        $badPage=['scope'=>['kind'=>'page','url'=>$badUrl],'pages'=>[$badUrl=>$closed['pages'][$url]]]+$closed;
        try{
            $saveConfirmed($badPage,$confirmedKey);
            throw new LogicException('Accepted a mismatched page for P05');
        }catch(InvalidArgumentException $error){
            assertSearchHistory($error->getMessage()===($badUrl===strtolower($url)?'GSC_PAGE_NOT_REGISTERED':'GSC_PAGE_DAYS_REQUIRED'));
        }
    }
    try{
        $saveConfirmed($closed,$confirmedKey,['search'=>$input,'landing'=>[]]);
        throw new LogicException('Mixed project and confirmed page input');
    }catch(InvalidArgumentException $error){
        assertSearchHistory($error->getMessage()==='GSC_MIXED_SCOPE');
    }
    assertSearchHistory(!$db->inTransaction() && $count()===15);
    $normal=$save($closed,$confirmedKey);
    assertSearchHistory(array_column($normal,'service')===['gsc','gsc_queries'] && $count()===17);
    $confirmed=$saveConfirmed($closed,$confirmedKey);
    assertSearchHistory($count()===18 && array_column($confirmed,'service')===['gsc','gsc_queries','decline_detection']
        && array_column($confirmed,'replayed')===[true,true,false]);
    $private=Store::get($db,$f->tenant,$f->user,$project,$confirmed[2]['id']);
    $result=$private['result'];
    $factor=array_column($result['checks'],null,'code')['P05'];
    assertSearchHistory((int)$private['url_id']===$id && $result['url']===$url && $result['scope']==='SELECTED_SUPPLIED_PAGE'
        && $result['billing_status']==='NOT_BILLABLE' && $private['source']==='USER_IMPORTED'
        && $result['detail']['sustained_decline']['values']===[100,95,90,85,80] && $result['detail']['alerts']===[]
        && $factor['status']==='NEEDS_REVIEW' && $factor['evidence']['source']==='USER_DECLARED'
        && $factor['evidence']['independently_verified']===false && $factor['evidence']['sampled']===false);
    $again=$saveConfirmed($closed,$confirmedKey);
    assertSearchHistory(array_column($again,'id')===array_column($confirmed,'id') && array_column($again,'replayed')===[true,true,true]);
    assertSearchHistory(array_column($normal,'id')===array_column($save($closed,$confirmedKey),'id') && $count()===18);
    $new=$saveConfirmed($closed,bin2hex(random_bytes(16)));
    assertSearchHistory(array_column($new,'replayed')===[false,false,false] && $count()===21);
    echo "PASS GSC page P05 opt-in, exact registration, mixed scopes, declaration, retries and fresh runs\n";
    foreach (['second.example','large.example'] as $host) {
        if ($host==='large.example') {
            $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')
               ->execute([$project,$f->user]);
            try {
                $saveConfirmed($closed,$confirmedKey);
                throw new LogicException('Allowed revoked page replay');
            } catch (RuntimeException $error) {
                assertSearchHistory($error->getMessage()==='FORBIDDEN');
            }
            assertSearchHistory(!$db->inTransaction() && $count()===21);
        }
        try {
            $save($input,$key,$host);
            throw new LogicException('Allowed mismatched or revoked replay');
        } catch (RuntimeException $error) {
            assertSearchHistory($error->getMessage()==='FORBIDDEN');
        }
        assertSearchHistory(!$db->inTransaction() && $count()===21);
    }
    echo "PASS Search Console transaction, rollback, duplicate, new run, origin, access and billing\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$project]);
    $db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);
    $f->cleanup();
}
