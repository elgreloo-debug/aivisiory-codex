<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/support/ContentReviewCases.php';
use AIVisiory\ServiceWorkbench\Executor;

$n=0;
$expect=static function($actual,$expected,string $name)use(&$n){
    if($actual!==$expected)throw new RuntimeException($name.json_encode([$actual,$expected]));
    ++$n;
};
$run=static function($d,$lang='en'){
    $r=Executor::run('page_seo',$d,1,$lang,['url'=>'https://example.org/page']);
    return array_column($r['checks'],null,'code');
};
$value=static fn($d,$key)=>$run($d)[$key]['evidence']['value'];
$reject=static function($d)use(&$n,$run){
    try{$run($d);}catch(InvalidArgumentException){++$n;return;}
    throw new RuntimeException('Invalid input accepted');
};
foreach(['ru','ua','en'] as $lang)foreach([false,true] as $after){
    $r=$run(contentReviewCase($after),$lang);
    foreach(['P04'=>$after?100.0:50.0,'B08'=>$after,'P06'=>$after?[]:['x2 fit'],
        'P08'=>!$after,'P11'=>!$after,'P13'=>$after?[]:['battery']] as $id=>$v){
        $expect($r[$id]['evidence']['value'],$v,$id);
        $expect($r[$id]['status'],$after?'OBSERVED':'NEEDS_REVIEW',$id);
        $expect(str_starts_with($r[$id]['recommendation'],$id.' · '),true,$id);
    }
}
$case=contentReviewCase();
$d=$case;
$d['html']='<main>Ёмкость ёмкость батарея батарея_2 <span hidden>ток</span><script>цена</script><aside>акция</aside></main>';
$d['page_capture']['content_review']['keywords']=['ЁМКОСТЬ','ёмкость','батарея','ток','цена','акция','ея','токен','батар','2','ёмк'];
$expect($value($d,'P04'),20.0,'unicode words');
$d['page_capture']['content_review']['attributes']=['Ёмкость','ток'];
$expect($value($d,'B08'),false,'attributes');
$d['html'].='<main>ток</main>';
$expect($value($d,'B08'),null,'ambiguous body');
foreach([[],[''],[false],array_fill(0,101,'x')] as $terms){
    $d=$case;$d['page_capture']['content_review']['keywords']=$terms;$reject($d);
}
foreach(['market'=>'US','language'=>'uk','url'=>'https://www.one.example/other'] as $key=>$v){
    $d=$case;$d['page_capture']['content_review']['comparison']['rivals'][1][$key]=$v;
    $expect($value($d,'P06'),null,'incompatible rival');
}
$d=$case;array_pop($d['page_capture']['content_review']['comparison']['rivals']);
$expect($value($d,'P06'),null,'one rival');
$d=$case;$d['page_capture']['content_review']['comparison']['own']['url']='https://example.org/b';$reject($d);
$d=$case;$d['page_capture']['content_review']['graph']['complete']=false;
$expect($value($d,'P08'),null,'partial');
$d=$case;$d['page_capture']['content_review']['graph']['pages'][0]['links']=[$d['url'],'https://outside.example/'];
$expect($value($d,'P08'),true,'self and external');
$d['page_capture']['content_review']['graph']['pages'][0]['links'][]='https://example.org/unseen';
$expect($value($d,'P08'),null,'incomplete inventory');
$d=$case;unset($d['page_capture']['content_review']['graph']['pages'][1]['links']);
$expect($value($d,'P08'),null,'missing links');
$d=$case;$d['page_capture']['content_review']['graph']['pages'][1]['topic']='other';
$expect($value($d,'P13'),[],'unrelated');
$d=contentReviewCase(true);$d['page_capture']['content_review']['graph']['pages'][1]['hub']=true;
$r=$run($d)['P13'];
$expect($r['evidence']['multiple_hubs'],['battery'],'multiple');
$expect($r['status'],'NEEDS_REVIEW','conflict');
foreach(['https://example.org/page','https://another.example/'] as $url){
    $d=$case;$d['page_capture']['content_review']['graph']['pages'][1]['url']=$url;$reject($d);
}
$d=$case;unset($d['http_evidence']);
$expect($value($d,'P11'),null,'missing HTTP');
$d=$case;$d['http_evidence']['status']=404;
$expect($value($d,'P11'),null,'not available');
$d=$case;$d['html']='<html><head><title></title></head><body>text</body></html>';
$expect($value($d,'P11'),false,'empty title');
$d['http_evidence']['headers']=['x-robots-tag'=>'noindex'];
$expect($value($d,'P11'),true,'header');
$d=$case;unset($d['page_capture']['content_review']);
$expect(isset($run($d)['P04']),false,'legacy');
foreach(['en','ru','ua'] as $lang)foreach([false,true] as $after){
    $rows=$run(contentReviewCase($after),$lang);
    foreach(['B21'=>$after,'B28'=>$after?true:null,'B29'=>$after?2:0,'B32'=>$after,'J09'=>$after?[]:['x2 fit'],
        'J12'=>$after?[1,1]:[0,1],'B07'=>$after?'transactional':'informational','J01'=>!$after,'J02'=>false,
        'J03'=>$after,'J04'=>false,'J05'=>$after] as $id=>$v){
        $expect($rows[$id]['evidence']['value'],$v,$id);
        $expect(str_starts_with($rows[$id]['recommendation'],$id.' · '),true,$id);
    }
}
foreach([
    ['en','Compare X2 and X3','commercial',false],
    ['en','Acme customer login','navigational',false],
    ['en','Buy or compare',null,false],
    ['en','Login software comparison',null,false],
    ['en','Repair near Lviv',null,true],
    ['ru','не купить рядом',null,null],
    ['uk','Як виміряти отвір','informational',false],
    ['ua','замовити поруч','transactional',true],
    ['ru','обзор X2','commercial',false],
    ['ru','войти в личный кабинет','navigational',false],
    ['en','preorder nearest',null,false],
] as [$language,$query,$expected,$local]){
    $d=$case;$d['page_capture']['content_review']['intent']=compact('language','query');
    $expect($value($d,'B07'),$expected,$query);
    $expect($value($d,'J05'),$local,$query);
    foreach(['informational','commercial','transactional','navigational'] as $i=>$name)
        $expect($value($d,'J0'.($i+1)),$expected===null?null:$expected===$name,$query);
}
$d=contentReviewCase(true);
$d['html']='<nav>X2 battery life 3 hours</nav><main>X20 Cell Cell <section hidden><h1>X2</h1></section><h2>Test</h2></main>';
$expect($value($d,'B21'),false,'model boundary');
$expect($value($d,'B29'),1,'unique');
$expect($value($d,'J12'),[0,1],'hidden');
$d['html']='<main><footer>X2 battery life 8 hours</footer></main>';
$expect($value($d,'B32'),false,'nested footer');
$d['html']='<div hidden><main>X2 battery life 8 hours</main></div>';
$expect($value($d,'B21'),false,'hidden ancestor');
$d['html']='<main>X2 battery life 5 days. X3 10 hours.</main>';
$expect($value($d,'B32'),false,'separate');
$d['html'].='<main>duplicate</main>';
$expect($value($d,'B29'),null,'duplicate main');
$d['page_capture']['content_review']['graph']['pages'][2]['links']=[];
$expect($value($d,'B28'),false,'one-way');
$d['page_capture']['content_review']['graph']['pages'][2]['hub']=true;
$expect($value($d,'B28'),null,'two hubs');
$d['page_capture']['content_review']['topic_map']['own']['language']='ru';
$expect($value($d,'J09'),null,'different languages');
foreach(['entities'=>[],'intent'=>['query'=>'test','language'=>'zz'],'structure'=>0,'answer'=>[]] as $key=>$invalid){
    $d=$case;$d['page_capture']['content_review'][$key]=$invalid;$reject($d);
}
foreach([false,true] as $after){
    $rows=$run(contentReviewCase($after));
    $expected=['B24'=>$after,'J06'=>$after?2:1,'J10'=>$after?4:null,'J14'=>$after,'J16'=>$after,'J17'=>$after,'J11'=>$after,
        'O03'=>$after?95.0:50.0,'C10'=>$after?60000:-10000,'C14'=>$after,'C17'=>$after?1800:3700,'C18'=>$after?2100:3000,
        'C21'=>$after?0.0:70.0,'B09'=>!$after,'D21'=>$after?20.0:0.0,'P16'=>!$after];
    foreach(explode(' ','B23 B30 B31 D01 D02 D03 D04 D10 D11 D13 D14 D15 D16 D17 D19 D20') as $id)$expected[$id]=$after;
    foreach($expected as $id=>$v)$expect($rows[$id]['evidence']['value'],$v,$id);
}
$changed=static function(string $path,mixed $replacement){
    $d=contentReviewCase(true);
    $r=&$d['page_capture']['content_review'];
    foreach(explode('.',$path) as $key)$r=&$r[$key];
    $r=$replacement;
    return $d;
};
foreach([
    ['serp.complete',false,'J10',null],['serp.complete',false,'J06',null],['serp.complete',false,'J14',null],
    ['demand.months.5.volume',100,'J16',null],['offer.query','delivery','B24',null],
    ['performance.psi.error',['code'=>429],'O03',null],['performance.psi.strategy','desktop','C17',null],
    ['performance.psi.lighthouseResult.audits.largest-contentful-paint.numericUnit','s','C17',null],
    ['performance.field.device','mobile','C18',null],['performance.field.source','lab','C18',null],
    ['performance.image.readable',false,'C10',null],['performance.cache_status','edge; detail=hit','C14',false],
    ['performance.trace.main_tasks.1.duration_ms',50,'C21',0.0],['competitor.test_date','2026-01-02','J11',false]
] as [$path,$v,$id,$want])$expect($value($changed('market_review.'.$path,$v),$id),$want,$id.' '.$path);
foreach([
    ['B09.paragraph','X2','B09',null],['D11.variant','Other','D11',false],['D13.result',null,'D13',false],
    ['D14.consent',false,'D14',false],['D15.bins',[0,0,1,1,1],'D15',false],
    ['D19.records.1.source','one','D19',false],['B30.method','','B30',false],
    ['D03.kind','personal','D03',false],['D21.price_minor',0,'D21',100.0]
] as [$path,$v,$id,$want])$expect($value($changed('editorial.'.$path,$v),$id),$want,$id.' '.$path);
foreach(['market_review.serp.rival'=>$case['url'],'market_review.serp.date'=>'invalid','market_review.demand.months.1.month'=>'2024-01',
    'market_review.performance.url'=>'https://other.example/','market_review.performance.trace.end_ms'=>50,
    'market_review.performance.trace.main_tasks.1.at_ms'=>10,'editorial.D21.base_minor'=>0,'editorial.D15.bins'=>[2],
    'editorial.D04.date'=>'2026-02-30','editorial.D13.end'=>'2020-01-01','editorial.Z99'=>['value'=>1]] as $path=>$v)
    $reject($changed($path,$v));

require_once __DIR__.'/support/ObservationCases.php';
foreach(['en','ua','ru'] as $lang)foreach([false,true] as $after){
    $results=$run(observedCase($after),$lang);
    $expect(count(observedExpected($after)),81,'coverage');
    foreach(observedExpected($after) as $id=>$want){
        $facts=$results[$id]['evidence'];
        $expect(json_encode($facts['value']),json_encode($want),$id);
        $expect($facts['origin'],'demo',$id);
        $expect($facts['independently_verified'],false,$id);
    }
}
$changeObservation=static function(string $path,mixed $v){
    $data=observedCase(true);
    $ref=&$data['page_capture']['content_review']['observed'];
    foreach(explode('.',$path) as $key)$ref=&$ref[$key];
    $ref=$v;
    return $data;
};
foreach(['url'=>'https://example.org/else','origin'=>'verified','observed_at'=>'yesterday','records.Z01'=>[],
    'records.A33.url'=>'https://other.example/','records.P12.currency'=>'bad','records.H12.before'=>'private',
    'records.visits.events.events.1.url'=>'https://other.example/','records.visits.events.events.0.id'=>'2',
    'records.visits.events.start'=>'2026-02-04','records.visits.events.events.0.time'=>'2026-01-31T12:00:00Z',
    'records.visits.events.consent'=>false,'records.visits.group.engaged'=>21,'records.visits.sales.orders.1.paid'=>80,
    'records.visits.sales.orders.2.currency'=>'USD','records.answers.responses.0.engine'=>'copilot',
    'records.answers.sample.results.1.id'=>'a','records.answers.sample.competitor'=>'https://example.org/'] as $path=>$v){
    try{$reject($changeObservation($path,$v));}catch(RuntimeException $e){throw new RuntimeException($path,0,$e);}
}
foreach([['search.result.region','Kyiv','O04',false],['search.result.region','Kyiv','K10',null],
    ['answers.responses.2.state','timeout','G05',null],['answers.responses.2.answer','','G24',null],
    ['answers.responses.0.links',['https://example.org/else'],'G03',false]] as [$path,$v,$id,$want])
    $expect($value($changeObservation('records.'.$path,$v),$id),$want,$id);
$expect($value($changeObservation('origin','user_export'),'O06'),true,'declared import');
$viewport=['width'=>390,'height'=>844];
foreach([
    [[],[]],
    [['labels'=>[]],[]],
    [['labels'=>['Home','']],['I18'=>1]],
    [['right'=>391],['P18'=>true]],
    [['width'=>1024,'right'=>1025],[]],
    [['top'=>10,'bottom'=>801,'scroll'=>0],['H04'=>true]],
    [['top'=>10,'bottom'=>801,'scroll'=>12],[]],
    [['actions'=>false,'content_width'=>390],['I16'=>false]],
    [['width_after'=>390,'height_after'=>844,'scroll'=>0,'scroll_after'=>0,'y'=>107,'y_after'=>94],['I09'=>-13]],
    [['width_after'=>390,'height_after'=>844,'scroll'=>'0','scroll_after'=>'0','y'=>107,'y_after'=>94],[]],
] as [$fields,$wanted]){
    $result=$run($changeObservation('records.visits.layout',$fields+$viewport));
    foreach(['H04','P18','I09','I16','I18'] as $id){
        $expect($result[$id]['evidence']['value'],$wanted[$id]??null,"layout $id");
        if(!isset($wanted[$id]))$expect($result[$id]['status'],'NOT_MEASURED',"missing $id");
    }
}
$reject($changeObservation('records.visits.layout',['top'=>300,'bottom'=>20]+$viewport));
$unnamed=$run($changeObservation('records.visits.layout',['labels'=>['home','']]+$viewport));
$expect($unnamed['I18']['status'],'NEEDS_REVIEW','missing control name');
echo "PASS $n content review checks\n";
