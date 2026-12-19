<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ProviderResponseNormalizer.php';
use AIVisiory\Platform\ProviderResponseNormalizer as Wire;
$bad=[
 'google_gsc'=>['[]','{"rows":null}','{"rows":{}}','{"rows":[[]]}','{"rows":[false]}'],
 'google_ga4'=>['[]','{"rows":null}','{"rows":{"0":{}}}','{"rows":[{}],"rowCount":0}','{"rowCount":"1"}'],
 'pagespeed'=>['{"lighthouseResult":null}','{"lighthouseResult":[]}'],
 'dataforseo'=>['{"status_code":"20000oops","tasks":[{"status_code":20000}]}',
     '{"status_code":20000,"tasks":[{"status_code":"20000oops"}]}',
     '{"status_code":20000,"tasks":[]}','{"status_code":20000,"tasks":{"0":{"status_code":20000}}}'],
];
foreach($bad as $provider=>$cases)foreach($cases as $json){
    try{Wire::normalize($provider,200,$json);throw new RuntimeException("Accepted $provider $json");}
    catch(UnexpectedValueException $e){}
}
if(!Wire::normalize('google_ga4',200,'{"rowCount":100,"rows":[{}]}')['ok'])throw new RuntimeException('Paged response');
if(Wire::normalize('google_gsc',200,'{"error":null}')['ok'])throw new RuntimeException('Error envelope');
echo "PASS 16 malformed responses, pagination and error envelope\n";
