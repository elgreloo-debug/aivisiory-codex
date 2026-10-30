<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(dirname(__DIR__).'/config/services.json');
$cases=[
 'reports'=>['report_id'=>'r1','record'=>['report_id'=>'r1','title'=>'Report','sections'=>[['heading'=>'H','body'=>'Safe <script>']]]],
 'content_gaps'=>['url'=>'https://example.org/a','target_keywords'=>['alpha'],'competitors'=>[['url'=>'https://competitor.org/','keywords'=>['beta']]]],
 'monitoring'=>['rules'=>[['id'=>'a','metric'=>'clicks','operator'=>'lt','threshold'=>100]], 'current'=>['clicks'=>80]],
];
foreach($cases as $id=>$input){
 $result=$g->executeVerified($id,$input);
 if(($result['service']??null)!==$id||($result['source']??null)!=='USER_SUPPLIED_DATA'||($result['billable']??null)!==false)throw new RuntimeException('INVALID_VERIFIED_RESULT:'.$id);
 if(($g->readiness()[$id]['state']??null)!=='LOCAL_EVIDENCE_PROCESSOR')throw new RuntimeException('WRONG_READINESS:'.$id);
 try{$g->executeVerified($id,$input,['source'=>'MOCK_FIXTURE']);throw new RuntimeException('ACCEPTED_FIXTURE');}catch(InvalidArgumentException $e){}
}
if(str_contains($g->executeVerified('reports',$cases['reports'])['result']['html'],'<script>'))throw new RuntimeException('HTML_UNESCAPED');
echo "PASS verified operational v335\n";
