<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/CompactServiceResponse.php';
use AIVisiory\ServiceWorkbench\CompactServiceResponse;

$keys=['gsc'=>'rows','gsc_queries'=>'rows','ga4'=>'rows','decline_detection'=>'alerts',
       'revenue_attribution'=>'allocations','rank_tracking'=>'observations'];
foreach($keys as $service=>$key){
    foreach([0,1,20,21,365] as $count){
        $rows=array_fill(0,$count,['url'=>'https://example.test/table-only','amount'=>0]);
        $saved=['id'=>17,'service_id'=>$service,'page_url'=>null,'url_id'=>null,
            'result'=>['service'=>$service,'project_id'=>3,'detail'=>[$key=>$rows,'period'=>['start'=>'2026-01-01']],
                       'metrics'=>['events'=>$count],'recommendations'=>[]],
            'journey'=>['previous'=>4],'presentation'=>['decline_context_lines'=>['example']]];
        $before=serialize($saved);
        foreach([null,'','full','COMPACT','compact'] as $header){
            $view=CompactServiceResponse::prepare($saved,$header);
            if(serialize($saved)!==$before)throw new RuntimeException('Changed source report');
            if($count<=20||$header!=='compact'){
                if($view!==$saved)throw new RuntimeException('Changed normal or small response');
                continue;
            }
            if(($view['detail_grid']??null)!==['key'=>$key,'count'=>$count]
                ||array_key_exists($key,$view['result']['detail'])
                ||str_contains(json_encode($view,JSON_THROW_ON_ERROR),'table-only'))
                throw new RuntimeException('Unexpected payload for '.$service);
            $expected=$saved;
            unset($expected['result']['detail'][$key]);
            $expected['detail_grid']=['key'=>$key,'count'=>$count];
            if($view!==$expected)throw new RuntimeException('Missing metadata or unrelated report data');
        }
    }
}
foreach(['ai_mentions'=>'observations','monitoring'=>'alerts','keyword_research'=>'rows'] as $service=>$key){
    $saved=['service_id'=>$service,'result'=>['service'=>$service,'detail'=>[$key=>$rows]]];
    if(CompactServiceResponse::prepare($saved,'compact')!==$saved)throw new RuntimeException('Unrelated service');
}
foreach([null,'',[],['rows'=>$rows],array_combine(range(2,366),$rows)] as $value){
    $saved=['service_id'=>'ga4','result'=>['service'=>'ga4','detail'=>['rows'=>$value]]];
    if(CompactServiceResponse::prepare($saved,'compact')!==$saved)throw new RuntimeException('Not a table');
}
echo "PASS 6 report tables, opt-in only, empty/1/20/21/365 rows, preserved source and unrelated data\n";
