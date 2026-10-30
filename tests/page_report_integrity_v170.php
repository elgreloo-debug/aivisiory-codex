<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportIntegrity.php';
use AIVisiory\Seo\PageReportIntegrity;
$valid=['source'=>'LIVE_HTML','url'=>'https://example.org/a','http_status'=>200,'checks'=>[['id'=>'title','status'=>'PASS','evidence'=>'ok']],'issues'=>0,'passed'=>1,'checks_total'=>1];
PageReportIntegrity::validate($valid);
$bad=['ftp://example.org/a','https://user:pass@example.org/','https://example.org:99999/','http://127.0.0.1/','https://example.org/#fragment'];
foreach($bad as $url){$r=$valid;$r['url']=$url;try{PageReportIntegrity::validate($r);throw new RuntimeException('ACCEPTED '.$url);}catch(InvalidArgumentException $e){}}
echo 'PASS: 5 disallowed report URL forms rejected'.PHP_EOL;
