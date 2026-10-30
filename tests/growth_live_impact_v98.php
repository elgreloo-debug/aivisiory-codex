<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Growth/LiveImpactService.php';
use AIVisiory\Growth\LiveImpactService as L;
$w=L::windows('2026-09-01',14);if($w['before_start']!=='2026-08-18'||$w['after_end']!=='2026-09-14')throw new RuntimeException('BAD_WINDOWS');
$p=L::payload('2026-08-18','2026-08-31','https://example.org/a');if($p['dimensionFilterGroups'][0]['filters'][0]['expression']!=='https://example.org/a')throw new RuntimeException('BAD_FILTER');
$m=L::metrics(['rows'=>[['clicks'=>5,'impressions'=>100,'position'=>9.2]]]);if($m['clicks']!==5.0||$m['no_data'])throw new RuntimeException('BAD_METRICS');
if(!L::metrics([])['no_data'])throw new RuntimeException('MISSING_DATA_NOT_DETECTED');
foreach([fn()=>L::windows('2026-02-30',14),fn()=>L::windows('2026-09-01',13),fn()=>L::payload('2026-09-01','2026-09-14','file:///etc/passwd'),fn()=>L::metrics(['rows'=>[['clicks'=>10,'impressions'=>2,'position'=>4]]])] as $case){$rejected=false;try{$case();}catch(InvalidArgumentException|RuntimeException $e){$rejected=true;}if(!$rejected)throw new RuntimeException('INVALID_ACCEPTED');}
echo "growth live impact v98: OK\n";
