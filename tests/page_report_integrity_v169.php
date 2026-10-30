<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportIntegrity.php';
use AIVisiory\Seo\PageReportIntegrity;
$valid=['source'=>'LIVE_HTML','url'=>'https://example.org/','http_status'=>200,'checks'=>[['id'=>'title','status'=>'PASS','evidence'=>'title'],['id'=>'h1','status'=>'ISSUE','evidence'=>'missing']],'issues'=>1,'passed'=>1,'checks_total'=>2];
PageReportIntegrity::validate($valid);$cases=0;
foreach([
 static function($r){$r['issues']=0;return $r;},
 static function($r){$r['checks'][]=$r['checks'][0];$r['checks_total']=3;$r['passed']=2;return $r;},
 static function($r){$r['checks'][0]['status']='UNKNOWN';return $r;},
 static function($r){$r['source']='DEMO';return $r;},
 static function($r){$r['url']='not a URL';return $r;},
 static function($r){$r['checks'][0]['evidence']=null;return $r;},
 static function($r){$r['http_status']=700;return $r;},
 static function($r){$r['checks']=[];$r['checks_total']=0;$r['issues']=0;$r['passed']=0;return $r;},
] as $mutate){$cases++;try{PageReportIntegrity::validate($mutate($valid));throw new RuntimeException('ACCEPTED_INVALID_REPORT:'.$cases);}catch(InvalidArgumentException $expected){}}
echo 'PASS: valid report + '.$cases." invalid reports rejected\n";
