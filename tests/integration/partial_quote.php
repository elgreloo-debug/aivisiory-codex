<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;

$f=new LargeDatasetFixture();
$db=$f->db;$project=$f->projects[0];
try{
    $csrf=bin2hex(random_bytes(32));
    session_start(Security::sessionOptions(false));
    $_SESSION=['user_id'=>$f->user,'tenant_id'=>$f->tenant,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];
    $cookie=session_name().'='.session_id();
    session_write_close();
    $insert=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
    foreach(['https://large.example/a','https://large.example/b'] as $url)
        $insert->execute([$f->tenant,$project,$url,hash('sha256',$url,true)]);
    $request=static function(array $failed,int $expected)use($project,$csrf,$cookie):array{
        $form=['project_id'=>$project,'csrf'=>$csrf,'services'=>['page_seo','gsc'],'failed_units'=>$failed];
        $curl=curl_init('http://127.0.0.1:8169/quote_preview.php');
        curl_setopt_array($curl,[CURLOPT_COOKIE=>$cookie,CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>5,CURLOPT_POSTFIELDS=>http_build_query($form)]);
        $body=curl_exec($curl);
        if(curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==$expected)throw new RuntimeException('HTTP '.$expected.' expected');
        return json_decode($body,true,32,JSON_THROW_ON_ERROR);
    };
    $q=$request(['page_seo'=>1],200)['quote'];
    $scenario=$q['partial_scenario'];
    if($scenario['delivered_units']!==['page_seo'=>1,'gsc'=>1]||$scenario['can_charge']||$scenario['can_refund']
        ||$scenario['delivered_price_cents']+$scenario['price_reduction_cents']!==$q['estimated_price_cents']
        ||$request(['page_seo'=>1],200)['quote']!==$q)throw new RuntimeException('unsafe partial preview');
    foreach([['page_seo'=>3],['gsc'=>2],['ga4'=>1],['page_seo'=>-1],['page_seo'=>'0.5'],['gsc'=>[1]]] as $bad)$request($bad,422);
    echo "PASS partial batch HTTP replay, scope, mixed units and invalid counts\n";
}finally{
    $db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);
    $f->cleanup();
}
