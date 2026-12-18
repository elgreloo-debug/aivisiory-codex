<?php
declare(strict_types=1);
require_once __DIR__.'/backlink_publications.php';
use AIVisiory\ServiceWorkbench\{Executor,ImportedNextChecks,View,Pdf};
use AIVisiory\Seo\FactorPresentation;

// Six independent changes. Expectations below are literal counts for these four pages.
function linkChain(int $mask):array{
    $target='https://large.example/a';
    $pages=['https://news.example/a','https://news.example/b','https://press.example/c',
        $mask&1?'https://fourth.example/d':'https://large.example/d'];
    $rows=[];
    foreach($pages as $i=>$url){
        $rows[]=['source_url'=>$url,'target_url'=>$target,'target_topic'=>'Shop',
            'source_topic'=>$i===2&&!($mask&2)?'Travel':'shop',
            'anchor'=>$i===3?($mask&1?'Shop':' '):($mask&4?'Anchor '.$i:['ACME',' Acme ','acme'][$i]),
            'nofollow'=>$i===3&&!($mask&1)?null:($i===1)];
    }
    $other=['source_url'=>'https://old.example/x','target_url'=>$target];
    $snapshot=['target_url'=>$target,'scope'=>'sample','complete'=>true];
    $history=['scope'=>'sample','complete'=>true,
        'previous'=>$snapshot+['observed_at'=>'2026-10-02T00:00:00Z','rows'=>$mask&8?$rows:[$rows[0],$other]],
        'baseline'=>$snapshot+['observed_at'=>'2026-10-01T00:00:00Z','rows'=>$mask&8?$rows:[$other]]];
    $publications=['brand'=>'Acme','competitor_url'=>'https://other.example/item','pages'=>[
        ['source_url'=>$pages[0],'excerpt'=>'Review: Acme','author'=>'Reporter','editorial'=>true,'competitor_link'=>false],
        ['source_url'=>'https://guide.example/b','excerpt'=>'Acme','editorial'=>false,'target_link'=>(bool)($mask&16),'competitor_link'=>true],
        ['source_url'=>'https://guide.example/c','excerpt'=>'AcmePlus','competitor_link'=>true],
        ['source_url'=>'https://guide.example/d','excerpt'=>'ACME']
    ]];
    return ['observed_at'=>'2026-10-03T00:00:00Z','target_url'=>$target,'rows'=>$rows,
        'publications'=>$publications,'link_history'=>$history,'sampled'=>(bool)($mask&32)];
}
function chainCases():array{
    return ['combined'=>[linkChain(0),0],'resolved'=>[linkChain(31),31],'sampled'=>[linkChain(32),32]];
}
function checkChain(array $r,int $mask):void{
    $clean=(bool)($mask&1);$topics=(bool)($mask&2);$anchors=(bool)($mask&4);
    $same=(bool)($mask&8);$linked=(bool)($mask&16);$partial=(bool)($mask&32);
    $values=[
        ['backlinks'=>4,'follow_links'=>$clean?3:2,'nofollow_links'=>1,'unknown_relation_links'=>$clean?0:1],
        ['distinct_referring_hosts'=>3],
        ['topic_matches'=>$topics?4:3,'topic_differences'=>$topics?0:1,'topic_unknown'=>0],
        ['review_pairs'=>$clean?0:1,'same_host_links'=>$clean?0:1,'missing_relation'=>$clean?0:1,'blank_anchor'=>$clean?0:1],
        ['distinct_anchor_labels'=>$anchors?4:2,'unknown_anchor_links'=>0],
        ['lost_links'=>$partial?null:($same?0:1)],
        ['added_links'=>$partial?null:($same?0:3)],
        ['added_delta'=>$partial?null:($same?0:2),'previous_added'=>$partial?null:($same?0:1)],
        ['within_host_pairs'=>$anchors?0:2],
        ['brand_pages'=>3,'linked_mentions'=>$linked?2:1,'unknown_mentions'=>1],
        ['editorial_mentions'=>1,'classified_mentions'=>2],
        ['competitor_links'=>2,'competitor_checked'=>3],
        ['unlinked_mentions'=>$linked?0:1,'checked_mentions'=>2],
        ['attributed_pages'=>1,'attributed_hosts'=>1],
        ['cross_host_pairs'=>$anchors?0:3]
    ];
    $reviews=[3=>!$topics,4=>!$clean,9=>!$anchors,13=>!$linked,15=>!$anchors];
    $checks=array_column($r['checks'],null,'code');
    verifyLink(count($r['checks'])===15&&count($checks)===15&&$r['recommendations']===[],'unexpected checks or actions');
    foreach($values as $i=>$fields){
        $n=$i+1;$id=sprintf('F%02d',$n);$check=$checks[$id];
        $state=$partial&&in_array($n,[6,7,8],true)?'NOT_MEASURED':(!empty($reviews[$n])?'NEEDS_REVIEW':'OBSERVED');
        verifyLink($check['status']===$state&&$check['source']==='USER_IMPORTED_DATA',"$mask $id status");
        foreach($fields as $field=>$value)verifyLink(array_key_exists($field,$check['evidence'])&&$check['evidence'][$field]===$value,"$mask $id $field");
        $factor=$r['detail']['dataset_factor_observations'][$id];
        verifyLink($factor['evidence']===$check['evidence']&&$factor['status']===$state,"$id inconsistent evidence");
    }
}
function checkChainText(string $text,int $mask,string $lang):void{
    $d=ImportedNextChecks::dictionary($lang);
    $fp=FactorPresentation::dictionary($lang);
    $norm=static fn(string $s)=>preg_replace('/\s+/u','',$s);
    $text=$norm($text);
    $reviews=[3,4,9,13,15];
    for($n=1;$n<=15;$n++){
        $id=sprintf('F%02d',$n);
        $choices=$d['rules']['backlinks'][$id];
        $key=$mask!==31&&in_array($n,$reviews,true)?'NEEDS_REVIEW':'OBSERVED';
        if($mask===31&&in_array($n,[6,7],true))$key='ZERO';
        if($mask===32&&$n>=6&&$n<=8)$key='NOT_MEASURED';
        $line=$key==='NOT_MEASURED'?$d['missing']:$choices[$key];
        foreach([$d['title'].' · '.$id,$line,$fp['limitations'][$id]] as $expected)
            verifyLink(str_contains($text,$norm($expected)),"$lang $mask $id missing $expected");
        foreach($choices as $state=>$alternative)if($state!==$key)
            verifyLink(!str_contains($text,$norm($alternative)),"$lang $mask $id stale $state");
    }
}
function checkSavedChain(array $saved,array $case):void{
    checkChain($saved['result'],$case[1]);
    foreach(['en','ru','ua'] as $lang){
        checkChainText(html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'),$case[1],$lang);
        $pdf=PdfUnicodeText::extract(Pdf::render($saved,$lang));
        verifyLink(!str_contains($pdf,"sources[")&&str_contains($pdf,["en"=>"Target link:","ru"=>"Ссылка на целевую страницу:","ua"=>"Посилання на цільову сторінку:"][$lang]),"localized publication rows");
        checkChainText($pdf,$case[1],$lang);
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
for($mask=0;$mask<64;$mask++)foreach([[],['_input_origin'=>'USER_IMPORTED']] as $origin){
    $data=$origin+linkChain($mask);
    if($origin)$data['rows']=array_reverse($data['rows']);
    checkChain(Executor::run('backlinks',$data,7),$mask);
}
foreach(chainCases() as $case)checkSavedChain(['id'=>7,'created_at'=>'2026-10-03 00:00:00','result'=>Executor::run('backlinks',$case[0],7)],$case);
echo "PASS Backlinks F01-F15: 64 combinations x 2 origins, changed, resolved and sampled advice EN RU UA HTML PDF\n";

foreach(['en'=>'Observation time','ru'=>'Время наблюдения','ua'=>'Час спостереження'] as $lang=>$label){
    $result=Executor::run('backlinks',linkChain(0),7);
    $saved=['id'=>5,'created_at'=>'2026-10-03 00:00:00','result'=>$result];
    $text=PdfUnicodeText::extract(Pdf::render($saved,$lang));
    verifyLink(substr_count($text,$label.': 2026-10-03T00:00:00Z')>=1,"$lang shared timestamp");
    verifyLink(!str_contains($text,'2026-10-03T00:00:00Z - 2026-10-03T00:00:00Z'),"$lang duplicate timestamp");
    $key=array_key_first($result['metric_provenance']);
    $saved['result']['metric_provenance'][$key]['period']['start']='2026-09-01T00:00:00Z';
    $text=PdfUnicodeText::extract(Pdf::render($saved,$lang));
    verifyLink(str_contains($text,'2026-09-01T00:00:00Z - 2026-10-03T00:00:00Z'),"$lang distinct period lost");
}
echo "PASS Backlinks shared and distinct report periods EN RU UA\n";
