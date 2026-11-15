<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/PdfBudget.php';
use AIVisiory\ServiceWorkbench\{ReportBudget as R,PdfBudget as P};
$n=0;function cb(bool $v):void{global $n;if(!$v)throw new RuntimeException('budget '.$n);$n++;}
$c=['service'=>'decline_detection','source'=>'USER_SUPPLIED_DATA','version'=>'decline-content-daily-20261115','detail'=>['content_context'=>[]]];
cb(R::limit('decline_detection',$c)===6291456);cb(P::limit($c)===25000);
R::assertFits('decline_detection',$c,str_repeat('x',6291456));$n++;P::assertFits($c,25000);$n++;
foreach([['source'=>'USER_IMPORTED_AI'],['service'=>'metadata'],['version'=>'unknown']] as $change){$r=array_replace($c,$change);cb(R::limit('decline_detection',$r)===524288);cb(P::limit($r)===5000);}
cb(R::limit('decline_detection',$c,true)===524288);$provider=$c;$provider['detail']['provider_execution']=[];cb(P::limit($provider)===5000);
try{R::assertFits('decline_detection',$c,str_repeat('x',6291457));throw new LogicException('overflow');}catch(InvalidArgumentException $e){cb($e->getMessage()==='REPORT_TOO_LARGE');}
try{P::assertFits($c,25001);throw new LogicException('overflow');}catch(InvalidArgumentException $e){cb($e->getMessage()==='PDF_TOO_LARGE');}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Exact content byte/line budgets and+1;provider/other scope isolation']).PHP_EOL;
