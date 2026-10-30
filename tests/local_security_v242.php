<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$ok=0;
foreach(['https://user:secret@example.org/path','https://user@example.org/path',"https://example.org/\npath"] as $url){
 try{$g->executeLocal('keyword_recommendations',['url'=>$url,'topic'=>'Test']);throw new RuntimeException('unsafe URL accepted');}
 catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_URL')throw $e;$ok++;}
}
$r=$g->executeLocal('keyword_recommendations',['url'=>'https://example.org/','topic'=>'SEO']);
if(($r['service']??'')!=='keyword_recommendations')throw new RuntimeException('valid URL rejected');$ok++;
try{$g->executeLocal('keyword_recommendations',['url'=>'https://example.org/','topic'=>"bad\0topic"]);throw new RuntimeException('invalid topic accepted');}
catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_TOPIC')throw $e;$ok++;}
echo "PASS $ok URL and topic security checks\n";
