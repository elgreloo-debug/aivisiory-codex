<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,ReportComparison as Compare,ComparisonPresentation as Labels,View,Pdf};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
require_once __DIR__.'/support/pairs/windows.php';

function windowCheck(bool $ok,string $case):void {
    if(!$ok)throw new RuntimeException("Comparison failed $case");
}
function windowText(string $s):string {
    return preg_replace('/[\s\p{Z}]+/u','',$s);
}
function windowView(array $report,array $cmp,string $lang,string $case):void {
    $report['detail']['metric_comparison']=$cmp;
    $saved=['id'=>52,'created_at'=>'2026-01-20 00:00:00','result'=>$report];
    $texts=['html'=>html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'),
        'pdf'=>PdfUnicodeText::extract(Pdf::render($saved,$lang))];
    $wanted=[Labels::state($cmp['status'],$lang)];
    if($cmp['reason'])$wanted[]=Compare::reasonText($cmp['reason'],$lang);
    foreach($cmp['not_measured'] as $m)$wanted[]=Labels::missing($m,$lang);
    foreach($cmp['changes'] as $m)$wanted[]=Labels::measurement($m,$lang);
    foreach($texts as $type=>$text){
        $flat=windowText($text);
        foreach($wanted as $label)windowCheck($label!==''&&str_contains($flat,windowText($label)),"$case $type $label");
    }
}

$inputs=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,64,JSON_THROW_ON_ERROR)['inputs'];
$legacy=0;
foreach(['en','ru','ua'] as $lang){
    foreach(['gsc'=>4,'gsc_queries'=>4,'cannibalization'=>3,'ga4'=>5,'conversion_opportunities'=>7] as $service=>$count){
        $case="$lang $service";
        $data=$inputs[$service];
        $run=static fn(array $d)=>Executor::run($service,$d,7,$lang,['url'=>'https://example.org/page']);
        $original=$run($data);
        $before=serialize($original);
        $result=Compare::compare($original,$original);
        if($service==='conversion_opportunities'){
            $missing=array_column($result['not_measured'],'metric');
            if(in_array('converted_session_rate_interval',$missing,true)){
                $legacy++;
                $missing=array_values(array_diff($missing,['converted_session_rate_interval']));
            }
            windowCheck($result['status']==='PARTIAL_COMPARISON'&&count($result['changes'])===5
                &&$missing===['converted_session_rate_percent','converted_sessions'],"$case missing sessions");
            windowCheck($original['metrics']['converted_sessions']===null&&$original['metrics']['ga4_conversions']==0,"$case null vs zero");
            $data['ga4']['converted_sessions']=0;
        }else{
            windowCheck($result['status']==='INCOMPARABLE'&&!$result['changes']
                &&array_column($result['not_measured'],'reason')===array_fill(0,$count,'MISSING_SOURCE_CONTEXT'),"$case missing context");
            $data['_input_origin']='USER_IMPORTED';
            $data['_source_context']=sourceWindow($service,'2026-01-01',1,'UTC',true,
                $service==='ga4'?'properties/7':'sc-domain:example.org')['_source_context'];
        }
        windowView($original,$result,$lang,$case);
        windowCheck(serialize($original)===$before,"$case immutable");
        $left=$run($data);
        $next=$data;
        $next['start']='2026-11-01';
        $next['end']='2026-11-26';
        foreach($next['rows']??[] as $i=>$row)$next['rows'][$i]['date']='2026-11-20';
        $right=$run($next);
        $ok=Compare::compare($left,$right);
        windowCheck($ok['status']==='COMPARABLE'&&count($ok['changes'])===$count&&!$ok['not_measured'],"$case positive ".$ok['status']);
        windowView($right,$ok,$lang,"$case positive");
        if($service!=='conversion_opportunities'){
            foreach(['timezone'=>'Europe/Kyiv','filters'=>['country'=>'UA'],'sampled'=>true,'complete'=>false,'days'=>25] as $k=>$v){
                $bad=$next;
                if($k==='days')$bad['end']='2026-11-25';
                else $bad['_source_context'][$k]=$v;
                $reason=match($k){
                    'days'=>'PERIOD_SCOPE_MISMATCH','complete','sampled'=>'SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED',
                    default=>'SAMPLE_SCOPE_MISMATCH'
                };
                $x=Compare::compare($left,$run($bad));
                windowCheck($x['status']==='INCOMPARABLE'&&!$x['changes']
                    &&array_column($x['not_measured'],'reason')===array_fill(0,$count,$reason),"$case $k ".json_encode($x['not_measured']));
            }
        }else{
            $next['ga4']['conversions']=3;
            $next['ga4']['converted_sessions']=2;
            $withInterval=$run($next);
            windowCheck(is_array($withInterval['detail']['metrics']['converted_session_rate_interval'])
                &&!array_key_exists('converted_session_rate_interval',$withInterval['metrics']),"$case Wilson detail");
        }
        echo "PASS $case ".$result['status']." -> COMPARABLE HTML PDF\n";
    }
}
echo "Legacy null interval occurrences: $legacy\n";
if(in_array('--strict-interval',$argv,true))windowCheck($legacy===0,'null interval in scalar comparison');

// A previously saved report may include a null interval. It must remain readable
// and must not introduce a numerical change when compared with a newer shape.
foreach(['en','ru','ua'] as $lang){
    $data=$inputs['conversion_opportunities'];
    $old=Executor::run('conversion_opportunities',$data,7,$lang);
    $old['metrics']['converted_session_rate_interval']=null;
    $old['metric_provenance']['converted_session_rate_interval']=
        array_replace($old['metric_provenance']['converted_sessions'],['unit'=>'count','value'=>null]);
    $modern=$old;
    unset($modern['metrics']['converted_session_rate_interval'],$modern['metric_provenance']['converted_session_rate_interval']);
    foreach([[$old,$modern],[$modern,$old]] as [$a,$b]){
        $unchanged=serialize([$a,$b]);
        $comparison=Compare::compare($a,$b);
        $missing=array_column($comparison['not_measured'],'reason','metric');
        windowCheck($comparison['status']==='PARTIAL_COMPARISON'&&count($comparison['changes'])===5
            &&$missing['converted_session_rate_interval']==='MISSING_IN_ONE_REPORT',"$lang legacy interval");
        windowView($b,$comparison,$lang,"$lang legacy");
        windowCheck(serialize([$a,$b])===$unchanged,"$lang legacy report mutated");
    }
}
echo "PASS 6 legacy/new comparisons in both directions, immutable reports\n";
