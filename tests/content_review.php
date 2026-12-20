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
echo "PASS $n content review checks\n";
