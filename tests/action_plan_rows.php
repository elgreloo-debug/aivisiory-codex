<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportBudget.php';
use AIVisiory\ServiceWorkbench\{Executor,CompactServiceResponse,ReportBudget,ReportDetailGrid};

$verify=static function(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);};
$size=static fn($s)=>strlen(json_encode($s,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
$levels=['critical'=>'P0','high'=>'P1','medium'=>'P2','low'=>'P3'];
foreach(['ru','uk','en'] as $lang){
    foreach([1,20,21,43,500] as $n){
        $rows=[];
        for($i=0;$i<$n;$i++)$rows[]=['code'=>['MISSING_TITLE','NOINDEX_META','H1_COUNT','MISSING_DESCRIPTION',str_repeat('X',64)][$i%5],
            'severity'=>array_keys($levels)[($i+2)%4]];
        $input=['findings'=>$rows]+($n===43?['_input_origin'=>'USER_IMPORTED']:[]);
        $r=Executor::run('action_plan',$input,9,$lang);
        $saved=['service_id'=>'action_plan','result'=>$r,'id'=>76];
        $verify(ReportDetailGrid::eligible($saved)&&$size($r)<=ReportBudget::limit('action_plan',$r),'eligible '.$n);
        $ui=CompactServiceResponse::prepare($saved,'compact');
        $verify($ui['detail_grid']===['key'=>'actions','count'=>$n,'checks_count'=>$n,'recommendations_count'=>$n]
            &&!isset($ui['result']['detail']['actions'])&&!$ui['result']['recommendations']&&!$ui['result']['checks'],'compact');
        $verify(CompactServiceResponse::prepare($saved,null)===$saved&&$saved['result']===$r,'no mutation');
        $previous='';
        foreach($r['recommendations'] as $rec){
            $row=$rec['evidence']['observations'];
            $verify($levels[$rows[$row['source_index']]['severity']]===$rec['priority']&&$rec['priority']===$row['priority']
                &&$previous<=$rec['priority']&&($rec['priority']==='P0')===($rec['group']==='CRITICAL_FIXES'),'consistent advice');
            $previous=$rec['priority'];
        }
    }
    $verify($size($r)>524288&&$size($ui)<4096&&ReportBudget::limit('action_plan',$r,true)===524288,'native only');
    echo 'PASS action sizes, priorities and compact response ',$lang,' ',$size($saved),' to ',$size($ui),PHP_EOL;
}
foreach(['wrong_row','missing_advice','duplicate','check','foreign','groq','provider','count','version','priority'] as $case){
    $bad=$r;
    switch($case){
        case 'wrong_row':$bad['detail']['actions'][0]['source_index']=700;break;
        case 'missing_advice':array_pop($bad['recommendations']);break;
        case 'duplicate':$bad['recommendations'][0]=$bad['recommendations'][1];break;
        case 'check':$bad['checks'][0]['note']='extra';break;
        case 'foreign':$bad['source']='USER_SUPPLIED_HTML';break;
        case 'groq':$bad['detail']['groq_import_receipt']=[];break;
        case 'provider':$bad['detail']['provider_execution']=[];break;
        case 'count':$bad['metrics']['actions_count']=501;break;
        case 'version':$bad['version']='other';break;
        case 'priority':$bad['recommendations'][0]['priority']='P3';break;
    }
    $s=['result'=>$bad]+$saved;
    $verify(ReportBudget::limit('action_plan',$bad)===524288&&!ReportDetailGrid::eligible($s)
        &&CompactServiceResponse::prepare($s,'compact')===$s,$case);
}
$legacy=$r;
$legacy['version']=Executor::VERSION;
$verify(ReportBudget::limit('action_plan',$legacy)===524288,'legacy budget');
echo "PASS 10 inconsistent projections kept, default limit for historical plans and providers\n";
