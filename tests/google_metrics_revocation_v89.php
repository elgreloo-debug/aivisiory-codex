<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
use AIVisiory\Google\GoogleMetrics;
$src=file_get_contents(__DIR__.'/../src/Google/GoogleMetrics.php');
foreach(['$current=self::binding($db,$tenant,$user,$project,$type);',"GOOGLE_BINDING_CHANGED",'hash_equals((string)$binding['] as $guard){
 if(strpos($src,$guard)===false){fwrite(STDERR,"Missing post-fetch guard: $guard\n");exit(1);}
}
if(GoogleMetrics::summarize('GSC',[['clicks'=>4,'impressions'=>20,'position'=>3]])['ctr']!==20.0){exit(1);}
if(GoogleMetrics::priorDates('2026-10-21',7)!==['2026-10-14','2026-10-20']){exit(1);}
echo "v89 Google metrics revocation guards and metrics unit tests: OK\n";
