<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorReportAssembler.php';
use AIVisiory\Seo\FactorReportAssembler;
use AIVisiory\Seo\CanonicalFactorCatalog;
function rejects(callable $call, string $label): void {
 $caught=false;
 try { $call(); } catch (InvalidArgumentException $e) { $caught=true; }
 if (!$caught) throw new RuntimeException('Failed to reject '.$label);
}
$valid=['source'=>'HTML_ONLY','factors'=>['B01'=>['factor_id'=>'B01','status'=>'OBSERVED','source'=>'HTML_ONLY','evidence'=>['title_count'=>1]]]];
$ok=FactorReportAssembler::build($valid);
if ($ok['canonical_total']!==349 || $ok['measured_count']!==1) throw new RuntimeException('Valid evidence failed');
rejects(fn()=>FactorReportAssembler::build(['source'=>'HTTP_CAPTURE','factors'=>[]]),'wrong top-level source');
rejects(fn()=>FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>['A01'=>['factor_id'=>'A01','source'=>'HTTP_CAPTURE','status'=>'OBSERVED']]]),'HTTP impersonation');
rejects(fn()=>FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>['B01'=>['factor_id'=>'B01','status'=>'OBSERVED','source'=>'HTML_ONLY','evidence'=>'forged']]]),'malformed evidence');
$registry=CanonicalFactorCatalog::load(__DIR__.'/../config/factors.json');
rejects(fn()=>CanonicalFactorCatalog::report($registry,['factors'=>['B01'=>['factor_id'=>'B01','status'=>'OBSERVED','source'=>'UNKNOWN','evidence'=>[]]]]),'unknown source');
echo "PASS factor source boundary v320\n";
