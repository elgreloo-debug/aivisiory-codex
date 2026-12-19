<?php
declare(strict_types=1);

use AIVisiory\ServiceWorkbench\AIVisibilitySample;

function pairVisibility(string $id,array $args):array
{
    $input=['target'=>'https://shop.test/p','entity'=>'Acme','prompts'=>[],'attempts'=>[]];
    if($id==='G22'||$id==='G28'){
        $size=$id==='G22'?$args[1]:count($args[0]);
        foreach(range(1,$size) as $n)$input['prompts'][]="Question $n";
        foreach($args[0] as $i=>$value){
            $state=$id==='G22'?'reply':$value;
            $n=$id==='G22'?$value:$i+1;
            $input['attempts'][]=['surface'=>'chatgpt','model'=>'import','prompt'=>"Question $n",
                'observed_at'=>sprintf('2026-01-01T00:00:%02dZ',$i),'state'=>$state,
                'answer'=>$state==='reply'?'Sample answer':'','citations'=>[]];
        }
        $result=AIVisibilitySample::report($input)[$id];
        return [$id==='G22'?$result['percent']:[$result['replies'],$result['completed']],$result];
    }
    [$required,$seen,$source,$date]=$args;
    $input['prompts'][]='Question';
    $input['attempts'][]=['surface'=>$seen,'model'=>'import','prompt'=>'Question',
        'observed_at'=>$date.'T00:00:00Z','state'=>'reply','answer'=>'Sample answer',
        'citations'=>[str_starts_with($source,'https://')?$source:'https://'.$source.'/article']];
    $report=AIVisibilitySample::report($input);
    $result=$report['sources'][$id];
    if($result['surface']!==$required)throw new LogicException('Surface mismatch');
    // The control asks if there is positive evidence. Preserve unmeasured in the detail.
    return [$result['cited']===true,$result+['excluded'=>$report['excluded']]];
}
