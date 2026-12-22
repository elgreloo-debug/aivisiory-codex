<?php
declare(strict_types=1);
use AIVisiory\Research\{SiteMetrics,ProjectSignals,Study,ResearchImport};
require_once __DIR__.'/../src/Research/Study.php';
require_once __DIR__.'/../src/Research/SiteMetrics.php';
require_once __DIR__.'/../src/Research/ProjectSignals.php';
function verifyMetric(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);}
function rejectsSignal(int $k,array $rows):void{
    try{ProjectSignals::validate($k,'example.org',$rows);}
    catch(InvalidArgumentException){return;}
    throw new RuntimeException("Unexpected acceptance $k");
}
$study=new Study('example.org');
$base=['date'=>'2026-03-01','url'=>'https://example.org/page','market'=>'GB desktop'];
$sample=[
    101=>['rival.test','https://rival.test/post','why tea',450,3,11],
    102=>['why tea',23,1.25,'EUR',100],
    103=>['rival.test','https://source.test/tea',0,1],
    104=>['rival.test','why tea','green tea',2],
    105=>['assistant','why tea',1,'negative','https://source.test/claim'],
    106=>['index','domain',85],
    107=>['why tea',3,'https://rival.test/tea'],
    108=>[305.51,310,'EUR'],
    109=>[90]
];
foreach($sample as $k=>$values){
    $r=array_combine(ProjectSignals::fields($k),[...array_values($base),...$values]);
    $observed[$k]=ProjectSignals::validate($k,'example.org',[$r,$r]);
    verifyMetric(count($observed[$k])===1,'deduplication');
    rejectsSignal($k,[['url'=>'https://example.org.fake.test/']+$r]);
    rejectsSignal($k,[['date'=>'2026-02-30']+$r]);
    rejectsSignal($k,[['extra'=>'x']+$r]);
}
rejectsSignal(108,[$observed[108][0],['cost'=>1]+$observed[108][0]]);
foreach(range(44,92) as $id){
    $k=SiteMetrics::source($id);
    if(!$k)continue;
    if($k>=100){
        $input=$observed[$k];
        if($id===70)$input[0]['scope']='page';
        if($id===87)for($i=2;$i<=7;$i++)$input[]=['date'=>'2026-03-0'.$i,'visits'=>89+$i]+$input[0];
    }else{
        $input=$study->examples($k);
        foreach($input as &$x){
            if($k===11)$x['engine']='Google AI Overview';
            if($id===67)$x['code']=404;
            if($id===53||$id===56){$x['volume']=150;$x['source']='DataForSEO';}
        }
        unset($x);
        $input=$study->run($k,$input)['result'];
    }
    $versions=[['rows'=>$input]];
    $result=SiteMetrics::report($id,$versions);
    verifyMetric(count($result['rows'])>0,"no measurable rows $id");
    $row=$result['rows'][0];
    verifyMetric(!SiteMetrics::report($id,$versions,'not-in-any-observation')['rows'],"filter $id");
    if($id===72)verifyMetric($row[4]==125,'click value');
    if($id===91)verifyMetric($row[4]==-4.49&&$row[0]===1,'margin');
    if($id===87)verifyMetric(str_contains($row[8],'MAE 1 · n=6'),'baseline');
    if($id===73)verifyMetric($row[4]===1&&$row[7]==1,'citation');
}
echo "PASS 46 measurement tools, nine input schemas, invalid hosts, conflicts, comparison and forecast\n";
$today=['date'=>'2026-03-02','cost'=>'0']+$observed[108][0];
$profit=[['rows'=>[$today]],['rows'=>$observed[108]]];
$up=SiteMetrics::report(91,$profit,'',false,'en','better');
verifyMetric($up['improved']===1&&$up['rows'][0][10]==='Improved'&&str_contains($up['rows'][0][9],'undefined'),'ROI zero');
verifyMetric(!SiteMetrics::report(91,$profit,'',false,'ru','worse')['rows'],'filter outcome');
$profit[0]['rows'][0]['currency']='GBP';
verifyMetric(SiteMetrics::report(91,$profit,'',false,'uk','baseline')['measured']===0,'cross-currency');
$before=$observed[102][0];
$demand=[['rows'=>[['date'=>'2026-03-02','cpc'=>'0']+$before,$before]]];
verifyMetric(SiteMetrics::report(55,$demand,'',false,'en','changed')['rows'][0][10]==='Changed','neutral');
echo "PASS change filters, language, unit boundaries and zero costs\n";
$geo=$observed[105][0];
foreach([74,88] as $tool){
    foreach([['1','negative','complaint'],['0','neutral','gaps'],['1','neutral','evidence']] as [$seen,$tone,$tip]){
        $row=['mentioned'=>$seen,'tone'=>$tone]+$geo;
        $result=SiteMetrics::report($tool,[['rows'=>[$row]]]);
        verifyMetric(str_contains($result['rows'][0][9],$tip),'GEO action');
    }
}
echo "PASS GEO recommendations for negative, missing and supported mentions\n";
