<?php
declare(strict_types=1);
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
require_once 'src/Seo/PageCheckLimiter.php';
use AIVisiory\Security\Security;
use AIVisiory\Seo\PageCheckLimiter;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;$p=$f->projects[0];$t=$f->tenant;$u=$f->user;
$keys=[];
try{
    session_start(Security::sessionOptions(false));
    $csrf=bin2hex(random_bytes(32));
    $_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];
    $cookie=session_name().'='.session_id();
    session_write_close();
    $insert=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
    $ids=[];
    foreach(range(1,8) as $i){
        $url='https://'.($i===8?'second':'large').'.example/'.$i;
        $insert->execute([$t,$i===8?$f->projects[1]:$p,$url,hash('sha256',$url,true)]);
        $id=(int)$db->lastInsertId();
        $ids[]=$id;
        foreach(PageCheckLimiter::dimensions($t,$u,$id,time()) as $d)$keys[$d['key']]=true;
    }
    $call=function(array $urls)use($p,$csrf,$cookie){
        $req=curl_init('http://127.0.0.1:8169/seo_batch_enqueue.php');
        curl_setopt_array($req,[CURLOPT_COOKIE=>$cookie,CURLOPT_TIMEOUT=>10,CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_POSTFIELDS=>http_build_query(['csrf'=>$csrf,'project_id'=>$p,'url_ids'=>json_encode($urls)])]);
        $body=curl_exec($req);
        if(curl_getinfo($req,CURLINFO_RESPONSE_CODE)!==207)throw new RuntimeException('batch HTTP '.curl_getinfo($req,CURLINFO_RESPONSE_CODE));
        $response=json_decode($body,true,64,JSON_THROW_ON_ERROR);
        if($response['charged']!==false)throw new RuntimeException('batch charge');
        return $response['results'];
    };
    // Keep the quota test away from its quarter-hour boundary.
    if(time()%900>885)sleep(901-time()%900);
    $order=[$ids[0],$ids[7],$ids[0],...array_slice($ids,1,6)];
    $first=$call($order);
    if(array_column($first,'status')!==['queued','forbidden','queued','queued','queued','queued','queued','rate_limited'])
        throw new RuntimeException('expected partial success '.json_encode(array_column($first,'status')));
    if($call($order)!==$first)throw new RuntimeException('duplicated job on retry');
    $q=$db->prepare("SELECT COUNT(*) FROM seo_jobs WHERE tenant_id=? AND project_id=? AND status='queued'");
    $q->execute([$t,$p]);
    if((int)$q->fetchColumn()!==6)throw new RuntimeException('lost successful rows');
    echo "PASS HTTP 207, duplicate IDs, denied URL, limit, six committed jobs, safe replay, no worker or payment\n";
}finally{
    $delete=$db->prepare('DELETE FROM seo_check_limits WHERE scope_key=?');
    foreach(array_keys($keys) as $key)$delete->execute([$key]);
    foreach(['seo_jobs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
    $f->cleanup();
}
