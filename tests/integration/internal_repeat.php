<?php
declare(strict_types=1);

use AIVisiory\Research\ServiceDigest;
use AIVisiory\ServiceWorkbench\{Store,ServiceJourney,Catalog};
use AIVisiory\Security\Security;
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'tests/support/ServiceCases32.php';
require_once 'src/Security.php';
require_once 'src/ServiceWorkbench/Store.php';
require_once 'src/Research/ServiceDigest.php';

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('PUBLIC_TEST_PORT')!=='8183')exit(77);
function insist(bool $condition,string $reason):void {
    if(!$condition)throw new RuntimeException($reason);
}
function page98(string $route,array $params,string $cookie):string {
    $request=curl_init('http://127.0.0.1:8183/aivisiory/'.$route.'?'.http_build_query($params));
    curl_setopt_array($request,[CURLOPT_COOKIE=>$cookie,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>8]);
    $body=curl_exec($request);
    insist(curl_getinfo($request,CURLINFO_RESPONSE_CODE)===200,'status '.$route.' '.curl_getinfo($request,CURLINFO_RESPONSE_CODE));
    return $body;
}
ob_start();
$cases=cases32();
$count=$plans=0;
foreach(['ru','ua','en'] as $locale){
    // Separate clients so the production per-client quota is exercised, never disabled.
    foreach(array_chunk($cases,25,true) as $chunk){
        $f=new LargeDatasetFixture();
        $db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];
        try{
            session_id(bin2hex(random_bytes(16)));
            session_start(Security::sessionOptions(false));
            $_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),
                'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
            $cookie=session_name().'='.session_id();
            session_write_close();
            $db->prepare("UPDATE projects SET hostname='example.org' WHERE id=?")->execute([$p]);
            $url='https://example.org/page';
            $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
               ->execute([$t,$p,$url,hash('sha256',$url,true)]);
            $uid=(int)$db->lastInsertId();
            $save=fn($tool,$data,$key)=>Store::save($db,$t,$u,$p,$tool,$data,$key,$locale,$uid);
            $base=$save('page_seo',$cases['page_seo/base'],bin2hex(random_bytes(16)))['report_id'];
            $params=['project_id'=>$p,'lang'=>$locale];
            foreach($chunk as $mode=>$data){
                $tool=explode('/',$mode)[0];
                if(in_array($tool,['reports','seo_copilot','fix_verification'],true))$data['report_id']=$base;
                $first=$save($tool,$data,bin2hex(random_bytes(16)))['report_id'];
                $key=bin2hex(random_bytes(16));
                $second=$save($tool,$data,$key)['report_id'];
                $retry=$save($tool,$data,$key);
                insist($first!==$second&&$retry['replayed']&&$retry['report_id']===$second,'retry '.$mode);
                $report=ServiceJourney::read($db,$t,$u,$p,$second,$locale);
                if(isset($report['journey'])&&!$report['journey']['needs_data']){
                    insist($report['journey']['previous']===$first,'previous '.$mode);
                }
                ++$count;
                if(!ServiceJourney::group($tool))continue;
                $digest=ServiceDigest::read($db,$t,$u,$p);
                insist((int)$digest[$tool]['id']===$second,'latest '.$mode);
                $plan=page98('seo-action-workspace',$params+['from_report'=>$second,'plan'=>1],$cookie);
                insist(str_contains($plan,'id="service-step"')&&str_contains($plan,'service_report_id='.$second.'#service-content'),'plan '.$mode);
                ++$plans;
            }
            $workspace=page98('analysis-workspace',$params,$cookie);
            insist(str_contains($workspace,'id="report-overview"'),'client overview');
        }finally{
            foreach(['service_alerts','service_monitor_rules','service_runs','project_urls'] as $table)
                $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
            $f->cleanup();
        }
    }
}
insist($count===count($cases)*3&&$plans>=105,'incomplete coverage');
echo "PASS $count repeated modes, $plans HTTP plan and return paths, 3 languages\n";
