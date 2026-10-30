<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$count=0;
foreach (['metadata','images','content','mobile','schema'] as $id) {
 try {$gateway->executeLocal($id,['url'=>'https://example.org','html'=>[]]);throw new RuntimeException('Accepted empty array: '.$id);}
 catch (InvalidArgumentException $e) {if(!in_array($e->getMessage(),['MISSING_INPUT:html','INVALID_HTML'],true))throw $e;$count++;}
}
$api=file_get_contents(__DIR__.'/../public/api/local_analyze.php');
if(!str_contains($api,'strlen($raw)>1100000'))throw new RuntimeException('Raw body length guard absent');
$count++;
$analyzer=file_get_contents(__DIR__.'/../src/Services/LocalPageAnalyzer.php');
if(!str_contains($analyzer,'//body//script | //body//style'))throw new RuntimeException('Non-visible content exclusion absent');
$count++;
echo "PASS $count local hardening assertions\n";
