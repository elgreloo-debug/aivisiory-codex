<?php
declare(strict_types=1);
require_once __DIR__.'/backlink_patterns.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};

function publicationCases():array {
    $base=qualityCases()['reviewed'][0];
    $a=['source_url'=>'https://news.example/a','excerpt'=>"Review: ACME\u{00a0} shop.",'editorial'=>true,'author'=>'A. Writer','competitor_link'=>true];
    $b=['source_url'=>'https://press.example/b','excerpt'=>'Acme Shop','target_link'=>false,'editorial'=>false,'competitor_link'=>false];
    $c=['source_url'=>'https://press.example/c','excerpt'=>'NotAcme Shop and Acme Shopper','target_link'=>false,'competitor_link'=>true];
    $d=['source_url'=>'https://press.example/d','excerpt'=>'Acme Shop'];
    $sample=['brand'=>'Acme Shop','competitor_url'=>'https://another.example/','pages'=>[$a,$b,$c,$d]];
    $base['publications']=$sample;
    $fixed=$base;
    $fixed['publications']['pages'][1]['target_link']=true;
    $fixed['publications']['pages'][2]['competitor_link']=false;
    $unknown=$base;
    $unknown['rows']=[];
    $unknown['publications']['pages']=[$d];
    return ['press'=>[$base,[3,1,2,1,1]],'pressFixed'=>[$fixed,[3,1,1,0,1]],'pressUnknown'=>[$unknown,[1,null,null,null,null]]];
}
function publicationLabels(string $lang):array {
    return ['en'=>['Pages naming brand','Editorial mentions','Pages linking to competitor','Unlinked mentions','Bylined source hosts'],
        'ru'=>['Страниц с названием','Редакционных упоминаний','Страниц со ссылкой на конкурента','Упоминаний без ссылки','Хостов публикаций с автором'],
        'ua'=>['Сторінок із назвою','Редакційних згадок','Сторінок із посиланням на конкурента','Згадок без посилання','Хостів публікацій з автором']][$lang];
}
function verifyPublications(array $saved,array $case):void {
    $checks=array_column($saved['result']['checks'],null,'code');
    foreach(['brand_pages','editorial_mentions','competitor_links','unlinked_mentions','attributed_hosts'] as $i=>$key){
        $id='F'.(10+$i);
        $check=$checks[$id];
        $v=$case[1][$i];
        verifyLink($check['source']==='USER_IMPORTED_DATA'&&$check['status']===($v===null?'NOT_MEASURED':($i===3&&$v?'NEEDS_REVIEW':'OBSERVED')),"$id status");
        verifyLink(array_key_exists($key,$check['evidence'])&&$check['evidence'][$key]===$v,"$id $key");
    }
    verifyLink($checks['F10']['evidence']['unknown_mentions']===1,'unknown link status');
    foreach(['en','ru','ua'] as $lang){
        $norm=static fn($s)=>preg_replace('/\s+/u','',$s);
        foreach([html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'),
            PdfUnicodeText::extract(Pdf::render($saved,$lang))] as $format=>$text){
            foreach(publicationLabels($lang) as $i=>$label){
                $id='F'.(10+$i);
                verifyLink(str_contains($norm($text),$norm(patternLabels($lang)[3].' · '.$id)),"$lang $format $id guidance");
                $v=$case[1][$i];
                verifyLink($v===null?!str_contains($norm($text),$norm("$label: 0")):str_contains($norm($text),$norm("$label: $v")),"$lang $format $id value");
            }
        }
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
$run=static fn($d)=>Executor::run('backlinks',$d,7,'en');
foreach(publicationCases() as $case)verifyPublications(['result'=>$run($case[0]),'id'=>1,'created_at'=>'2026-12-18 00:00:00'],$case);
$d=publicationCases()['press'][0];
$pages=$d['publications']['pages'];
foreach([[$pages[0],$pages[0]],[['target_link'=>false]+$pages[0]],[['editorial'=>'true']+$pages[1]],
    [['source_url'=>$d['target_url']]+$pages[1]],[['source_url'=>'https://another.example/s']+$pages[1]],
    [['excerpt'=>'']+$pages[0]],array_fill(0,101,$pages[0])] as $bad){
    $d['publications']['pages']=$bad;
    try{$run($d);throw new LogicException('invalid publication accepted');}catch(InvalidArgumentException $expected){}
}
$d['publications']['brand']='Київ+';
$d['publications']['pages']=[];
for($i=0;$i<100;$i++)$d['publications']['pages'][]=['source_url'=>"https://x.example/$i",'excerpt'=>'КИЇВ+ огляд','editorial'=>true,'target_link'=>true,'author'=>'Репортер'];
$c=array_column($run($d)['checks'],null,'code');
verifyLink($c['F10']['evidence']['brand_pages']===100&&$c['F14']['evidence']['attributed_hosts']===1,'Unicode and host grouping');
echo "PASS F10-F14 independent counts, revisions, partial inputs, 7 rejections, 100 pages, Unicode, EN RU UA HTML PDF\n";
