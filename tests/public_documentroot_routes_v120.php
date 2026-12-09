<?php
declare(strict_types=1);
require_once __DIR__.'/support/ApacheRouteParity.php';
$root=dirname(__DIR__);
$registry=json_decode((string)file_get_contents($root.'/config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
$rules=(string)file_get_contents($root.'/public/.htaccess');
assert(str_contains($rules,'RewriteRule \.php$ - [F,END,NC]'));
assert(str_contains($rules,'RewriteRule ^ router.php [END,QSA]'));
assert(str_contains($rules,'RewriteRule ^$ router.php [END]'));
assert(str_contains((string)file_get_contents($root.'/.htaccess'),'RewriteRule ^$ public/router.php [END]'));
foreach($registry['routes'] as $r){
 $pattern=preg_quote(ltrim($r['path'],'/'),'~');
 if(str_contains($pattern,'\\{id\\}'))$pattern=str_replace('\\{id\\}','([1-9][0-9]*)',$pattern);
 if(str_contains($pattern,'\\{dataset\\}'))$pattern=str_replace('\\{dataset\\}','([a-z0-9_-]+)',$pattern);
 $expected='RewriteRule ^'.$pattern.'/?$ '.substr($r['script'],7).' [END,NC]';
 ApacheRouteParity::assertRoute($rules,$r);
}
assert(str_contains($rules,'^admin/login/?$ platform-admin/login.php [END,NC]'));
assert(str_contains($rules,'^api/ai/offline\-demo/?$ ai_offline_demo.php [END,NC]'));
assert(str_contains($rules,'^project\\-seo\\-comparison/?$ project_seo_comparison.php [END,NC]'));
assert(str_contains($rules,'^project\\-seo\\-comparison\\-report/?$ project_seo_comparison_report.php [END,NC]'));
echo 'v120 public DocumentRoot route parity OK: '.count($registry['routes'])." routes\n";
