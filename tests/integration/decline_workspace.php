<?php
declare(strict_types=1);
// Only a disposable MySQL fixture and the two loopback test processes.
if (PHP_SAPI !== 'cli' || getenv('AIVISIORY_ENV') !== 'test' || getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES') exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;

const BASE = 'http://127.0.0.1:8123/aivisiory';
function driver(string $path, ?array $body = null, string $method = 'POST'): mixed {
    $ch=curl_init('http://127.0.0.1:9515'.$path);
    curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_PROXY=>'', CURLOPT_TIMEOUT=>($path==='/session'?60:15),CURLOPT_CONNECTTIMEOUT=>2,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json']]);
    if ($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode((object)$body,JSON_THROW_ON_ERROR));
    $response=curl_exec($ch);
    if ($response===false) throw new RuntimeException('WebDriver unavailable '.$path.' '.curl_error($ch));
    $value=json_decode($response,true,512,JSON_THROW_ON_ERROR)['value'];
    if (is_array($value) && isset($value['error'])) throw new RuntimeException($path.' '.$value['error'].' '.substr($value['message'],0,170));
    return $value;
}
function checkPage(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function until(callable $read): void {
    $deadline=microtime(true)+8;
    do {
        if ($read()) return;
        usleep(100000);
    } while(microtime(true)<$deadline);
    throw new RuntimeException('Expected workspace state not reached');
}
$f=new LargeDatasetFixture();
$session=null;
try {
    session_start(Security::sessionOptions(false));
    $sid=session_id();
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'credentials_version'=>1,
        'authenticated_at'=>time(),'last_seen_at'=>time(),'csrf'=>bin2hex(random_bytes(32))];
    session_write_close();
    $count=$f->db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=? AND project_id=?');
    $reports=static function()use($count,$f):int{
        $count->execute([$f->tenant,$f->projects[0]]);
        return (int)$count->fetchColumn();
    };
    $engine=getenv('WORKSPACE_BROWSER')?:'chrome';
    $cap=match($engine){
        'chrome'=>['browserName'=>'chrome','goog:chromeOptions'=>['args'=>['--headless=new','--disable-background-networking','--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1']]],
        'firefox'=>['browserName'=>'firefox','moz:firefoxOptions'=>['args'=>['-headless']]],
        default=>throw new InvalidArgumentException('Unknown test browser'),
    };
    $session='/session/'.driver('/session',['capabilities'=>['alwaysMatch'=>$cap]])['sessionId'];
    $post=static fn(string $path,array $args)=>driver($session.$path,$args);
    $js=static fn(string $script,...$args)=>$post('/execute/sync',compact('script','args'));
    $click=static function(string $selector)use($post):void{
        $element=$post('/element',['using'=>'css selector','value'=>$selector]);
        $post('/element/'.reset($element).'/click',[]);
    };
    $post('/url',['url'=>BASE.'/assets/js/service-workbench.js']);
    $post('/cookie',['cookie'=>['name'=>session_name(),'value'=>$sid,'path'=>'/','httpOnly'=>true]]);
    $upload=static function(string $ext,string $contents)use($post):void{
        $file=sys_get_temp_dir().'/decline-'.bin2hex(random_bytes(12)).'.'.$ext;
        try {
            file_put_contents($file,$contents);
            $element=$post('/element',['using'=>'css selector','value'=>'#service-data-file']);
            $post('/element/'.reset($element).'/value',['text'=>$file,'value'=>str_split($file)]);
            until(static function()use($post){
                return $post('/execute/sync',['script'=>'return !document.getElementById("service-run").disabled','args'=>[]]);
            });
        }finally{if(is_file($file))unlink($file);}
    };
    $saved=$f->db->prepare('SELECT source,report_json FROM service_runs WHERE tenant_id=? AND project_id=? AND id=?');
    $ids=[];
    $widths=$engine==='chrome'?[390,1280]:[500,1280];
    foreach ($widths as $width) foreach (['en','ru','ua'] as $lang) foreach ([0,1] as $daily)
    foreach (['manual','lost-response','no-alert'] as $scenario) {
        fwrite(STDERR,"Testing $engine $lang width=$width daily=$daily $scenario\n");
        if($engine==='chrome'){
            $post('/goog/cdp/execute',['cmd'=>'Emulation.setDeviceMetricsOverride',
                'params'=>['width'=>$width,'height'=>844,'deviceScaleFactor'=>1,'mobile'=>$width===390]]);
        }else{
            $post('/window/rect',['width'=>$width,'height'=>940]);
        }
        $url=BASE.'/analysis-workspace?project_id='.$f->projects[0].'&lang='.$lang;
        $post('/url',['url'=>$url]);
        checkPage($js('return innerWidth')===$width,'viewport mismatch');
        $click('#service-workbench > details > summary');
        $click('#service-data-label');
        $js('const select=document.getElementById("service-select"); select.value="decline_detection";select.dispatchEvent(new Event("change",{bubbles:true}))');
        if ($daily) $js('const b=document.getElementById("service-input-branch"); b.value="1";b.dispatchEvent(new Event("change",{bubbles:true}))');
        $enter=static fn(string $s)=>$js('const e=document.getElementById("service-data"); e.value=arguments[0];e.dispatchEvent(new Event("input",{bubbles:true}))',$s);
        $before=$reports();
        $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
        if ($daily) $data['content_context']=['page_url'=>'https://large.example/a','metric'=>'clicks','unit'=>'count',
            'timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
        $alert=static fn()=>$js('const e=document.getElementById("service-message");return e.getAttribute("role")==="alert" && !!e.textContent');
        $checkErrorFocus=static function(string $target)use($js):void{
            checkPage($js(<<<'JS'
const field=document.activeElement;
return field.id===arguments[0] && field.getAttribute("aria-invalid")==="true"
    && (field.getAttribute("aria-describedby")||"").split(/\s+/).includes("service-message");
JS,$target),'missing error focus or accessible description for '.$target);
        };
        if($scenario==='manual'){
            $enter(json_encode($data,JSON_THROW_ON_ERROR));
            $enter('{');
            $click('#service-run');
            checkPage($alert() && $reports()===$before,'invalid JSON accepted or no error');
            $checkErrorFocus('service-data');
            $enter(json_encode($data,JSON_THROW_ON_ERROR));
        }else{
            $upload('json','{"history":[]}');
            checkPage($alert() && $reports()===$before,'empty history not rejected');
            $checkErrorFocus('service-data-file');
            $upload('json','{');
            checkPage($alert() && $reports()===$before,'malformed file not rejected');
            $checkErrorFocus('service-data-file');
            if($scenario==='no-alert')$data['history'][1]['value']=81;
            if (!$daily && $scenario==='lost-response'){
                $upload('csv',"date,value\n2026-01-01,100\n2026-01-02,80\n");
            }else{
                $upload('json',json_encode($data,JSON_THROW_ON_ERROR));
            }
            $preview=$js('return document.getElementById("service-data").value');
            checkPage(!$alert() && json_decode($preview,true,512,JSON_THROW_ON_ERROR)==$data,'file preview mismatch');
            if($scenario==='lost-response'){
                // Inject transport failures only for this page. The second POST really commits.
                $js(<<<'JS'
const realFetch=window.fetch.bind(window);
window.attempts=[];
window.fetch=async (url,opts)=>{
    if(opts?.method!=="POST" || !String(url).includes("local-reports"))return realFetch(url,opts);
    attempts.push(JSON.parse(opts.body).request_key);
    if(attempts.length===1)throw new TypeError("Simulated disconnect before send");
    const response=await realFetch(url,opts);
    if(attempts.length===2){
        window.committed=(await response.json()).report_id;
        throw new TypeError("Simulated lost reply");
    }
    return response;
};
JS);
                foreach([1,2] as $attempt){
                    $click('#service-run');
                    until(fn()=>$alert() && $js('return attempts.length===arguments[0] && !document.getElementById("service-run").disabled',$attempt));
                    checkPage($reports()===$before+$attempt-1,'unexpected writes during disconnect');
                    checkPage($js('return document.getElementById("service-data").value')===$preview,'retry lost input');
                }
            }
        }
        checkPage($js('return !document.querySelector("#service-form [aria-invalid=true]")'),'stale field error after correction');
        if($scenario==='manual'){
            $button=$post('/element',['using'=>'css selector','value'=>'#service-run']);
            $post('/element/'.reset($button).'/value',['text'=>"\u{E007}",'value'=>["\u{E007}"]]);
        }else{
            $click('#service-run');
        }
        until(fn()=>$js('return !document.getElementById("service-permalink").hidden && document.getElementById("service-form").getAttribute("aria-busy")==="false"'));
        $link=$js('return document.getElementById("service-permalink").href');
        checkPage(str_starts_with($link,BASE.'/analysis-workspace?'),'unexpected report link');
        parse_str(parse_url($link,PHP_URL_QUERY),$query);
        $id=(int)$query['service_report_id'];
        checkPage($id>0 && !isset($ids[$id]) && $reports()===$before+1,'expected exactly one new report');
        $ids[$id]=true;
        if($scenario==='lost-response'){
            checkPage($js('return attempts.length===3 && !!attempts[0] && new Set(attempts).size===1 && Number(window.committed)===arguments[0]',$id),'lost reply created a different report');
        }
        $saved->execute([$f->tenant,$f->projects[0],$id]);
        $row=$saved->fetch(PDO::FETCH_ASSOC);
        checkPage($row['source']===($scenario==='manual'?'USER_SUPPLIED_DATA':'USER_IMPORTED'),'incorrect provenance');
        $report=json_decode($row['report_json'],true,512,JSON_THROW_ON_ERROR);
        $signals=$scenario==='no-alert'?0:1;
        checkPage($report['metrics']['alerts']===$signals && count($report['recommendations'])===$signals,'incorrect saved signals');
        checkPage(isset($report['detail']['content_context'])===(bool)$daily,'wrong analysis mode');
        foreach (['live','reopened'] as $stage) {
            if ($stage==='reopened') $post('/url',['url'=>$link]);
            $text=$js('return document.getElementById("service-content").textContent');
            checkPage(trim($text)!=='' && $js('return document.querySelectorAll("#service-content .decline-observations tbody tr").length')===$signals,"$stage observation count");
            if($signals)foreach (['2026-01-01','2026-01-02','100','80','-20'] as $token)
                checkPage(str_contains($text,$token),"$stage missing $token");
            checkPage($js('return !document.getElementById("service-pdf").hidden'),'PDF link absent');
            checkPage($js('return document.documentElement.scrollWidth<=innerWidth+1'),"$stage page overflows");
        }
        checkPage($reports()===$before+1,'reopening wrote another report');
    }
    $result=json_encode(['status'=>'PASS','profiles'=>count($ids),'engine'=>$engine,'widths'=>$widths,'scope'=>'manual, imports, empty and malformed files, simulated disconnect and lost reply, no-alert, save and reopen']).PHP_EOL;
} catch (Throwable $e) {
    if (isset($js)) {
        try {fwrite(STDERR,json_encode($js('return [location.pathname,innerWidth,document.documentElement.scrollWidth,document.activeElement.id,Array.from(document.querySelectorAll("#service-form :invalid")).map(e=>e.id),document.getElementById("service-message")?.textContent?.slice(0,100)]')).PHP_EOL);} catch (Throwable) {}
    }
    throw $e;
} finally {
    if ($session) {try {driver($session,null,'DELETE');} catch (Throwable) {}}
    if (isset($sid)) {session_id($sid);session_start(Security::sessionOptions(false));session_destroy();}
    $f->db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
echo $result;
