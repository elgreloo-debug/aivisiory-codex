<?php
declare(strict_types=1);
require_once __DIR__.'/support/ApacheRouteParity.php';
$r=['path'=>'/blog-sitemap.xml','script'=>'public/blog-sitemap.php'];$n=0;
foreach(['^blog-sitemap\\.xml/?$','^blog\\-sitemap\\.xml/?$'] as $pattern){ApacheRouteParity::assertRoute('RewriteRule '.$pattern.' blog-sitemap.php [END,NC]',$r);$n++;}
foreach(['RewriteRule ^blog-sitemap.xml/?$ blog-sitemap.php [END,NC]','RewriteRule .* blog-sitemap.php [END,NC]','RewriteRule ^blog-sitemap\\.xml/?$ other.php [END,NC]','RewriteRule ^blog-sitemap\\.xml/?$ blog-sitemap.php [L,NC]'] as $bad){try{ApacheRouteParity::assertRoute($bad,$r);throw new LogicException('BAD_RULE_ACCEPTED');}catch(RuntimeException $e){$n++;}}
$r=['path'=>'/reports/{id}','script'=>'public/report.php'];ApacheRouteParity::assertRoute('RewriteRule ^reports/([1-9][0-9]*)/?$ report.php [END,NC]',$r);$n++;
try{ApacheRouteParity::assertRoute('RewriteRule ^reports/([0-9]+)/?$ report.php [END,NC]',$r);throw new LogicException('ZERO_ID_ACCEPTED');}catch(RuntimeException $e){$n++;}
echo json_encode(['status'=>'PASS','checks'=>$n]).PHP_EOL;
