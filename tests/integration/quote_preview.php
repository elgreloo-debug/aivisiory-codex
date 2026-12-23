<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_ENV')!=='test')exit(77);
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
    $post=static function(int $expected,array $replace=[],bool $login=true)use($csrf,$cookie,$project){
        $body=http_build_query($replace+['csrf'=>$csrf,'project_id'=>$project,'services'=>['pagespeed']]);
        $headers="Content-Type: application/x-www-form-urlencoded\r\n".($login?"Cookie: $cookie\r\n":'');
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>$headers,'content'=>$body,
            'ignore_errors'=>true,'timeout'=>5,'follow_location'=>0]]);
        $response=file_get_contents('http://127.0.0.1:8169/quote_preview.php',false,$context);
        $status=explode(' ',$http_response_header[0]??'')[1]??'';
        if((int)$status!==$expected)throw new RuntimeException("Expected $expected received $status");
        return json_decode($response,true,32,JSON_THROW_ON_ERROR);
    };
    $post(401,[],false);
    $post(403,['csrf'=>'invalid']);
    $post(422,['services'=>[['invalid']]]);
    $post(422);
    $url='https://large.example/preview';
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$f->tenant,$project,$url,hash('sha256',$url,true)]);
    $quote=$post(200)['quote'];
    if($quote['estimated_price_cents']!==0||$quote['can_charge']!==false||$quote['margin_audit']['target_met']!==null)
        throw new RuntimeException('zero preview');
    $quote=$post(200,['services'=>['page_seo']])['quote'];
    if($quote['estimated_price_cents']<=0||$quote['can_charge']!==false)throw new RuntimeException('paid preview');
    $ids=array_column(json_decode(file_get_contents(__DIR__.'/../../config/services.json'),true,32,JSON_THROW_ON_ERROR),'id');
    $all=$post(200,['services'=>$ids])['quote'];
    if(count($all['items'])!==35||$all['can_confirm']||$all['can_reserve']||$all['can_charge'])
        throw new RuntimeException('unsafe full catalogue');
    $post(422,['services'=>['page_seo','page_seo']]);
    $post(422,['services'=>['page_seo','not_a_service']]);
    $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$project]);
    $post(403);
    $db->prepare('UPDATE projects SET archived_at=NULL WHERE id=?')->execute([$project]);
    $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$project,$f->user]);
    $post(403);
    echo "PASS quote HTTP and MySQL: zero, priced, bad selection, empty project, guest, CSRF, archive, revocation\n";
}finally{
    $db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);
    $f->cleanup();
}
