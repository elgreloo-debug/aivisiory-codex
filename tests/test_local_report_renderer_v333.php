<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(dirname(__DIR__).'/config/services.json');
$r=$g->renderReport('rep-1',['report_id'=>'rep-1','title'=>'SEO <script>alert(1)</script>','sections'=>[['heading'=>'Findings','body'=>'<img src=x onerror=alert(1)> & text']]]);
assert(($r['result']['section_count']??0)===1);
assert(str_contains($r['result']['html'],'&lt;script&gt;'));
assert(!str_contains($r['result']['html'],'<script>'));
assert(!str_contains($r['result']['html'],'<img'));
assert(($r['result']['pdf_ready']??true)===false);
foreach ([['other',['report_id'=>'rep-1','title'=>'A','sections'=>[['heading'=>'H','body'=>'B']]]],['rep-1',['report_id'=>'rep-1','title'=>'A','sections'=>[['heading'=>'H','body'=>[]]]]]] as [$id,$input]){
 $failed=false;try{$g->renderReport($id,$input);}catch(\DomainException|\InvalidArgumentException $e){$failed=true;}if(!$failed)throw new \RuntimeException('INVALID_REPORT_ACCEPTED');
}
echo "PASS local report preview v333\n";
