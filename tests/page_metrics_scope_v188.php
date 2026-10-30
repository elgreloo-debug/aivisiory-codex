<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
require_once __DIR__.'/../src/Google/PageMetricsScope.php';
use AIVisiory\Google\PageMetricsScope;
function ensure(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$url='https://example.org/category/page?ref=a';
$g=PageMetricsScope::gsc($url,'2026-09-01','2026-09-28');
ensure($g['dimensionFilterGroups'][0]['filters'][0]['expression']===$url,'GSC exact URL');
ensure($g['dimensionFilterGroups'][0]['filters'][0]['operator']==='equals','GSC exact filter');
$a=PageMetricsScope::ga4($url,'2026-09-01','2026-09-28');
$f=$a['dimensionFilter']['andGroup']['expressions'];
ensure($f[0]['filter']['fieldName']==='hostName'&&$f[0]['filter']['stringFilter']['value']==='example.org','GA4 host');
ensure($f[1]['filter']['stringFilter']['value']==='/category/page?ref=a','GA4 landing page');
foreach(['javascript:alert(1)','https://user:pass@example.org/','https://example.org/#fragment','https://example.org/a b'] as $bad){try{PageMetricsScope::gsc($bad,'2026-09-01','2026-09-28');throw new RuntimeException('Accepted invalid URL');}catch(InvalidArgumentException $e){}}
try{PageMetricsScope::ga4($url,'2026-09-29','2026-09-01');throw new RuntimeException('Accepted reverse dates');}catch(InvalidArgumentException $e){}
echo "PASS page-specific GSC/GA4 request contracts\n";
