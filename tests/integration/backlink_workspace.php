<?php
declare(strict_types=1);
// Only a disposable MySQL fixture and the two loopback test processes.
if (PHP_SAPI !== 'cli' || getenv('AIVISIORY_ENV') !== 'test' || getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES') exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Text.php';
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
    require_once __DIR__.'/../backlink_chain.php';
    $ids=[];
    $mobile=static function(bool $enabled)use($post,$engine):void{
        if($engine==="firefox"){$post("/window/rect",["width"=>$enabled?500:1280,"height"=>844]);return;}
        $post('/goog/cdp/execute',['cmd'=>$enabled?'Emulation.setDeviceMetricsOverride':'Emulation.clearDeviceMetricsOverride',
            'params'=>$enabled?['width'=>390,'height'=>844,'deviceScaleFactor'=>2,'mobile'=>true]:(object)[]]);
    };
    $checkWidth=static function(string $case)use($js,$engine):void{
        $bounds=$js('const el=document.getElementById("service-content");return [innerWidth,document.documentElement.scrollWidth,el.clientWidth,el.scrollWidth]');
        $expected=$engine==="chrome"?390:500;
        checkPage($bounds[0]===$expected&&$bounds[1]<=$expected+1&&$bounds[2]>0&&$bounds[3]<=$bounds[2]+1,$case.' overflow '.json_encode($bounds));
    };
    foreach(['en'=>'Matching topics','ru'=>'Темы совпадают','ua'=>'Теми збігаються'] as $lang=>$label)
    foreach(['mixed','unknown','corrected','changed','partialHistory','again','flags','reviewed','patternHit','patternFixed','patternUnknown','press','pressFixed','pressUnknown','combined','resolved','sampled'] as $name){
        $case=(linkCases()+historyCases()+qualityCases()+patternCases()+publicationCases()+chainCases())[$name];
        $before=$reports();
        $narrow=isset(chainCases()[$name]);
        if(isset(chainCases()[$name]))$mobile(true);
        $url=BASE.'/analysis-workspace?project_id='.$f->projects[0].'&lang='.$lang;
        $post('/url',['url'=>$url]);
        if($name==='combined'){
            // Exercise both other consumers of the shared save handler with a stale form.
            // Only local synthetic DOM selections. The endpoint rejects before looking up URLs.
            $js(<<<'JS'
const orig=window.fetch.bind(window);
window.stale=[];
window.fetch=async(url,opts)=>{
    if(opts?.method!=="POST"||!String(url).includes("local-reports"))return orig(url,opts);
    const response=await orig(url,{...opts,body:JSON.stringify({...JSON.parse(opts.body),csrf:""})});
    stale.push(response.status);
    return response;
};
document.querySelectorAll('details').forEach(el=>el.open=true);
for(const id of [1,2]){
    document.querySelector('#selected-url-id').value=id;
    document.querySelector('#set-add-page').click();
}
document.querySelector('#analyze-save').disabled=false;
for(const area of document.querySelectorAll('#analysis-html,#page-set-inputs textarea'))area.value='<p>Keep me</p>';
JS);
            foreach(['analyze-save'=>'workflow-message','set-run'=>'set-message'] as $btn=>$msg){
                $js('const b=document.getElementById(arguments[0]);b.focus();b.form.dispatchEvent(new Event("submit",{bubbles:true,cancelable:true}));',$btn);
                until(fn()=>$js('return !document.getElementById(arguments[0]).disabled && document.getElementById(arguments[1]).getAttribute("role")==="alert"',$btn,$msg));
                $ui=$js('const msg=document.getElementById(arguments[0]);return [msg.textContent,document.activeElement===msg,stale,Array.from(document.querySelectorAll("#analysis-html,#page-set-inputs textarea"),el=>el.value)]',$msg);
                $prefix=['en'=>'This form has expired.','ru'=>'Форма устарела.','ua'=>'Форма застаріла.'][$lang];
                checkPage(str_starts_with($ui[0],$prefix)&&$ui[1]&&$ui[2]===($btn==='set-run'?[403,403]:[403])&&$ui[3]===array_fill(0,3,'<p>Keep me</p>'),"$lang $btn ".json_encode($ui));
            }
            $post('/url',['url'=>$url]);
        }
        $click('#service-workbench > details > summary');
        $click('#service-data-label');
        $js('const select=document.getElementById("service-select"); select.value="backlinks";select.dispatchEvent(new Event("change",{bubbles:true}))');
        $enter=static fn(string $s)=>$js('const e=document.getElementById("service-data"); e.value=arguments[0];e.dispatchEvent(new Event("input",{bubbles:true}))',$s);
        if($name==='combined'){
            $enter(json_encode(['sampled'=>'false']+$case[0],JSON_THROW_ON_ERROR));
            $click('#service-run');
            until(fn()=>$js('return document.getElementById("service-message").getAttribute("role")==="alert" && document.getElementById("service-form").getAttribute("aria-busy")!=="true"'));
            checkPage($reports()===$before,'invalid sampled string saved');
        }
        $enter(json_encode($case[0],JSON_THROW_ON_ERROR));
        if($name==='resolved'){
            $js('const field=document.getElementById("service-field-complete");field.value="true";field.dispatchEvent(new Event("change",{bubbles:true}))');
        }
        if($name==='combined'){
            // Send two real rejected requests to the disposable server. Then test proxy responses.
            $js(<<<'JS'
const send=window.fetch.bind(window);
window.refusals=[];
window.fetch=async (url,opts)=>{
    if(opts?.method!=="POST" || !String(url).includes("local-reports"))return send(url,opts);
    let response;
    switch(refusals.length){
        case 0: response=await send(url,{...opts,credentials:"omit"});break;
        case 1: response=await send(url,{...opts,body:JSON.stringify({...JSON.parse(opts.body),csrf:""})});break;
        case 2: response=new Response("expired",{status:401});break;
        case 3: response=new Response("denied",{status:403});break;
        case 4: response=new Response("slow down",{status:429});break;
        default:return send(url,opts);
    }
    refusals.push(response.status);
    return response;
};
JS);
            $labels=\AIVisiory\ServiceWorkbench\Text::errors($lang==='ua'?'uk':$lang);
            $expired=['en'=>'This form has expired.','ru'=>'Форма устарела.','ua'=>'Форма застаріла.'];
            $expected=[$labels['unauthenticated'],$expired[$lang],$labels['unauthenticated'],$labels['forbidden'],$labels['rate_limit']];
            foreach($expected as $i=>$label){
                $click('#service-run');
                until(fn()=>$js('return refusals.length===arguments[0] && !document.querySelector("#service-run").disabled',$i+1));
                $state=$js('const m=document.querySelector("#service-message");return [refusals.at(-1),m.textContent,m.getAttribute("role"),m===document.activeElement,document.querySelector("#service-data").value]');
                checkPage($state[0]===[401,403,401,403,429][$i]&&str_starts_with($state[1],$label)&&$state[2]==='alert'&&$state[3],"$lang refusal $i ".json_encode(array_slice($state,0,4)));
                checkPage($reports()===$before && $state[4]===json_encode($case[0],JSON_THROW_ON_ERROR),"$lang rejected submission changed data");
            }
        }
        if($name==='resolved'){
            // Lose one request before sending and one response after a real commit.
            $js(<<<'JS'
const realFetch=window.fetch.bind(window);
window.attempts=[];
window.fetch=async (url,opts)=>{
    if(opts?.method!=="POST" || !String(url).includes("local-reports"))return realFetch(url,opts);
    attempts.push(JSON.parse(opts.body).request_key);
    if(attempts.length===1)throw new TypeError("Test disconnect");
    if(attempts.length===2)return new Response("unavailable",{status:503});
    if(attempts.length===3)return new Response("{}",{status:200});
    const response=await realFetch(url,opts);
    if(attempts.length===4){
        window.committed=(await response.json()).report_id;
        throw new TypeError("Test lost reply");
    }
    return response;
};
JS);
            foreach([1,2,3,4] as $attempt){
                $click('#service-run');
                until(fn()=>$js('return attempts.length===arguments[0] && !!document.querySelector("#service-message[role=alert]") && !document.getElementById("service-run").disabled',$attempt));
                checkPage($reports()===$before+($attempt===4?1:0),"$lang unexpected writes");
                checkPage($js('return document.getElementById("service-data").value')===json_encode($case[0],JSON_THROW_ON_ERROR),"$lang input lost");
            }
        }
        $click('#service-run');
        until(fn()=>$js('return !document.getElementById("service-permalink").hidden && document.getElementById("service-form").getAttribute("aria-busy")==="false"'));
        $link=$js('return document.getElementById("service-permalink").href');
        checkPage(str_starts_with($link,BASE.'/analysis-workspace?'),'unexpected report link');
        if($narrow)$checkWidth("$lang $name live");
        parse_str(parse_url($link,PHP_URL_QUERY),$query);
        $id=(int)$query['service_report_id'];
        checkPage($id>0 && !isset($ids[$id]) && $reports()===$before+1,'expected exactly one new report');
        $ids[$id]=true;
        if($name==="resolved")checkPage($js('return attempts.length===5 && new Set(attempts).size===1 && Number(window.committed)===arguments[0]',$id),"$lang replay mismatch");
        foreach(['live','saved'] as $stage){
            if($stage==='saved')$post('/url',['url'=>$link]);
            $text=$js('return document.getElementById("service-content").textContent');
            if($narrow&&$stage==="saved"){
                $js('document.querySelector("#service-workbench > details").open=true');
                $checkWidth("$lang $name saved");
            }
            if(isset(chainCases()[$name])){
                checkChainText($text,$case[1],$lang);
            }elseif(isset(publicationCases()[$name])){
                foreach(publicationLabels($lang) as $i=>$metric){
                    $n=$case[1][$i];
                    $id='F'.(10+$i);
                    checkPage(str_contains($text,' · '.$id)&&($n===null?!str_contains($text,$metric.': 0'):str_contains($text,$metric.': '.$n)),"$lang $name $stage $id");
                }
            }elseif(isset(patternCases()[$name])){
                $t=patternLabels($lang);
                foreach(["F09","F15"] as $i=>$id){
                    $n=$case[3+$i];
                    checkPage(str_contains($text," · ".$id)&&($n===null?!str_contains($text,$t[$i].":"):str_contains($text,$t[$i].": ".$n)),"$lang $stage $name $id");
                }
            }elseif(isset(qualityCases()[$name])){
                $review=['en'=>'Pairs to review','ru'=>'Пар для проверки','ua'=>'Пар для перевірки'][$lang];
                checkPage(str_contains($text,' · F04')&&str_contains($text,$review.': '.$case[1][0]),"$lang $stage quality");
            }elseif(isset(historyCases()[$name])){
                foreach(['F06','F07','F08'] as $code)checkPage(str_contains($text,' · '.$code),"$lang $name $stage missing $code");
                $lost=['en'=>'Missing from export','ru'=>'Исчезло из выгрузки','ua'=>'Зникло з вибірки'][$lang];
                if($case[1]!==null)checkPage(str_contains($text,$lost.': '.$case[1]),"$lang $stage lost");
            }else checkPage(str_contains($text,' · F03')&&str_contains($text,$label.': '.$case[2]),"$lang $name $stage missing topic result");
        }
        if(isset(chainCases()[$name]))$mobile(false);
    }
    echo "PASS $engine EN RU UA session, stale form in service, page and set, proxy 401/403/429, focus, preserved input and zero writes\n";
    $result="PASS Backlinks 51 $engine reports, EN RU UA, live and reopened".($engine==="chrome"?", 9 at 390 px":", 9 at 500 px").", offline, HTTP 503, incomplete success and lost response replay"."\n";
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
