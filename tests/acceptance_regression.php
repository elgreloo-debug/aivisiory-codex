<?php
declare(strict_types=1);
use AIVisiory\Verification\AcceptanceRegression as Guard;
require_once __DIR__.'/../scripts/AcceptanceRegression.php';
$gate=['status'=>'PASS'];
$old=['object'=>'factor/B27','gates'=>['source'=>$gate,'test'=>$gate]];
$new=$old;
$new['gates']['view']=$gate;
Guard::gates('factor/B27',$old,$new);
$baseline=['baseline'=>'matrix','baseline_sha256'=>str_repeat('a',64),'overrides'=>['copy'=>['status'=>'COMPLETE_LOCAL']]];
$extended=$baseline;
$extended['overrides']['load']=['status'=>'COMPLETE_LOCAL'];
Guard::general($baseline,$extended);
unset($new['gates']['source'],$extended['overrides']['copy']);
$invalid=[
    fn()=>Guard::gates('factor/B27',$old,$new),
    fn()=>Guard::gates('factor/B27',$old,['object'=>'factor/C22']+$old),
    fn()=>Guard::gates('factor/B27',$old,['gates'=>['test'=>$gate,'source'=>['status'=>'PENDING']]]+$old),
    fn()=>Guard::general($baseline,$extended),
    fn()=>Guard::general($baseline,['baseline'=>'other']+$baseline),
    fn()=>Guard::general($baseline,['baseline_sha256'=>str_repeat('b',64)]+$baseline),
    fn()=>Guard::general($baseline,['overrides'=>['copy'=>['status'=>'OPEN']]]+$baseline)
];
foreach($invalid as $i=>$case){
    try{$case();}catch(RuntimeException){continue;}
    throw new RuntimeException("Undetected regression $i");
}
echo "PASS 2 extensions and 7 rejected acceptance regressions\n";
