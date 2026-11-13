<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/PdfBudget.php';
use AIVisiory\ServiceWorkbench\PdfBudget as B;
$r=['service'=>'decline_detection','source'=>'USER_SUPPLIED_DATA','version'=>'decline-strict-input-20261113'];$n=0;
function pb(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
pb(B::limit($r)===25000,'current local decline');
$legacy=array_replace($r,['version'=>'decline-safe-integers-20261113']);pb(B::limit($legacy)===25000,'previous accepted local decline PDF budget retained');pb(B::limit($legacy+['detail'=>['provider_execution'=>[]]])===5000,'legacy exception excludes provider');
$advice=array_replace($r,['version'=>'decline-evidence-advice-20261113']);pb(B::limit($advice)===25000,'previous advice PDF budget retained');pb(B::limit($advice+['detail'=>['provider_execution'=>[]]])===5000,'advice legacy excludes provider');
foreach([[],array_replace($r,['service'=>'metadata']),array_replace($r,['source'=>'USER_IMPORTED_AI']),array_replace($r,['version'=>'groq-imported-review-20261111-all']),$r+['detail'=>['provider_execution'=>[]]]] as $other)pb(B::limit($other)===5000,'other scopes unchanged');
foreach([[$r,25000],[[],5000]] as [$report,$max]){
 B::assertFits($report,$max);$n++;
 try{B::assertFits($report,$max+1);throw new LogicException('unbounded PDF');}catch(InvalidArgumentException $e){pb($e->getMessage()==='PDF_TOO_LARGE','one line beyond budget');}
}
try{B::assertFits($r,-1);throw new LogicException('negative lines');}catch(InvalidArgumentException $e){pb($e->getMessage()==='PDF_TOO_LARGE','invalid size');}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Scoped PDF line bounds,exact boundary,provider/import/other-service isolation']).PHP_EOL;
