<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Google/GoogleOAuth.php';
require_once __DIR__.'/../../src/Google/GoogleConnections.php';
require_once __DIR__.'/../../src/Google/GoogleMetrics.php';
require_once __DIR__."/../../src/Google/GoogleAnalyticsService.php";
use AIVisiory\Google\{GoogleAnalyticsService, GoogleOAuth as OAuth, GoogleConnections as Connections, GoogleMetrics as Metrics};

function verifyGoogle(bool $ok,string $why):void {
    if (!$ok) throw new LogicException($why);
}
function expectGoogle(string $reason,callable $call):void {
    try { $call(); } catch (RuntimeException|InvalidArgumentException $e) {
        verifyGoogle($reason===$e->getMessage(),"expected $reason, got ".$e->getMessage());
        return;
    }
    throw new LogicException("expected $reason");
}
putenv('AIVISIORY_TOKEN_ENCRYPTION_KEY='.base64_encode(random_bytes(32)));
putenv('AIVISIORY_GOOGLE_CLIENT_ID=test-id');
putenv('AIVISIORY_GOOGLE_CLIENT_SECRET=test-secret');
putenv('AIVISIORY_GOOGLE_REDIRECT_URI=https://example.invalid/google_callback.php');
$f=new LargeDatasetFixture();
$db=$f->db;
$args=[$db,$f->tenant,$f->user,$f->projects[0]];
$who=['sub'=>'123456789','email'=>'user@example.invalid'];
$tabs=[];
$read=['GSC'=>'webmasters','GA4'=>'analytics'];
try {
    if (in_array('--upgrade',$argv,true)) {
        $access=OAuth::encrypt('fixture-legacy-token');
        $scopes=implode(' ',array_unique([...OAuth::scopes('GSC'),...OAuth::scopes('GA4')]));
        $db->prepare('INSERT INTO google_connections(tenant_id,project_id,user_id,google_subject,access_token_enc,expires_at,scopes) VALUES(?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR),?)')
            ->execute([$f->tenant,$f->projects[0],$f->user,$who['sub'],$access,$scopes]);
        $legacy=(int)$db->lastInsertId();
        $db->prepare("INSERT INTO google_resource_bindings(tenant_id,project_id,connection_id,resource_type,resource_id,display_name) VALUES(?,?,?,'GSC','sc-domain:example.org','legacy')")
            ->execute([$f->tenant,$f->projects[0],$legacy]);
        $proc=proc_open([PHP_BINARY,'scripts/migrate.php','--apply'],[['file','/dev/null','r'],['file','/dev/null','w'],STDERR],$pipes);
        verifyGoogle(proc_close($proc)===0,'upgrade failed');
        foreach (['GSC','GA4'] as $type) verifyGoogle(Connections::accessToken(...[...$args,$legacy,$type])==='fixture-legacy-token','legacy access');
        verifyGoogle((int)Metrics::binding(...[...$args,'GSC'])['connection_id']===$legacy,'legacy binding');
        Connections::disconnect(...[...$args,$legacy]);
    }
    foreach ($read as $type=>$api) {
        $url=OAuth::prepareAuthorization($tabs,$f->tenant,$f->user,$f->projects[0],$type);
        parse_str(parse_url($url,PHP_URL_QUERY),$p);
        verifyGoogle($p['scope']==="https://www.googleapis.com/auth/$api.readonly openid email"
            && $p['include_granted_scopes']==='false','minimal consent');
        $states[$type]=$p['state'];
        $tokens[$type]=['access_token'=>bin2hex(random_bytes(18)),'refresh_token'=>bin2hex(random_bytes(18)),
            'scope'=>str_replace(' email',' https://www.googleapis.com/auth/userinfo.email',$p['scope']),'expires_in'=>3600];
    }
    foreach (['GA4','GSC'] as $type) {
        $pending=OAuth::consume($tabs,$states[$type],$f->tenant,$f->user);
        verifyGoogle($pending['source']===$type,'mixed tabs');
        expectGoogle('OAUTH_STATE_INVALID',fn()=>OAuth::consume($tabs,$states[$type],$f->tenant,$f->user));
        expectGoogle('EXTERNAL_INTEGRATION_NOT_APPROVED',fn()=>OAuth::begin($tabs,1,1,1,$type));
        Connections::save(...[...$args,$tokens[$type],$who,$type]);
    }
    expectGoogle('INVALID_RESOURCE_TYPE',fn()=>OAuth::prepareAuthorization($tabs,1,1,1,'all'));
    expectGoogle('GOOGLE_SCOPE_MISSING',fn()=>Connections::save(...[...$args,$tokens['GA4'],$who,'GSC']));
    $extra=$tokens['GSC'];
    $extra['scope'].=' '.OAuth::scopes('GA4')[0];
    expectGoogle('GOOGLE_SCOPE_UNEXPECTED',fn()=>Connections::save(...[...$args,$extra,$who,'GSC']));
    $ids=array_column(Connections::list(...$args),'id','consent_source');
    verifyGoogle(count($ids)===2 && $ids['GSC']!==$ids['GA4'],'independent rows');
    $second=new LargeDatasetFixture();
    try {
        $otherOrg=[$second->db,$second->tenant,$second->user,$second->projects[0]];
        verifyGoogle(Connections::list(...$otherOrg)===[],'cross-tenant leak');
        foreach (['GSC','GA4'] as $source) {
            $foreignKey=(int)$ids[$source];
            $fresh=['access_token'=>bin2hex(random_bytes(20)),'refresh_token'=>bin2hex(random_bytes(20))]+$tokens[$source];
            Connections::save(...[...$otherOrg,$fresh,$who,$source]);
            $localKey=(int)Connections::list(...$otherOrg)[0]['id'];
            verifyGoogle($localKey!==$foreignKey && Connections::accessToken(...[...$otherOrg,$localKey,$source])===$fresh['access_token'],'organization token mismatch');
            expectGoogle('FORBIDDEN',fn()=>Connections::accessToken(...[...$otherOrg,$foreignKey,$source]));
            expectGoogle('GOOGLE_CONNECTION_REVOKED',fn()=>Connections::bind(...[...$otherOrg,$foreignKey,$source,'test']));
            expectGoogle('FORBIDDEN',fn()=>Connections::disconnect(...[...$otherOrg,$foreignKey]));
            Connections::disconnect(...[...$otherOrg,$localKey]);
            verifyGoogle(Connections::accessToken(...[...$args,$foreignKey,$source])===$tokens[$source]['access_token'],'other organization modified');
        }
    } finally {
        $second->db->prepare('DELETE FROM google_connections WHERE tenant_id=?')->execute([$second->tenant]);
        $second->cleanup();
    }
    $member=[$db,$f->tenant,$f->other,$f->projects[0]];
    verifyGoogle(Connections::list(...$member)===[],'another member can see Google email');
    foreach (['GSC'=>'getSearchConsoleSites','GA4'=>'getGa4Properties'] as $type=>$method) {
        $ownerKey=(int)$ids[$type];
        $foreign=new GoogleAnalyticsService(...[...$member,$ownerKey]);
        expectGoogle('FORBIDDEN',fn()=>$foreign->$method());
        expectGoogle('FORBIDDEN',fn()=>Connections::bind(...[...$member,$ownerKey,$type,'test']));
        expectGoogle('FORBIDDEN',fn()=>Connections::disconnect(...[...$member,$ownerKey]));
        $partial=$tokens[$type];
        unset($partial['refresh_token']);
        expectGoogle('GOOGLE_REFRESH_MISSING',fn()=>Connections::save(...[...$member,$partial,$who,$type]));
        $separate=['access_token'=>bin2hex(random_bytes(20)),'refresh_token'=>bin2hex(random_bytes(20))]+$tokens[$type];
        Connections::save(...[...$member,$separate,$who,$type]);
        $own=(int)Connections::list(...$member)[0]['id'];
        verifyGoogle($own!==$ownerKey && Connections::accessToken(...[...$member,$own,$type])===$separate['access_token'],'consent collision');
        Connections::disconnect(...[...$member,$own]);
        verifyGoogle(Connections::accessToken(...[...$args,$ownerKey,$type])===$tokens[$type]['access_token'],'other consent changed');
    }
    require_once __DIR__.'/../../src/Google/GoogleOAuthService.php';
    $both=$tokens['GSC'];
    $both['scope']=implode(' ',OAuth::scopes('BOTH'));
    $pair=Connections::save(...[...$args,$both,$who,'BOTH']);
    $oauth=new \AIVisiory\Google\GoogleOAuthService($db,$f->tenant,$f->projects[0],$pair);
    $remove=new ReflectionMethod($oauth,'remove');
    $mock=static function($token)use($both){verifyGoogle($token===$both['refresh_token'],'wrong revoke token');};
    expectGoogle('GOOGLE_SHARED_GRANT',fn()=>$remove->invoke($oauth,$f->user,$mock));
    expectGoogle('FORBIDDEN',fn()=>$oauth->getValidAccessToken($f->other,'GA4'));
    Connections::disconnect(...[...$args,$pair]);
    $pair=Connections::save(...[...$args,$both,['sub'=>'987654321'],'BOTH']);
    $oauth=new \AIVisiory\Google\GoogleOAuthService($db,$f->tenant,$f->projects[0],$pair);
    $store=new ReflectionMethod(Connections::class,'storeSelections');
    $choices=['GSC'=>['id'=>'sc-domain:large.example','name'=>'large.example'],'GA4'=>['id'=>'properties/12','name'=>'test']];
    $store->invoke(null,...[...$args,$pair,$choices]);
    verifyGoogle(count(Connections::bindings(...$args))===2,'pair missing');
    verifyGoogle(Connections::bindings(...$member)===[],'member sees private selection');
    expectGoogle('GOOGLE_RESOURCE_NOT_CONNECTED',fn()=>Metrics::binding(...[...$member,'GA4']));
    expectGoogle('GOOGLE_REVOKE_FAILED',fn()=>$remove->invoke($oauth,$f->user,static fn()=>throw new RuntimeException('GOOGLE_REVOKE_FAILED')));
    verifyGoogle(count(Connections::bindings(...$args))===2,'failed revoke changed selection');
    $remove->invoke($oauth,$f->user,$mock);
    verifyGoogle(Connections::bindings(...$args)===[],'successful revoke retained bindings');
    verifyGoogle(session_start(\AIVisiory\Security\Security::sessionOptions(false)),"session");
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    foreach (['en'=>'Connect','ru'=>'Подключить','uk'=>'Підключити'] as $lang=>$label) {
        $_SERVER['REQUEST_METHOD']='GET';
        $_GET=['project_id'=>$f->projects[0],'lang'=>$lang];
        ob_start();
        (static function(){require __DIR__.'/../../public/google_resources.php';})();
        $html=ob_get_clean();
        verifyGoogle(substr_count($html,'name="source"')===3 && substr_count($html,' disabled>')===3 &&
            str_contains($html,$label.' Google Search Console') && str_contains($html,$label.' Google Analytics 4')
            && !str_contains($html,$tokens['GSC']['access_token']) && !str_contains($html,$tokens['GA4']['access_token']),"settings $lang");
    }
    $archiveUi=$db->prepare('UPDATE projects SET archived_at=? WHERE tenant_id=? AND id=?');
    $archiveUi->execute([gmdate('Y-m-d H:i:s'),$f->tenant,$f->projects[0]]);
    foreach(['en'=>'This project is archived','ru'=>'Проект в архиве','ua'=>'Проєкт в архіві'] as $lang=>$notice){
        $_GET=['project_id'=>$f->projects[0],'lang'=>$lang];
        ob_start();
        (static function(){require __DIR__.'/../../public/google_resources.php';})();
        $html=ob_get_clean();
        verifyGoogle(str_contains($html,$notice)&&substr_count($html,' disabled>')===3
            &&substr_count($html,'value="disconnect"')===2&&!str_contains($html,'value="choose"'),"archive controls $lang");
    }
    $archiveUi->execute([null,$f->tenant,$f->projects[0]]);
    session_destroy();
    foreach (['GA4'=>'GSC','GSC'=>'GA4'] as $type=>$other) {
        $id=(int)$ids[$type];
        Connections::assertCurrent(...[...$args,$id,$type]);
        verifyGoogle(Connections::accessToken(...[...$args,$id,$type])===$tokens[$type]['access_token'],'wrong token');
        expectGoogle('GOOGLE_SCOPE_MISSING',fn()=>Connections::accessToken(...[...$args,$id,$other]));
        expectGoogle('GOOGLE_SCOPE_MISSING',fn()=>Connections::bind(...[...$args,$id,$other,'test']));
        expectGoogle('FORBIDDEN',fn()=>Connections::accessToken($db,$f->tenant,$f->user,$f->projects[1],$id,$type));
        $db->prepare('INSERT INTO google_resource_bindings(tenant_id,project_id,connection_id,resource_type,resource_id,display_name,user_id) VALUES(?,?,?,?,?,?,?)')
            ->execute([$f->tenant,$f->projects[0],$id,$type,$type==='GSC'?'sc-domain:example.org':'properties/123','local',$f->user]);
        verifyGoogle((int)Metrics::binding(...[...$args,$type])['connection_id']===$id,'binding');
    }
    $id=(int)$ids['GSC'];
    $db->prepare("UPDATE google_resource_bindings SET connection_id=? WHERE connection_id=?")->execute([$ids['GA4'],$id]);
    expectGoogle('GOOGLE_RESOURCE_NOT_CONNECTED',fn()=>Metrics::binding(...[...$args,'GSC']));
    $db->prepare("UPDATE google_resource_bindings SET connection_id=? WHERE resource_type='GSC' AND project_id=?")->execute([$id,$f->projects[0]]);
    Connections::disconnect(...[...$args,$id]);
    expectGoogle('GOOGLE_CONNECTION_REVOKED',fn()=>Connections::assertCurrent(...[...$args,$id,'GSC']));
    $noRefresh=$tokens['GSC'];
    unset($noRefresh['refresh_token']);
    expectGoogle('GOOGLE_REFRESH_MISSING',fn()=>Connections::save(...[...$args,$noRefresh,$who,'GSC']));
    verifyGoogle(array_column(Connections::bindings(...$args),'resource_type')===['GA4'],'surviving resource');
    Connections::save(...[...$args,$tokens['GSC'],$who,'GSC']);
    Connections::save(...[...$args,$noRefresh,$who,'GSC']);
    verifyGoogle(count(Connections::list(...$args))===2,'reconnect');
    verifyGoogle(Connections::accessToken(...[...$args,(int)$ids['GA4'],'GA4'])===$tokens['GA4']['access_token'],'sibling token');
    // Capture the pre-request state, then change authority on an independent session.
    // Simulate only the provider response. All reads and writes use real MySQL.
    $peer=AIVisiory\Infrastructure\Db::connect();
    verifyGoogle($peer->query('SELECT CONNECTION_ID()')->fetchColumn()!=$db->query('SELECT CONNECTION_ID()')->fetchColumn(),'separate sessions');
    $readConnection=static function(int $key)use($db):array {
        $q=$db->prepare('SELECT access_token_enc,refresh_token_enc,expires_at,consent_source,scopes FROM google_connections WHERE id=?');
        $q->execute([$key]);
        return $q->fetch(PDO::FETCH_ASSOC);
    };
    $finish=new ReflectionMethod(Connections::class,'finishRefresh');
    $snapshot=$readConnection($id);
    $reply=['access_token'=>'late-local-result','refresh_token'=>'late-local-rotation','expires_in'=>3600];
    foreach ($ids as $service=>$connectionId) {
        $stored=$readConnection((int)$connectionId);
        foreach (['access_token','refresh_token'] as $field) {
            $cipher=$stored[$field.'_enc'];
            verifyGoogle($cipher!==$tokens[$service][$field] && OAuth::decrypt($cipher)===$tokens[$service][$field],'encrypted '.$field);
        }
        verifyGoogle(Connections::accessToken($peer,$f->tenant,$f->user,$f->projects[0],(int)$connectionId,$service)
            ===$tokens[$service]['access_token'],'fresh MySQL connection');
    }
    $key=getenv('AIVISIORY_TOKEN_ENCRYPTION_KEY');
    putenv('AIVISIORY_TOKEN_ENCRYPTION_KEY='.base64_encode(random_bytes(32)));
    try { expectGoogle('DECRYPT_FAILED',fn()=>Connections::accessToken(...[...$args,$id,'GSC'])); }
    finally { putenv('AIVISIORY_TOKEN_ENCRYPTION_KEY='.$key); }
    foreach ([['access_token'=>''],['expires_in'=>0],['expires_in'=>-5],['refresh_token'=>'']] as $bad) {
        expectGoogle('GOOGLE_REFRESH_FAILED',fn()=>$finish->invoke(null,...[...$args,$id,'GSC',$snapshot,$bad+$reply]));
        verifyGoogle($snapshot===$readConnection($id),'invalid refresh replaced tokens');
    }
    $late=static fn()=>$finish->invoke(null,...[...$args,$id,'GSC',$snapshot,$reply]);
    $membership=$peer->prepare('UPDATE project_memberships SET revoked_at=? WHERE project_id=? AND user_id=?');
    $membership->execute([gmdate('Y-m-d H:i:s'),$f->projects[0],$f->user]);
    expectGoogle('FORBIDDEN',$late);
    verifyGoogle($snapshot===$readConnection($id),'revoked refresh wrote new credentials');
    $membership->execute([null,$f->projects[0],$f->user]);
    verifyGoogle(!$db->inTransaction(),'refresh leaked transaction');
    $tenantAccess=$peer->prepare('UPDATE tenant_memberships SET revoked_at=? WHERE tenant_id=? AND user_id=?');
    $tenantAccess->execute([gmdate('Y-m-d H:i:s'),$f->tenant,$f->user]);
    expectGoogle('FORBIDDEN',$late);
    verifyGoogle($snapshot===$readConnection($id),'revoked tenant refresh wrote credentials');
    $tenantAccess->execute([null,$f->tenant,$f->user]);
    $archive=$peer->prepare('UPDATE projects SET archived_at=? WHERE tenant_id=? AND id=?');
    $archive->execute([gmdate('Y-m-d H:i:s'),$f->tenant,$f->projects[0]]);
    expectGoogle("FORBIDDEN",$late);
    verifyGoogle($snapshot===$readConnection($id),"archived refresh wrote new credentials");
    foreach (['GSC','GA4'] as $type) {
        $connection=(int)$ids[$type];
        expectGoogle('FORBIDDEN',fn()=>Connections::accessToken(...[...$args,$connection,$type]));
        expectGoogle('FORBIDDEN',fn()=>Connections::assertCurrent(...[...$args,$connection,$type]));
        expectGoogle('FORBIDDEN',fn()=>Connections::save(...[...$args,$tokens[$type],$who,$type]));
        expectGoogle('FORBIDDEN',fn()=>Metrics::binding(...[...$args,$type]));
    }
    // Revocation must remain available even when new analysis is disabled.
    Connections::disconnect(...[...$args,(int)$ids['GA4']]);
    $archive->execute([null,$f->tenant,$f->projects[0]]);
    expectGoogle('GOOGLE_CONNECTION_REVOKED',fn()=>Connections::assertCurrent(...[...$args,(int)$ids['GA4'],'GA4']));
    verifyGoogle(Connections::accessToken(...[...$args,$id,'GSC'])===$tokens['GSC']['access_token'],'restored project');
    $winner=['access_token'=>'winner-local','refresh_token'=>'winner-rotation','expires_in'=>3600];
    verifyGoogle($finish->invoke(null,...[...$args,$id,'GSC',$snapshot,$winner])==='winner-local','refresh winner');
    $updated=$readConnection($id);
    verifyGoogle(OAuth::decrypt($updated['refresh_token_enc'])==='winner-rotation','rotation lost');
    verifyGoogle($late()==='winner-local'&&$updated===$readConnection($id),'late response replaced winner');
    $renewed=["access_token"=>"second-local-result","expires_in"=>3600];
    $finish->invoke(null,...[...$args,$id,"GSC",$updated,$renewed]);
    verifyGoogle($readConnection($id)["refresh_token_enc"]===$updated["refresh_token_enc"],"refresh without rotation");
    verifyGoogle(Connections::accessToken($peer,$f->tenant,$f->user,$f->projects[0],$id,"GSC")===$renewed["access_token"],"refresh not visible after reconnect");
    $renew=new ReflectionMethod(Connections::class,'resolveToken');
    $invalid=static fn(string $secret)=>AIVisiory\Google\GoogleReadFailure::check([
        'ok'=>true,'overflow'=>false,'http_status'=>400,'body'=>'{"error":"invalid_grant"}'
    ],true);
    $expire=$db->prepare("UPDATE google_connections SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE id=?");
    $expire->execute([$id]);
    $current=$readConnection($id);
    $snapshot['expires_at']=$current['expires_at'];
    $attempt=static fn(array $row,callable $provider)=>$renew->invoke(null,...[...$args,$id,'GSC',$row,$provider]);
    expectGoogle('GOOGLE_RECONNECT_REQUIRED',fn()=>$attempt($snapshot,$invalid));
    expectGoogle('GOOGLE_QUOTA',fn()=>$attempt($current,static fn()=>throw new RuntimeException('GOOGLE_QUOTA')));
    verifyGoogle($readConnection($id)===$current,'late rejection or quota erased winner');
    Connections::save(...[...$args,$tokens['GA4'],$who,'GA4']);
    $db->prepare('INSERT INTO google_resource_bindings(tenant_id,project_id,connection_id,resource_type,resource_id,display_name,user_id) VALUES(?,?,?,?,?,?,?)')
        ->execute([$f->tenant,$f->projects[0],$id,'GSC','sc-domain:example.org','local',$f->user]);
    expectGoogle('GOOGLE_RECONNECT_REQUIRED',fn()=>$attempt($current,$invalid));
    $cleared=$readConnection($id);
    verifyGoogle($cleared['access_token_enc']===''&&$cleared['refresh_token_enc']===null,'invalid grant retained secrets');
    verifyGoogle(array_column(Connections::list(...$args),'consent_source')===['GA4'],'invalid grant affected sibling');
    verifyGoogle(Connections::bindings(...$args)===[],'invalid grant retained binding');
    Connections::save(...[...$args,$tokens['GSC'],$who,'GSC']);
    expectGoogle('GOOGLE_RESOURCE_NOT_CONNECTED',fn()=>Metrics::binding(...[...$args,'GSC']));
    verifyGoogle(Connections::accessToken(...[...$args,$id,'GSC'])===$tokens['GSC']['access_token'],'reconnected token');
    foreach (['GA4','GSC'] as $type) {
        $key=(int)$ids[$type];
        $expire->execute([$key]);
        $next=bin2hex(random_bytes(18));
        $calls=0;
        $provider=static function($secret)use(&$calls,$type,$tokens,$next){
            ++$calls;
            verifyGoogle(hash_equals($tokens[$type]['refresh_token'],$secret),'wrong source refreshed');
            return ['access_token'=>$next,'expires_in'=>3600,'scope'=>$tokens[$type]['scope']];
        };
        for ($i=0;$i<2;++$i) {
            $value=$renew->invoke(null,...[...$args,$key,$type,$readConnection($key),$provider]);
            verifyGoogle($value===$next,'unexpected renewed value');
        }
        verifyGoogle($calls===1,'fresh access prompted extra refresh');
        verifyGoogle(Connections::accessToken($peer,$f->tenant,$f->user,$f->projects[0],$key,$type)===$next,'renewal not committed');
    }
    verifyGoogle(!$db->inTransaction(),'success leaked transaction');
    $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$f->projects[0],$f->user]);
    expectGoogle('FORBIDDEN',fn()=>Connections::accessToken(...[...$args,$id,'GSC']));
    echo "PASS independent sources, tabs, scopes, token isolation, bindings, disconnect, reconnect, archive, restore, revoked membership\n";
} finally {
    foreach (['google_resource_bindings','google_connections'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
