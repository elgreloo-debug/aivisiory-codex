<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/ReportBudget.php';
use AIVisiory\ServiceWorkbench\ReportBudget as B;
$n=0;
function rb(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$local=['service'=>'decline_detection','source'=>'USER_SUPPLIED_DATA','version'=>'decline-evidence-advice-20261113'];
rb(B::limit('decline_detection',$local)===2097152,'local decline exact budget');
foreach([['action_plan',$local,false],['decline_detection',array_replace($local,['version'=>'groq-imported-review-20261111-all']),false],['decline_detection',array_replace($local,['source'=>'USER_IMPORTED_AI']),false],['decline_detection',array_replace($local,['service'=>'action_plan']),false],['decline_detection',$local,true],['decline_detection',[],false]] as [$service,$report,$provider])rb(B::limit($service,$report,$provider)===524288,'exception cannot widen other execution scopes');
foreach([['decline_detection',$local,2097152],['metadata',[],524288]] as [$service,$report,$max]){
 B::assertFits($service,$report,str_repeat('x',$max));$n++;
 try{B::assertFits($service,$report,str_repeat('x',$max+1));throw new LogicException('budget overflow accepted');}catch(InvalidArgumentException $e){rb($e->getMessage()==='REPORT_TOO_LARGE','one byte beyond limit rejected');}
}
B::assertFits('decline_detection',$local,str_repeat('я',1048576));$n++;
try{B::assertFits('decline_detection',$local,str_repeat('я',1048577));throw new LogicException('UTF8 byte limit bypass');}catch(InvalidArgumentException $e){rb($e->getMessage()==='REPORT_TOO_LARGE','byte count rather than characters');}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Bounded report bytes,exact boundary,UTF8 and unchanged provider/import/other-service budgets']).PHP_EOL;
