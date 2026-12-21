<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/Page.php';
use AIVisiory\Research\{Insights,Page,Reports,Sample};
function verifyInsight(bool $pass,string $case):void {
    if(!$pass)throw new RuntimeException($case);
}
$spec=file_get_contents(__DIR__.'/../docs/CLIENT_EXPANSION_RU.md');
preg_match_all('/^\| E(\d+) \|/m',$spec,$matches);
$codes=array_map('intval',$matches[1]);
sort($codes);
verifyInsight($codes===[...range(13,26),...range(43,72),...range(86,110)],'unique spec entries');
$urls=static fn($start,$end)=>array_map(static fn($n)=>"https://sample.example/$n",range($start,$end));
$lists=['a'=>$urls(1,10),'b'=>$urls(8,17),'c'=>$urls(15,24),'d'=>array_fill(0,10,'https://sample.example/1')];
foreach([$lists,array_reverse($lists)] as $set)
    verifyInsight(Insights::clusters($set)===[['a','b'],['c']],'no chain bridging or duplicate inflation');
verifyInsight(Insights::turnover($lists['a'],$lists['b'])===7,'seven entrants');
verifyInsight(Insights::turnover($lists['a'],array_reverse($lists['a']))===0,'reordering');
verifyInsight(Insights::turnover($lists['a'],$lists['d'])===null,'incomplete day');
verifyInsight(Insights::donors(['a'],[['a','b','b','c'],['b','d']])===['b'=>2,'c'=>1,'d'=>1],'unique link sources');
verifyInsight(Insights::citations([
    'missing'=>['overview'=>true,'sources'=>null],
    'without'=>['overview'=>false,'sources'=>null],
    'both'=>['overview'=>true,'sources'=>['a','a','b']],
    'competitor'=>['overview'=>true,'sources'=>['b','b']],
    'none'=>['overview'=>true,'sources'=>[]],
],['a','b'])===[['a'=>1,'b'=>2],3,1,['competitor']],'complete sources only');
$profit=[[1=>'/a',7=>-75],[1=>'/b',7=>150]];
verifyInsight(Insights::roi($profit,7500)===50.0,'net return');
verifyInsight(Insights::roi([$profit[0]],7500)===-100.0,'loss');
verifyInsight(Insights::roi([],7500)===null&&Insights::roi($profit,0)===null
    &&Insights::roi([$profit[0],$profit[0]],7500)===null,'undefined return');
$count=0;
foreach(['ru','uk','en'] as $lang)foreach([0,1] as $city)foreach([0,1] as $device){
    $s=new Reports('store.example',$city,$device,0,0,10,$lang);
    foreach([50,57,65,73,79,91] as $id){
        $panel=Insights::panel($s,$id,$s->report($id)[1]);
        verifyInsight(count($panel)===3&&$panel[2]!==''&&$panel[1]!==[],'panel data '.$id);
        if($id===50)foreach($panel[1] as $line)verifyInsight(str_contains($line,'https://store.example/'),'page scope');
        if($id===79)verifyInsight($panel[1]===['Seattle · TOP 3 · 3 / 9','Portland · TOP 3 · 2 / 9'],'grid counts');
        ob_start();
        Page::render(27,'store.example',$lang,['research'=>(string)$id,'market'=>(string)$city,'device'=>(string)$device]);
        $html=ob_get_clean();
        verifyInsight(substr_count($html,'id="project-insight"')===1&&str_contains($html,$panel[0].' · DEMO'),'localized section');
        $count++;
    }
    verifyInsight(Insights::panel($s,44,[])===[],'unrelated report');
}
echo "PASS 69 requirements, $count localized demo panels, clusters, URL mapping, citations, turnover, donors, cities and ROI\n";
