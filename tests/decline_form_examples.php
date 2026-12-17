<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/FormSchemas.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{FormSchemas,Executor};

$schema=FormSchemas::all()['decline_detection'];
$checks=0;
function expectDecline(bool $condition,string $label):void{
    global $checks;
    if(!$condition)throw new RuntimeException($label);
    $checks++;
}
foreach($schema['branches'] as $index=>$branch){
    $daily=isset($branch['properties']['content_context']);
    $source=json_decode(json_encode($branch['properties']['_source_context']['example'],JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
    foreach(['en','ru','uk','ua'] as $lang)foreach([false,true] as $imported){
        $data=['_source_context'=>$source];
        if($imported)$data['_input_origin']='USER_IMPORTED';
        if($daily)$data['content_context']=$branch['properties']['content_context']['example'];
        foreach([
            [[100,80],1,false,false],
            [[100,99,98],0,true,false],
            [[100,90,95,85,80],0,false,true],
            [[100,90,95,85,81],0,false,false],
            [[100,90,85,75,70],0,true,true],
            [[100,90,85,75,70,135],0,false,false],
        ] as [$values,$alerts,$sequence,$five]){
            $data['history']=[];
            foreach($values as $i=>$v)$data['history'][]=['date'=>sprintf('2024-01-%02d',$i+1),'value'=>$v];
            foreach([null,true,false] as $sampled){
                $input=$data;
                if($sampled!==null)$input['_source_context']['sampled']=$sampled;
                $r=Executor::run('decline_detection',$input,7,$lang);
                $detail=$r['detail'];
                $allow=$daily&&$sampled===false;
                expectDecline($r['metrics']['alerts']===$alerts,'adjacent threshold');
                expectDecline(isset($detail['daily_decrease'])===($allow&&$sequence),'strict series');
                expectDecline(isset($detail['sustained_decline'])===($allow&&$five),'latest five days');
                expectDecline($detail['data_quality']['independently_verified']===false,'unverified origin');
                expectDecline($r['source']===($imported?'USER_IMPORTED':'USER_SUPPLIED_DATA'),'origin');
                if($sampled===true)expectDecline($r['recommendations']===[],'no sampled advice');
            }
        }
        expectDecline(!isset($source['sampled'])&&!isset($source['complete']),'example must not declare quality');
        if($daily){
            foreach([['complete'=>false],['timezone'=>'America/New_York']] as $conflict){
                $bad=$data;
                $bad['_source_context']=$conflict+$source;
                try{Executor::run('decline_detection',$bad,7,$lang);throw new LogicException('accepted conflict');}
                catch(InvalidArgumentException $e){expectDecline($e->getMessage()===(isset($conflict['timezone'])?'INVALID_SOURCE_TIMEZONE':'INVALID_SOURCE_CONTEXT'),'conflict');}
            }
        }
    }
}
expectDecline(count($schema['branches'])===2,'mode count');
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'decline examples, quality, both modes and origins, EN/RU/UK/UA']).PHP_EOL;
