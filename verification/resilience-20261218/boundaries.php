<?php
declare(strict_types=1);
// From repo root, under a 128 MiB CLI memory ceiling. No network or database.
require 'verification/services32-20261218/limits.php';
require_once "src/Services/OfflineJobQueue.php";
use AIVisiory\Services\OfflineJobQueue as Queue;
$payload=["x"=>str_repeat("a",2097144)];
assert32(strlen(Queue::encodeInput($payload))===2097152,"queue input ceiling");
$payload["x"].="a";
try{Queue::encodeInput($payload);throw new RuntimeException("queue overflow");}
catch(LengthException $e){assert32($e->getMessage()==="INPUT_TOO_LARGE","queue overflow error");}
unset($payload);
echo "PASS queue 2 MiB and overflow\n";
$counts=[
    'rows'=>1000,'pages'=>25,'facts'=>100,'suggestions'=>100,'responses'=>100,
    'lcp_ms'=>1000,'inp_ms'=>1000,'cls'=>1000,'link_responses'=>200,
    'gsc_metrics'=>1000,'history'=>365,'keywords'=>500,'findings'=>500,'orders'=>500,'rules'=>100
];
$fail=[];
foreach($cases as $name=>$input){
    $id=explode('/',$name)[0];
    foreach($input as $key=>$list){
        if(!is_array($list)||!array_is_list($list)||!$list)continue;
        $max=match($name){
            'keyword_recommendations/base','keyword_research/base'=>300,
            default=>$counts[$key]??throw new LogicException($key)
        };
        $data=$input;
        $data[$key]=[];
        if($key==='link_responses')$data['html']='<html><body>';
        for($i=0;$i<=$max;$i++){
            $row=$list[0];
            if($key==='history')$row['date']=gmdate('Y-m-d',1735689600+86400*$i);
            if($key==='link_responses'){
                $row['url']="https://example.org/p$i";
                $data['html'].='<a href="'.$row['url'].'">Page</a>';
            }
            if($i>0){
                if($key==='pages')$row['url']="https://other.example/p$i";
                if($key==='rows'||$key==='gsc_metrics'){
                    $field=match($id){
                        'ga4','rank_tracking'=>'url','backlinks'=>'source_url',
                        'keyword_recommendations','keyword_research'=>'keyword',default=>'query'
                    };
                    $row[$field].=$i;
                    if($id==='rank_tracking')$row['position']=$i+1;
                }
                if(in_array($key,['rules','orders','facts'],true))$row['id'].=$i;
                if($key==='responses')$row['prompt'].=$i;
            }
            if($i===$max){$overflow=$row;break;}
            $data[$key][]=$row;
        }
        if($key==='link_responses')$data['html'].='</body></html>';
        try{
            $r=$run($id,$data);
            assert32($r['status']==='PARTIAL',$name);
            $data[$key][]=$overflow;
            $reason=match($key){
                'lcp_ms','inp_ms','cls'=>'INVALID_SAMPLES','history'=>'INVALID_HISTORY',
                'gsc_metrics'=>'INVALID_GSC_METRICS','findings'=>'INVALID_FINDINGS','keywords'=>'INVALID_KEYWORDS',
                default=>$name==='monitoring/schedule'?'INVALID_RULES':'INVALID_ROWS'
            };
            reject32(fn()=>$run($id,$data),$reason);
            echo "PASS rows $name $key $max +1 rejected\n";
        }catch(Throwable $e){$fail[]="$name $key ".$e->getMessage();}
    }
}
foreach($fail as $line)echo "FAIL $line\n";
exit($fail?1:0);
