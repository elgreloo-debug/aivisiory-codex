<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/ServiceJourney.php';

use AIVisiory\ServiceWorkbench\{CompactServiceResponse,Executor,View};
$verify=static function(bool $success,string $name):void{
    if(!$success)throw new RuntimeException($name);
};
$make=static function(int $count,bool $context=false,bool $partial=false):array{
    $data=[];
    if($context)$data['content_context']=['page_url'=>'https://large.example/guides','metric'=>'clicks','unit'=>'count',
        'timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
    if($partial||$context)$data['_source_context']=['sampled'=>$partial];
    $history=[];
    for($i=0;$i<max(2,2*$count);$i++){
        $history[]=['date'=>gmdate('Y-m-d',strtotime('2025-01-01 UTC')+86400*$i),'value'=>$count&&$i%2===1?5:100];
    }
    $r=Executor::run('decline_detection',['history'=>$history]+$data,1,'ru');
    return ['id'=>7,'service_id'=>'decline_detection','result'=>$r];
};
$compact=static fn($s)=>CompactServiceResponse::prepare($s,'compact');
foreach([0,1,20,21,43,182] as $n)foreach([false,true] as $context){
    $saved=$make($n,$context);
    $original=serialize($saved);
    $view=$compact($saved);
    $verify(serialize($saved)===$original&&CompactServiceResponse::prepare($saved,'full')===$saved,'export changed');
    if($n<=20){$verify($view===$saved,'small report');continue;}
    $verify($view['detail_grid']===['key'=>'alerts','count'=>$n,'checks_count'=>$n,'recommendations_count'=>$n]
        &&!$view['result']['checks']&&!$view['result']['recommendations']&&!isset($view['result']['detail']['alerts']),'window '.$n);
    $verify(count($saved['result']['checks'])===$n&&count($saved['result']['recommendations'])===$n,'export completeness');
    $verify(strlen(json_encode($view))<25000,'compact size');
    if($n===43&&!$context){
        $before=$saved;
        unset($before['result']['detail']['alerts']);
        $before['detail_grid']=['key'=>'alerts','count'=>$n];
        echo 'PASS 43 drops, JSON bytes before ',strlen(json_encode($before)),', after ',strlen(json_encode($view)),"\n";
    }
}
$source=$make(21,true);
$extra=$source;
$extra['result']['checks'][]=['code'=>'P05','status'=>'OBSERVED'];
$verify(array_column($compact($extra)['result']['checks'],'code')===['P05'],'independent P05 check');
$permuted=$source;
$permuted['result']['recommendations']=array_reverse($permuted['result']['recommendations']);
$verify($compact($permuted)===$compact($source),'priority order changed rows');
$partial=$compact($make(21,false,true));
$verify(!isset($partial['detail_grid']['recommendations_count'])&&empty($partial['result']['recommendations'])&&
    $partial['result']['detail']['data_quality']['recommendations_suppressed'],'suppressed advice');
foreach(['duplicate','wrong value','scope','check','missing','source','version','provider','wrong page'] as $bad){
    $edited=$source;
    $r=&$edited['result'];
    $item=&$r['recommendations'][0];
    switch($bad){
        case 'duplicate':$r['recommendations'][1]=$item;break;
        case 'wrong value':$item['evidence']['observations']['current']=6;break;
        case 'scope':unset($item['evidence']['observations']['declared_source_context_sha256']);break;
        case 'check':$r['checks'][0]['code']='OBSERVATION';break;
        case 'missing':array_pop($r['recommendations']);break;
        case 'source':$r['source']='OTHER';break;
        case 'version':$r['version']='legacy';break;
        case 'provider':$r['detail']['provider_execution']=[];break;
        case 'wrong page':$item['evidence']['observations']['content_context']['page_url']='https://large.example/other';break;
    }
    $view=$compact($edited);
    $verify(!isset($view['detail_grid']['recommendations_count'])&&$view['result']['recommendations']===$r['recommendations']
        &&$view['result']['checks']===$r['checks'],'unverified rows '.$bad);
    unset($r,$item);
}
$verify(str_contains(View::render($source,'ru'),$source['result']['recommendations'][0]['evidence']['observations']['date']),'no-grid rendering');
echo "PASS decline advice 0/1/20/21/43/182, generic and content, source, P05, mismatch protection, complete original\n";
// These consecutive binary64 values reproduce the MySQL 8.4 round-trip observed at day 24.
$input=['history'=>[['date'=>'2025-01-23','value'=>2.384185791015625e-5],['date'=>'2025-01-24','value'=>1.1920928955078125e-5]]];
foreach(['en','ru','uk'] as $from){
    $source=Executor::run('decline_detection',$input,1,$from);
    foreach(['ru','uk','en'] as $to){
        $desired=Executor::run('decline_detection',$input,1,$to)['recommendations'][0]['problem'];
        foreach([1.1920928955078123e-5,1.1920928955078127e-5,1.192092895507812e-5,0,1000] as $i=>$stored){
            $r=$source;
            $r['recommendations'][0]['evidence']['observations']['current']=$stored;
            $r['checks'][0]['evidence']['current']=$stored;
            $original=serialize($r);
            $actual=AIVisiory\ServiceWorkbench\ReportLocale::result($r,$to);
            $expected=$i<=1?$desired:$source['recommendations'][0]['problem'];
            $verify($actual['recommendations'][0]['problem']===$expected,'endpoint '.$i.' '.$from.' to '.$to);
            $verify($actual['recommendations'][0]['evidence']['observations']['current']===$stored&&serialize($r)===$original,'rewrote evidence');
            $r['recommendations'][0]['problem']='Custom '.$r['recommendations'][0]['problem'];
            $custom=AIVisiory\ServiceWorkbench\ReportLocale::result($r,$to);
            $verify($custom['recommendations'][0]['problem']===$r['recommendations'][0]['problem'],'authored copy');
        }
    }
}
echo "PASS localized decimal readings 45 cases including adjacent, distant, zero and authored text\n";
