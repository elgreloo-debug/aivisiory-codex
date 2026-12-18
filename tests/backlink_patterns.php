<?php
declare(strict_types=1);
require_once __DIR__.'/backlink_quality.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};

function patternCases():array{
    $base=qualityCases()['flags'][0];
    $row=static fn($path,$anchor)=>['source_url'=>"https://$path",'target_url'=>$base['target_url'],'anchor'=>$anchor];
    $rows=[$row('news.example/a','Acme Shop'),$row('NEWS.example/b'," acme\u{00a0} SHOP ")+['nofollow'=>true],
        $row('sub.news.example/c','acme shop')+['nofollow'=>false],$row('large.example/d','Acme Shop'),
        $row('news.example/e',null),$row('third.example/f',' ')];
    $hit=['rows'=>$rows]+$base;
    $unknown=['rows'=>array_slice($rows,2)]+$base;
    $rows[1]['anchor']='Guide';
    $rows[2]['anchor']='News';
    return ['patternHit'=>[$hit,3,2,2,3],'patternFixed'=>[['rows'=>$rows]+$base,3,2,0,0],
        'patternUnknown'=>[$unknown,1,1,null,null]];
}
function patternLabels(string $lang):array{
    return ['en'=>['Pairs repeating within a host','Pairs repeating across hosts','Eligible pairs','Next check'],
        'ru'=>['Пар с повтором внутри хоста','Пар с повтором на разных хостах','Пар для сравнения','Следующая проверка'],
        'ua'=>['Пар із повтором у межах хоста','Пар із повтором на різних хостах','Пар для порівняння','Наступна перевірка']][$lang];
}
function checkPatternLinks(array $saved,array $case):void{
    $checks=array_column($saved['result']['checks'],null,'code');
    foreach(['F09'=>'within_host_pairs','F15'=>'cross_host_pairs'] as $id=>$key){
        $c=$checks[$id];$n=$case[$id==='F09'?3:4];
        $e=$c['evidence'];
        verifyLink($c['source']==='USER_IMPORTED_DATA'&&$c['status']===($n===null?'NOT_MEASURED':($n?'NEEDS_REVIEW':'OBSERVED')),"$id status");
        verifyLink($e['eligible_pairs']===$case[1]&&$e['eligible_hosts']===$case[2]&&array_key_exists($key,$e)&&$e[$key]===$n&&count($e)===5,"$id sample");
    }
    foreach(['en','ru','ua'] as $lang){
        $t=patternLabels($lang);
        $norm=static fn($s)=>preg_replace('/\s+/u','',$s);
        foreach([html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'),
            PdfUnicodeText::extract(Pdf::render($saved,$lang))] as $format=>$text){
            foreach(['F09','F15'] as $i=>$id){
                verifyLink(str_contains($norm($text),$norm($t[3].' · '.$id)),"$lang $id guidance");
                $n=$case[3+$i];
                verifyLink($n===null?($format===0?!str_contains($norm($text),$norm($t[$i].":")):preg_match("~".preg_quote($norm($t[$i].":"),"~")."\\p{L}~u",$norm($text))===1):str_contains($norm($text),$norm($t[$i].': '.$n)),"$lang $id count");
            }
        }
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
$run=static fn($d)=>Executor::run('backlinks',$d,7,'en');
foreach(patternCases() as $case)checkPatternLinks(['result'=>$run($case[0]),'id'=>1,'created_at'=>'2026-12-18 00:00:00'],$case);
$d=patternCases()['patternHit'][0];
$d['rows']=[];
for($i=0;$i<1000;$i++)$d['rows'][]=['source_url'=>"https://h$i.example/a",'target_url'=>$d['target_url'],'anchor'=>str_repeat('a',500)];
$c=array_column($run($d)['checks'],null,'code');
verifyLink($c['F09']['status']==='NOT_MEASURED'&&$c['F15']['evidence']['cross_host_pairs']===1000,'host boundary');
$d['rows'][]=['source_url'=>'https://over.example/a']+$d['rows'][0];
try{$run($d);throw new LogicException('1001 rows accepted');}catch(InvalidArgumentException $expected){}
echo "PASS F09 F15 overlapping, corrected, insufficient, EN RU UA HTML PDF, 1000 hosts and 1001 rejection\n";
