<?php
declare(strict_types=1);
// Private, aggregate-only inputs are kept outside the checkout. No network.
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__."/../src/ServiceWorkbench/View.php";
use AIVisiory\ServiceWorkbench\{Executor,View,SustainedDecline};

function verifyControl(bool $ok,string $why):void {
    if (!$ok) throw new RuntimeException($why);
}

function searchControl(array $sample,array $range):void {
    $rows=[];
    $csv=fopen('php://memory','w+');
    fputcsv($csv,['Date','Query','Page','Clicks','Impressions','Position'],',','"','');
    $expected=[];
    $clicks=$impressions=$weighted=0;
    foreach ($sample as [$day,$query,$page,$c,$n,$pos]) {
        verifyControl(is_int($query)&&is_int($page)&&is_int($c)&&is_int($n)&&$n>0,'anonymous source');
        $keys=[$day,"term-$query","https://example.org/p$page"];
        $rows[]=['keys'=>$keys,'clicks'=>$c,'impressions'=>$n,'position'=>$pos];
        fputcsv($csv,[...$keys,$c,$n,json_encode($pos,JSON_THROW_ON_ERROR)],',','"','');
        $expected[]=[...$keys,$c,$n,(float)$pos];
        $clicks+=$c;
        $impressions+=$n;
        $weighted+=$n*$pos;
    }
    verifyControl(count($expected)===300,'sample size');
    rewind($csv);
    $period=['start'=>$range['startDate'],'end'=>$range['endDate']];
    $ctx=['property'=>'sc-domain:example.org','timezone'=>'America/Los_Angeles','filters'=>[],
        'complete'=>false,'sampled'=>true];
    $json=json_encode(['provider'=>'google_gsc','period'=>$period,
        'request_context'=>$ctx+['dimensions'=>['date','query','page']],'response'=>['rows'=>$rows]],JSON_THROW_ON_ERROR);
    $inputs=['json'=>json_decode($json,true,32,JSON_THROW_ON_ERROR),
        'csv'=>['_csv'=>stream_get_contents($csv),'_csv_context'=>['period'=>$period,'source_context'=>$ctx]]];
    fclose($csv);
    $inputs['bom']=$inputs['csv'];
    $inputs['bom']['_csv']="\xEF\xBB\xBF".$inputs['bom']['_csv'];
    $broken=$inputs['json'];
    $broken['response']['rows'][299]=$rows[0];
    $badCsv=$inputs['csv']['_csv'];
    foreach ([
        [$broken,'DUPLICATE_GSC_ROW'],
        [['_csv'=>str_replace('Clicks,Impressions','Clicks,Clicks',$badCsv)],'DUPLICATE_CSV_HEADER'],
        [['_csv'=>$badCsv."\xFF"],'INVALID_TEXT'],
    ] as [$bad,$reason]) {
        try {
            Executor::run('gsc',$bad,7);
            throw new RuntimeException("accepted $reason");
        } catch (InvalidArgumentException $e) {
            verifyControl($e->getMessage()===$reason,'unexpected rejection '.$e->getMessage());
        }
    }
    foreach ($inputs as $mode=>$data) {
        $result=Executor::run('gsc',$data,7);
        $metrics=$result['metrics'];
        verifyControl($metrics['clicks']===$clicks && $metrics['impressions']===$impressions &&
            abs($metrics['ctr']-$clicks/$impressions)<1e-12 &&
            abs($metrics['position']-$weighted/$impressions)<1e-10,"$mode totals");
        $actual=[];
        foreach ($result['detail']['rows'] as $r)
            $actual[]=[$r['date'],$r['query'],$r['url'],$r['clicks'],$r['impressions'],(float)$r['position']];
        verifyControl($actual===$expected,"$mode rows");
        $scope=$result['metric_provenance']['clicks']['sample_scope']['source_context'];
        verifyControl($scope['complete']===false && $scope['sampled']===true,"$mode partial scope");
    }
}

function declineControl(array $rows,string $metric,?int $page,array &$stats):void {
    $history=[];
    foreach ($rows as $row) {
        verifyControl(is_int($row[$metric]) && $row[$metric]>=0,'daily count');
        $history[]=['date'=>$row['date'],'value'=>$row[$metric]];
    }
    $data=['history'=>$history,'_input_origin'=>'USER_IMPORTED'];
    if ($page!==null) {
        $data['content_context']=['page_url'=>"https://example.org/p$page",'metric'=>$metric,'unit'=>'count',
            'period'=>'day','timezone'=>'America/Los_Angeles','complete'=>true,'source'=>'USER_DECLARED'];
        $data['_source_context']=['complete'=>true,'sampled'=>false,'timezone'=>'America/Los_Angeles'];
    }
    $report=Executor::run('decline_detection',$data,7,'ru');
    $alerts=$report['detail']['alerts'];
    $expected=0;
    for ($i=1;$i<count($history);$i++) {
        $prev=$history[$i-1]['value'];
        $now=$history[$i]['value'];
        $stats['pairs']++;
        if (!$prev || ($prev-$now)*100 < 20*$prev) continue;
        $alert=$alerts[$expected++]??[];
        verifyControl(($alert['date']??null)===$history[$i]['date'] && $alert['previous_date']===$history[$i-1]['date'] &&
            $alert['previous']==$prev && $alert['current']==$now &&
            abs($alert['change_percent']+round(100*($prev-$now)/$prev,2))<1e-8,'daily alert');
    }
    verifyControl(count($alerts)===$expected,'false positive');
    $stats['alerts']+=$expected;
    if ($page===null) {
        verifyControl(!isset($report['detail']['sustained_decline']),'property attributed to page');
        return;
    }
    foreach (array_slice($history,4) as $index=>$last) {
        $window=array_slice($history,$index,5);
        $v=array_column($window,'value');
        $drops=0;
        for ($j=1;$j<5;$j++) $drops+=(int)($v[$j]<$v[$j-1]);
        $match=$drops>=3 && $v[0]>0 && 100*($v[0]-$v[4])>=20*$v[0];
        $data['history']=$window;
        $r=Executor::run('decline_detection',$data,7,'ru');
        $signal=$r['detail']['sustained_decline']??null;
        verifyControl(($signal!==null)===$match && (!$match || ($signal['values']===$v &&
            $signal['start']===$window[0]['date'] && $signal['end']===$last['date'])),'P05 window');
        $stats['windows']++;
        foreach (['en','ru','ua'] as $lang) {
            $localized=$lang==='ru'?$r:Executor::run('decline_detection',$data,7,$lang);
            $html=View::render(['id'=>1,'created_at'=>'2026-12-19 00:00:00','result'=>$localized],$lang);
            $text=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
            [$title,,$action]=SustainedDecline::labels($lang);
            verifyControl(str_contains($text,$title)===$match && str_contains($text,$action)===$match,"$lang advice");
            if ($match) verifyControl(str_contains($text,implode(' → ',$v)),"$lang evidence");
            $stats['html']++;
        }
        if (!$match) continue;
        $stats['signals']++;
        $data['_source_context']['sampled']=true;
        $partial=Executor::run('decline_detection',$data,7,'ru');
        verifyControl(!isset($partial['detail']['sustained_decline']) && !$partial['recommendations'],'sampled advice');
        $data['_source_context']['sampled']=false;
    }
}

$example=$argc===2 && $argv[1]==='--example';
if ($example) require_once __DIR__.'/support/GoogleControlExample.php';
elseif ($argc!==3) throw new InvalidArgumentException('Provide two private control files or --example');
$stats=['html'=>0,'pairs'=>0,'alerts'=>0,'windows'=>0,'signals'=>0,'session_differences'=>0];
$seen=[];
foreach ([0,1] as $index) {
    $input=$example ? controlExample($index) : json_decode(file_get_contents($argv[$index+1]),true,32,JSON_THROW_ON_ERROR);
    $days=$input['days'];
    $digest=hash('sha256',serialize($days));
    verifyControl(!isset($seen[$digest]),'duplicate control');
    $seen[$digest]=true;
    $start=new DateTimeImmutable($input['range']['startDate'],new DateTimeZone('UTC'));
    $dates=array_map(fn($n)=>$start->modify("+$n days")->format('Y-m-d'),range(0,55));
    verifyControl(array_column($days,'date')===$dates && end($dates)===$input['range']['endDate'],'coverage');
    $g=$input['search'];
    $w=array_sum(array_map(fn($d)=>$d['impressions']*$d['position'],$days));
    verifyControl(array_sum(array_column($days,'clicks'))===$g['clicks'] &&
        array_sum(array_column($days,'impressions'))===$g['impressions'] &&
        abs(100*$g['clicks']/$g['impressions']-$g['ctr'])<1e-9 &&
        abs($w/$g['impressions']-$g['avgPosition'])<1e-9,'GSC source totals');
    verifyControl(array_sum(array_column($days,'views'))===$input['analytics']['views'],'GA4 views');
    if (array_sum(array_column($days,'sessions'))!==$input['analytics']['sessions']) $stats['session_differences']++;
    searchControl($input['sample'],$input['range']);
    foreach (['clicks','impressions','sessions','views'] as $metric) declineControl($days,$metric,null,$stats);
    verifyControl(count($input['pages'])===2,'page count');
    foreach ($input['pages'] as $page=>$series) {
        verifyControl(array_column($series,'date')===$dates,'page coverage');
        foreach (['clicks','impressions'] as $metric) declineControl($series,$metric,$page,$stats);
    }
}
verifyControl($stats['pairs']===880 && $stats['windows']===416 && $stats['signals']>0 &&
    $stats['signals']<$stats['windows'],'control coverage');
echo json_encode(['status'=>'PASS','mode'=>$example?'synthetic':'private','properties'=>2,'days'=>56,'gsc_rows_per_format'=>600]+$stats,JSON_THROW_ON_ERROR),PHP_EOL;
