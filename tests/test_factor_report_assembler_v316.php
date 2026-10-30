<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorReportAssembler.php';
use AIVisiory\Seo\FactorReportAssembler;
function check(bool $v,string $m):void {if(!$v)throw new RuntimeException($m);}
$html=['source'=>'HTML_ONLY','factors'=>['B01'=>['factor_id'=>'B01','status'=>'OBSERVED','source'=>'HTML_ONLY','evidence'=>['title_count'=>1]]]];
$r=FactorReportAssembler::build($html);
check($r['canonical_total']===349,'count');
check(count($r['factors'])===349,'entries');
check($r['measured_count']===1,'measured');
check($r['factors']['B01']['status']==='OBSERVED','html status');
check($r['factors']['A01']['status']==='NOT_MEASURED','http cannot be inferred');
$http=['source'=>'HTTP_CAPTURE','responses'=>[['status'=>200,'url'=>'https://example.org/','headers'=>[]]]];
$r=FactorReportAssembler::build($html,$http);
check($r['factors']['A01']['status']==='OBSERVED','http evidence');
check($r['factors']['C04']['status']==='NOT_MEASURED','timing not inferred');
check($r['measured_count']>1,'combined');
try {FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>['A01'=>['factor_id'=>'A01','status'=>'OBSERVED','source'=>'HTML_ONLY','evidence'=>[]]]],$http);throw new RuntimeException('collision accepted');}catch(DomainException $e){check($e->getMessage()==='FACTOR_SOURCE_COLLISION','collision error');}
echo "PASS factor report assembler v316\n";
