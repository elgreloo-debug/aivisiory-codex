<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Seo/ObservationReview.php';
use AIVisiory\Seo\ObservationReview;

function observedCase(bool $after):array
{
    $url='https://example.org/page';
    $date='2026-02-03';
    $time=$date.'T01:00:00Z';
    $period=['start'=>'2026-02-01','end'=>$date,'closed'=>true];
    $b=$after?'x':'y';
    $s=[
        'A33'=>[$url,['url'=>$url,'indexed'=>$after]],
        'G10'=>['x',$b],'G12'=>[['x','y','x'],[$b,'y']],'G25'=>[$after?'I recommend X':'I recommend not buying X'],
        'G26'=>['x',$b],'G29'=>['x',$b],'H03'=>[$after?'Buy X':'Details'],
        'H06'=>['x',$b],'H09'=>[['x','y'],[$b,'y']],
        'H12'=>[422,'missing',hash('sha256','x'),hash('sha256',$b)],
        'H14'=>['x',$b],'H17'=>[$after?'random':'manual',['sales']],
        'H21'=>['x',$b],'H23'=>[$after?['required-login']:['required-login','required-login']],
        'I08'=>['Escape','opener',!$after],'I10'=>[[$b],['x']],
        'I14'=>[['u1','u1'],['a','b'],[$date,$after?'2026-02-02':$date]],
        'I15'=>[['a'=>1,'b'=>$after?2:1]],
        'K13'=>[[['a'],['b',$after?'c':'a']]],
        'N01'=>['x',$b],'N02'=>['x',[$b],'x'],'N03'=>['+380 50 000 00 00',$after?'0500000000':'0500000001','shop','shop'],
        'N07'=>['x',$b,$date],'N09'=>['x',$b],'N13'=>['x',[$b],'en'],'N14'=>[['x','y'],[$b,'y']],
        'O07'=>[['id'=>'x'],['id'=>$b]],'P09'=>[[$after?'transaction':'other'],2],
        'P10'=>[$after?'citation':'other',$date,'demo.example'],'P12'=>[400,$after?5:10],
        'P15'=>[11,$after?10:0,15],'P20'=>['X2','X2',$after?['warranty']:['return']]
    ];
    $records=[];
    foreach($s as $id=>$args)$records[$id]=array_combine(explode(' ',ObservationReview::FIELDS[$id]),$args);
    $records['P12']['currency']='EUR';
    $records['bot']=['agent'=>'OAI-SearchBot','http_status'=>200,'robots'=>"User-agent: *\nDisallow: ".($after?'/other':'/page')];
    $request=['query'=>'X2','region'=>'Lviv','language'=>'uk','device'=>'mobile','date'=>$date];
    $records['search']=['request'=>$request,'description'=>'Updated','result'=>$request+['status_code'=>20000,
        'url'=>$url,'snippet'=>$after?' Updated ':'Earlier','features'=>$after?['carousel','featured_snippet']:[],
        'page_features'=>$after?['product-result']:[]]];
    $records['annual']=['query'=>'X2','market'=>'UA','source'=>'demo','language'=>'uk','series'=>[
        ['year'=>2024,'months'=>array_fill(0,12,100)],['year'=>2025,'months'=>array_fill(0,12,$after?105:95)]]];
    $records['H01']=['audience'=>'shops','problem'=>'slow pages'];
    $records['N08']=['address'=>'1 Main St','hours'=>'9 to 5'];
    $records['H15']=['deadline'=>'14 days','exceptions'=>'except software'];
    $layout=['top'=>20,'bottom'=>$after?500:900,'scroll'=>0,'right'=>$after?300:340,'width'=>320,'height'=>800,
        'height_after'=>800,'width_after'=>320,'scroll_after'=>0,'y'=>100,'y_after'=>$after?95:120,
        'actions'=>true,'content_width'=>$after?320:350,'labels'=>['home',$after?'menu':' ']];
    $traffic=['channel'=>$after?'Referral':'Paid Search','rows'=>[
        ['source'=>'chatgpt.com','medium'=>'referral','sessions'=>$after?12:5],
        ['source'=>'chatgpt.com.invalid','medium'=>'referral','sessions'=>100],
        ['source'=>'chatgpt.com','medium'=>'cpc','sessions'=>50]]];
    $events=$period+['consent'=>true,'type'=>'scroll','button'=>'buy','events'=>[]];
    $event=static fn($id,$name,$extras)=>compact('id','name')+['time'=>$time,'url'=>$url]+$extras;
    $events['events'][]=$event('1','impression',['button'=>'buy','impression'=>'a']);
    $events['events'][]=$event('2','form_start',['attempt'=>'a']);
    $events['events'][]=$event('3','scroll',['visit'=>'v','depth'=>60]);
    if($after){
        $events['events'][]=$event('4','form_complete',['attempt'=>'a']);
        $events['events'][]=$event('5','click',['button'=>'buy','impression'=>'a']);
        $events['events'][]=$event('6','sign_up',[]);
        $events['events'][]=$event('7','scroll',['visit'=>'v','depth'=>75]);
    }else $events['events'][]=$event('8','form_reject',['attempt'=>'a']);
    $events['events'][]=end($events['events']);
    $group=$period+['cohort'=>'test','device'=>'mobile','criterion'=>'10s','views'=>20,'visits'=>20,'carts'=>10,
        'checkouts'=>$after?8:5,'purchases'=>$after?6:2,'engaged'=>$after?15:5,'leads'=>10,'pending'=>2,'qualified'=>$after?6:2];
    $order=['id'=>'a','currency'=>'EUR','paid'=>6000,'refunded'=>1000,'costs'=>[4000,500],'complete_costs'=>true,
        'touches'=>['search','direct'],'date'=>$date];
    $sales=$period+['currency'=>'EUR','model'=>'linear','orders'=>[$order,$order],
        'quote'=>['total'=>$after?6000:5000,'parts'=>[5000,1000],'currency'=>'EUR']];
    if($after)$sales['orders'][]=['id'=>'b','paid'=>8000]+$order;
    $records['visits']=compact('layout','traffic','events','group','sales');
    $answers=['brand'=>'TestCo','language'=>'en','constraints'=>['in stock','10 EUR'],'price'=>'10 EUR','stock'=>'in stock',
        'source'=>['text'=>$after?'TestCo load test X2 battery':'TestCo X2','primary'=>true,'maker'=>'TestCo',
            'method'=>'load test','required'=>['X2','battery']]];
    foreach(['overview','ai_mode','chatgpt','perplexity','copilot'] as $engine){
        $answers['responses'][]=compact('engine','date')+['model'=>'demo','question'=>'X2 stock?','state'=>'completed',
            'answer'=>$after?'TestCo in stock 10 EUR':'TestCompany 10 EUR','links'=>[$after?$url:'https://other.example/']];
    }
    $one=['id'=>'a','date'=>$date,'state'=>'completed','question'=>'a','answer'=>'x','links'=>['https://other.example/','https://other.example/2']];
    $answers['sample']=$period+['engine'=>'chatgpt','model'=>'demo','plan'=>['a','b'],'competitor'=>'https://other.example/',
        'results'=>[$one,['id'=>'b','question'=>$after?'b':'a','answer'=>$after?'y':'','links'=>[]]+$one,['id'=>'c','state'=>'timeout']+$one]];
    $records['answers']=$answers;
    $html='<main>'.($after?'Shops fix slow pages. 1 Main St. 9 to 5. 14 days except software.':'Shops only. <nav>1 Main St 9 to 5</nav>').'</main>';
    $observed=compact('url','records')+['observed_at'=>$time,'origin'=>'demo'];
    return compact('url','html')+['http_evidence'=>['status'=>200,'observed_at'=>$time,'headers'=>[]],
        'page_capture'=>compact('url')+['content_review'=>compact('observed')]];
}

function observedExpected(bool $after):array
{
    $flips='A33 G10 G25 G26 G29 H03 H06 H09 H12 H14 H17 H21 I08 I10 I14 N01 N02 N03 N07 N09 N13 N14 O07 P10 P15 G02 K10 K11 K12 P17 H01 N08 H15 H04 I16 H07 G03 K14 G04 G05 G24 G08 G13 G06 G07 G11 G17';
    $expected=array_fill_keys(explode(' ',$flips),$after);
    foreach(['H23','P20','P18'] as $key)$expected[$key]=!$after;
    $pairs=[
        'G12'=>[1,0],'I15'=>[null,['a','b']],'K13'=>[null,[1,2]],'P09'=>[0,50],'P12'=>[40,20],
        'O04'=>[true,true],'K17'=>[-60,60],'I09'=>[20,-5],'I18'=>[1,0],'O10'=>['paid','referral'],
        'G19'=>[5,12],'O12'=>[1,2],'O09'=>[0,1],'I12'=>[0,1],'I13'=>[0,100],'I17'=>[1,0],'H22'=>[1,0],
        'H19'=>[[10,5,3],[10,2,2]],'H29'=>[50,20],'P19'=>[3,2],'H08'=>[10,30],'I11'=>[25,75],
        'H30'=>[25,75],'H24'=>[1,2],'O08'=>[5000,12000],'H28'=>[5000,6000],'H32'=>[500,3000],
        'O06'=>[false,false],'G22'=>[50,100],'G23'=>[100,50],'G28'=>[50,100]
    ];
    foreach($pairs as $id=>$pair)$expected[$id]=$pair[(int)$after];
    return $expected;
}
