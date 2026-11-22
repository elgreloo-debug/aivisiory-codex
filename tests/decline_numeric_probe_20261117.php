<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalDataProcessors.php';
$cases=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$out=[];
foreach($cases as $case){
 $input=['history'=>[['date'=>'2026-01-01','value'=>$case['previous']],['date'=>'2026-01-02','value'=>$case['current']]]];
 if($case['branch']==='content_daily')$input['content_context']=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 $result=\AIVisiory\Services\LocalDataProcessors::run('decline_detection',$input)['result'];
 $out[]=['id'=>$case['id'],'previous'=>$case['previous'],'current'=>$case['current'],'alerts'=>$result['metrics']['alerts'],'days'=>$result['alerts'][0]['comparison_days']??null,'percent'=>$result['alerts'][0]['change_percent']??null];
}
echo json_encode($out,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION).PHP_EOL;
