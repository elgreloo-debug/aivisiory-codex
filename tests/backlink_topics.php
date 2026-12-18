<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
function verifyLink(bool $ok,string $message):void{
    if(!$ok)throw new RuntimeException($message);
}
function linkCases():array{
    $base=['target_url'=>'https://large.example/a','observed_at'=>'2026-10-01T12:00:00Z'];
    $rows=[];
    foreach([['  Blue   Chair','BLUE chair'],['cars','blue chair'],[null,'blue chair'],['blue chair',' ']] as $i=>[$source,$target]){
        $rows[]=['source_url'=>"https://news.example/$i",'target_url'=>$base['target_url'],
            'source_topic'=>$source,'target_topic'=>$target,'anchor'=>'Blue chair'];
    }
    return [
        'mixed'=>[$base+['rows'=>$rows],'NEEDS_REVIEW',1,1,2],
        'different'=>[$base+['rows'=>[$rows[1]]],'NEEDS_REVIEW',0,1,0],
        'unknown'=>[$base+['rows'=>[$rows[2]]],'NOT_MEASURED',0,0,1],
        'partial'=>[$base+['rows'=>[$rows[0],$rows[3]]],'NEEDS_REVIEW',1,0,1],
        'corrected'=>[$base+['rows'=>[array_replace($rows[1],['source_topic'=>'КРІСЛА','target_topic'=>'крісла'])]],'OBSERVED',1,0,0],
    ];
}
function checkTopics(array $saved,array $case):void{
    [, $state,$same,$different,$unknown]=$case;
    $check=array_column($saved['result']['checks'],null,'code')['F03'];
    $e=$check['evidence'];
    verifyLink($check['source']==='USER_IMPORTED_DATA'&&$check['status']===$state,'state');
    verifyLink([$e['topic_matches'],$e['topic_differences'],$e['topic_unknown']]===[$same,$different,$unknown],'counts');
    foreach(['en'=>['Next check','Matching topics','Different topics','Missing topic information','Only supplied topic labels'],
             'ru'=>['Следующая проверка','Темы совпадают','Темы различаются','Недостаточно данных о темах','Сравниваются только указанные темы'],
             'ua'=>['Наступна перевірка','Теми збігаються','Теми різняться','Недостатньо даних про теми','Порівнюються лише вказані теми']] as $lang=>$t){
        $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $pdf=PdfUnicodeText::extract(Pdf::render($saved,$lang));
        $norm=static fn($s)=>preg_replace('/\s+/u','',$s);
        foreach(['html'=>$html,'pdf'=>$pdf] as $format=>$text){
            foreach(["$t[0] · F03","$t[1]: $same","$t[2]: $different","$t[3]: $unknown",$t[4]] as $needle)
                verifyLink(str_contains($norm($text),$norm($needle)),"$lang $format missing $needle");
        }
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
foreach(linkCases() as $case){
    $r=Executor::run('backlinks',$case[0],7,'en');
    checkTopics(['result'=>$r,'id'=>10,'created_at'=>'2026-12-18 00:00:00'],$case);
}
$input=linkCases()['mixed'][0];
$row=$input['rows'][0];
foreach([[$row,$row],[['target_url'=>'https://wrong.example/']+$row],[['nofollow'=>1]+$row],
    [['source_topic'=>[]]+$row],[['target_topic'=>'!!!']+$row],[['source_topic'=>str_repeat('a',121)]+$row],
    [$row,['target_topic'=>'cars']+$input['rows'][1]],array_fill(0,1001,$row)] as $bad){
    try{Executor::run('backlinks',['rows'=>$bad]+$input,7,'en');throw new RuntimeException('invalid row accepted');}
    catch(InvalidArgumentException $expected){}
}
$rows=[];
for($i=0;$i<1000;$i++)$rows[]=['source_url'=>"https://large.example/$i",'source_topic'=>str_repeat('a',120)]+$row;
$r=Executor::run('backlinks',['rows'=>$rows]+$input,7,'en');
verifyLink($r['metrics']['backlinks']===1000&&$r['metrics']['unknown_relation_links']===1000,'maximum');
$r=Executor::run('backlinks',['rows'=>[]]+$input,7,'en');
verifyLink($r['status']==='NEEDS_DATA'&&!$r['checks'],'empty');
echo "PASS F03 five cases, three locales, eight rejections, 1000 rows and empty\n";
$plain=array_diff_key($row,array_flip(['source_topic','target_topic','anchor']));
$legacy=Executor::run('backlinks',['rows'=>[$plain,['source_url'=>'https://second.example/b','nofollow'=>true,'anchor'=>'']+$plain]]+$input,7,'ru');
$byId=array_column($legacy['checks'],null,'code');
verifyLink(!isset($byId['F03'])&&$byId['F01']['evidence']['unknown_relation_links']===1
    &&$byId['F02']['evidence']['distinct_referring_hosts']===2&&$byId['F05']['evidence']['unknown_anchor_links']===1,'legacy');
echo "PASS legacy F01 F02 F05, no invented F03\n";
