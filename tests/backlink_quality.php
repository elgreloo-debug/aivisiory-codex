<?php
declare(strict_types=1);
require_once __DIR__.'/backlink_history.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};

function qualityCases():array{
    $url='https://large.example/a';
    $base=['observed_at'=>'2026-10-02T12:00:00Z','target_url'=>$url];
    $internal=['source_url'=>'https://LARGE.example/internal','target_url'=>$url];
    $external=['source_url'=>'https://sub.large.example/path','target_url'=>$url,'nofollow'=>true,'anchor'=>'Brand'];
    $blank=['source_url'=>'https://news.example/a','anchor'=>'  ','nofollow'=>false]+$external;
    $fixed=['source_url'=>'https://other.example/internal','anchor'=>'Brand','nofollow'=>false]+$external;
    return ['flags'=>[$base+['rows'=>[$internal,$external,$blank]],[2,1,1,1,1]],
        'reviewed'=>[$base+['rows'=>[$fixed,$external,['anchor'=>'News']+$blank]],[0,0,0,0,0]]];
}
function checkQualityLinks(array $saved,array $case):void{
    $c=array_column($saved['result']['checks'],null,'code')['F04'];
    $e=$c['evidence'];
    verifyLink($c['source']==='USER_IMPORTED_DATA'&&$c['status']===($case[1][0]?'NEEDS_REVIEW':'OBSERVED'),'quality status');
    $keys=['review_pairs','same_host_links','blank_anchor','missing_anchor','missing_relation'];
    verifyLink(array_map(fn($key)=>$e[$key],$keys)===$case[1]&&count($e)===7,'quality flags or unexpected score');
    foreach(['en'=>['Pairs to review','Flags can overlap','Next check'],
             'ru'=>['Пар для проверки','Причины могут пересекаться','Следующая проверка'],
             'ua'=>['Пар для перевірки','Причини можуть перетинатися','Наступна перевірка']] as $lang=>$t){
        $norm=static fn($s)=>preg_replace('/\s+/u','',$s);
        foreach([html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'),
            PdfUnicodeText::extract(Pdf::render($saved,$lang))] as $text){
            foreach([$t[0].': '.$case[1][0],$t[1],$t[2].' · F04'] as $token)
                verifyLink(str_contains($norm($text),$norm($token)),"$lang F04 $token");
        }
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
foreach(qualityCases() as $case)checkQualityLinks(['result'=>Executor::run('backlinks',$case[0],7,'en'),'id'=>1,'created_at'=>'2026-12-18 00:00:00'],$case);
$input=qualityCases()['reviewed'][0];
$input['rows']=[];
for($i=0;$i<1000;$i++)$input['rows'][]=['source_url'=>"https://news.example/$i",'target_url'=>$input['target_url']];
$e=array_column(Executor::run('backlinks',$input,7,'en')['checks'],null,'code')['F04']['evidence'];
verifyLink($e['review_pairs']===1000&&$e['missing_anchor']===1000&&$e['missing_relation']===1000,'large unverified sample');
echo "PASS F04 overlapping reasons, no score, explicit nofollow, 1000 unverified links\n";
