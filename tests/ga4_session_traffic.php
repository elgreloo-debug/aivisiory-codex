<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/SessionTraffic.php';
use AIVisiory\Google\SessionTraffic;
$header=['dimensionHeaders'=>[['name'=>'sessionSource'],['name'=>'sessionMedium']],
    'metricHeaders'=>[['name'=>'sessions','type'=>'TYPE_INTEGER']]];
$row=static fn($s,$m,$n)=>['dimensionValues'=>[['value'=>$s],['value'=>$m]],'metricValues'=>[['value'=>$n]]];
$read=static fn(array $d)=>SessionTraffic::read(json_encode($d,JSON_THROW_ON_ERROR));
$sample=$header+['rowCount'=>6,'rows'=>[
    $row('ChatGPT.com','referral','2'),$row('chatgpt.com','cpc','3'),$row('(direct)','(none)','4'),
    $row('chatgpt.com.other','referral','5'),$row('chatgpt.com','(not set)','6'),$row('example.org','PPC','7')]];
$r=$read($sample);
if($r['sessions']!==27||$r['channels']!==['paid'=>10,'ai_referral'=>2,'direct'=>4,'other'=>5,'unknown'=>6]||
    $r['provider_verified']!==false)throw new RuntimeException('Incorrect attribution');
if($read($header+['rowCount'=>0])['channels']!==null||
    $read($header+['rowCount'=>1,'rows'=>[$row('chatgpt.com','referral','0')]])['sessions']!==0)
    throw new RuntimeException('Missing versus zero');
foreach([
    ['metricHeaders'=>[['name'=>'sessions','type'=>'TYPE_FLOAT']]],['rowCount'=>7],['dimensionHeaders'=>array_reverse($header['dimensionHeaders'])],
    ['metricHeaders'=>[['name'=>'eventCount']]],['metadata'=>['subjectToThresholding'=>true]],
    ['metadata'=>['dataLossFromOtherRow'=>true]],['metadata'=>['samplingMetadatas'=>[['samplesReadCount'=>1]]]],
    ['rows'=>array_fill(0,6,$sample['rows'][0])],['error'=>['code'=>429]],
    ['rows'=>[$row('a','cpc','1.1')],'rowCount'=>1],['rows'=>null],['metadata'=>null],
] as $bad){
    try{$read($bad+$sample);throw new RuntimeException('Invalid GA4 export accepted');}
    catch(UnexpectedValueException|InvalidArgumentException $e){}
}
echo "PASS GA4 traffic groups, paid precedence, direct, unknown, lookalike, empty, zero and 12 rejections\n";

$total=static fn($value)=>['totals'=>[$row('RESERVED_TOTAL','RESERVED_TOTAL',$value)]];
if($read($total('27')+$sample)['sessions']!==27)throw new RuntimeException('Total counted twice');
foreach([$total('28'),$total(27),['totals'=>null],['totals'=>[$sample['rows'][0]]],
    ['totals'=>array_fill(0,2,$total('27')['totals'][0])],
    ['rows'=>[$total('27')['totals'][0]],'rowCount'=>1],
    ['metadata'=>['emptyReason'=>'OTHER']]] as $bad){
    try{$read($bad+$sample);throw new RuntimeException('Contradictory aggregate accepted');}
    catch(UnexpectedValueException|InvalidArgumentException){}
}
echo "PASS supplied session total and seven aggregate conflicts\n";
