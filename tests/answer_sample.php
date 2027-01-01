<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/support/ObservationCases.php';

use AIVisiory\ServiceWorkbench\Executor;

$checks=0;
$check=static function(bool $ok,string $reason)use(&$checks):void {
    if(!$ok)throw new RuntimeException($reason);
    ++$checks;
};
$run=static function(array $data,string $lang='en'):array {
    $output=Executor::run('page_seo',$data,1,$lang,['url'=>$data['url']]);
    return array_column($output['checks'],null,'code');
};
$data=observedCase(false);
$record=&$data['page_capture']['content_review']['observed']['records'];
$record['answers']['sample']['results'][2]['question']='b';
$legacy=$run($data);
$check($legacy['G22']['evidence']['value']==50,'timeout is not a completed question');
$check($legacy['G22']['evidence']['timeouts']===1,'count timeout separately');
$day=$data['page_capture']['content_review']['observed']['observed_at'];
$date=substr($day,0,10);
$one=['id'=>'1','date'=>$date,'question'=>'One','state'=>'completed','answer'=>'ExampleCorp offers tools','links'=>[]];
$two=['id'=>'2','question'=>'Two','answer'=>'Приклад і Example, Приклад.','links'=>['https://other.example/a','https://other.example/b']]+$one;
$empty=['id'=>'3','answer'=>'']+$one;
$timeout=['id'=>'4','question'=>'Three','date'=>$date,'state'=>'timeout'];
$cohort=['engine'=>'groq','model'=>'test','language'=>'uk','brand'=>'Example','aliases'=>['Приклад'],
    'competitor'=>'https://other.example/','start'=>$date,'end'=>$date,'plan'=>['One','Two','Three'],
    'results'=>[$one,$two,$empty,$timeout]];
$record=['answer_sample'=>$cohort];
foreach(['ru','ua','en'] as $lang){
    $result=$run($data,$lang);
    foreach(['G22'=>66.666667,'G23'=>50.0,'G24'=>true,'G28'=>66.666667] as $code=>$expected){
        $row=$result[$code];
        $proof=$row['evidence'];
        $check($proof['value']===$expected&&$row['status']==='OBSERVED',$code.' value');
        $check($proof['engine']==='groq'&&$proof['provider_verified']===false&&$proof['independently_verified']===false,'source');
        $check(!str_contains(json_encode($proof),'ExampleCorp'),'raw answers must stay private');
        $check(str_contains($row['recommendation'],'%')===($code!=='G24'),'percent label');
    }
    $check(str_contains($result['G24']['recommendation'],['ru'=>'В этой выборке','ua'=>'У цій вибірці','en'=>'In this sample'][$lang].' · 1 / 2.'),'localized sample size');
    $check($result['G24']['evidence']['matching_replies']===1,'one reply with two variant matches');
    foreach(['G03','G04','G05','G06','G07','K14','O06'] as $id)
        $check(!isset($result[$id])||$result[$id]['status']==='NOT_MEASURED','wrong surface '.$id);
}
$sample=&$record['answer_sample'];
$sample['results']=[$one];
unset($sample['competitor']);
$result=$run($data);
$check($result['G24']['evidence']['value']===false,'literal brand boundaries');
$check(!isset($result['G23'])||$result['G23']['status']==='NOT_MEASURED','no competitor selected');
$sample['results']=[$timeout];
$result=$run($data);
$check($result['G22']['evidence']['value']===0.0&&$result['G28']['evidence']['value']===null,'timeouts only');
$sample['results']=[$empty];
$result=$run($data);
$check($result['G24']['evidence']['value']===null&&$result['G28']['evidence']['value']===0.0,'empty completed');
foreach([['engine'=>'unsupported'],['plan'=>[]],['plan'=>['One','One']],['brand'=>'***'],['aliases'=>array_fill(0,16,'test')],
         ['competitor'=>$data['url']],['language'=>'zz'],['end'=>'2099-01-01'],['results'=>[$one,$one]],
         ['results'=>[['state'=>'unknown']+$one]],['results'=>[['answer'=>'stale']+$timeout]],
         ['results'=>[['question'=>'unplanned']+$one]],['results'=>[['date'=>'2000-01-01']+$one]],
         ['results'=>[['links'=>['https://other.example/']]+$empty]],['results'=>[['links'=>['file:///foo']]+$one]],
         ['results'=>[['secret'=>'unrelated']+$one]]] as $invalid){
    $sample=$invalid+$cohort;
    try{$run($data);}catch(InvalidArgumentException){++$checks;continue;}
    throw new RuntimeException('Invalid cohort accepted '.array_key_first($invalid));
}
$sample=$cohort;
$record['answers']=observedCase(false)['page_capture']['content_review']['observed']['records']['answers'];
try{$run($data);throw new RuntimeException('Multiple cohorts accepted');}catch(InvalidArgumentException){++$checks;}
echo "PASS $checks checks for imported AI answers, plan, attribution and timeouts\n";
