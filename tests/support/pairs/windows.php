<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,ReportComparison};

// The property and data quality are declarations from a synthetic import.
function sourceWindow(string $service,string $start,int $days,string $zone,bool $complete,string $property):array {
    $ga=$service==='ga4';
    $data=[
        'start'=>$start,'end'=>(new DateTimeImmutable($start,new DateTimeZone('UTC')))->modify('+'.($days-1).' days')->format('Y-m-d'),
        '_input_origin'=>'USER_IMPORTED',
        '_source_context'=>['provider'=>$ga?'google_ga4':'google_gsc','property'=>$property,'timezone'=>$zone,
            'sampled'=>false,'complete'=>$complete,'filters'=>[],'search_type'=>$ga?null:'web'],
    ];
    if($ga)$data['currency']='USD';
    $day=new DateTimeImmutable($start,new DateTimeZone("UTC"));
    for($i=0;$i<$days;$i++){
        $date=$day->modify("+$i days")->format("Y-m-d");
        $data['rows'][]=['date'=>$date,'url'=>'https://example.org/page']+($ga?
            ['channel'=>'organic_search','sessions'=>12,'converted_sessions'=>1,'conversions'=>2,'revenue_cents'=>100]:
            ['query'=>'tea','clicks'=>2,'impressions'=>10,'position'=>4]);
    }
    return $data;
}

function pairSourceScope(string $id,array $args):array {
    if($id==='O02'){
        $row=$args[0];
        $data=sourceWindow('ga4','2026-01-01',1,$row['tz'],true,'properties/'.$row['property']);
        unset($data['rows'][0]['sessions']);
        if(isset($row['sessions']))$data['rows'][0]['sessions']=$row['sessions'];
        else $data['rows'][0]['conversions']=$row['events'];
        try{
            $r=Executor::run('ga4',$data,7);
        }catch(InvalidArgumentException $e){
            if(!isset($row['sessions'])&&$e->getMessage()==='INVALID_INTEGER')return [null,'sessions_required'];
            throw $e;
        }
        $scope=$r['metric_provenance']['sessions']['sample_scope']['source_context'];
        if($scope['timezone']!==$row['tz']||$scope['property']!==$data['_source_context']['property'])
            throw new RuntimeException('Lost GA4 context');
        return [$r['metrics']['sessions'],$scope];
    }
    if($id==='O01'){
        [$property,$row]=$args;
        $a=sourceWindow('gsc',$row['date'],1,'UTC',true,'sc-domain:'.$property.'.test');
        $b=$a;
        $b['_source_context']['property']='sc-domain:'.$row['property'].'.test';
        $b['rows'][0]['query']=$row['query'];
    }else{
        [$old,$new]=$args;
        $a=sourceWindow('gsc','2026-01-01',$old[0],$old[1],$old[2]==='closed','sc-domain:example.org');
        $b=sourceWindow('gsc','2026-01-08',$new[0],$new[1],$new[2]==='closed','sc-domain:example.org');
    }
    $cmp=ReportComparison::compare(Executor::run('gsc',$a,7),Executor::run('gsc',$b,7));
    $reasons=array_values(array_unique(array_column($cmp['not_measured'],'reason')));
    if($cmp['status']==='COMPARABLE'&&count($cmp['changes'])===4&&!$reasons)return [true,'COMPARABLE'];
    if($cmp['changes']||$cmp['status']!=='INCOMPARABLE'||count($reasons)!==1)
        throw new RuntimeException('Incomplete comparison verdict');
    return [false,$reasons[0]];
}
