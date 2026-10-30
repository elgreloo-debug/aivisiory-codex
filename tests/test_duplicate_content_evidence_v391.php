<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
$gateway=new OfflineServiceGateway(dirname(__DIR__).'/config/services.json');
$text='First second third fourth fifth sixth seventh eighth ninth tenth eleventh twelfth thirteenth';
$result=$gateway->evaluateDuplicateContent('https://example.org/a',$text,[
 ['url'=>'https://example.org/b','text'=>$text],
 ['url'=>'https://example.org/c','text'=>'Different words about a completely separate topic and independent research without any overlap']
]);
check($result['factor_id']==='B20'&&$result['factor_status']==='NEEDS_REVIEW','B20 match');
check($result['result']['comparisons'][0]['exact_normalized_text_match']===true,'exact');
check($result['result']['comparisons'][1]['review_candidate']===false,'different');
check($gateway->evaluateDuplicateContent('https://example.org/a','short text',[['url'=>'https://example.org/b','text'=>'short text']])['factor_status']==='NOT_MEASURED','short');
foreach([
 [['url'=>'https://example.org/a','text'=>$text]],
 [['url'=>'https://example.org/b','text'=>$text],['url'=>'https://example.org/b/','text'=>$text]],
 [['url'=>'https://user:pass@evil.org','text'=>$text]],
 [['url'=>'https://example.org/b','text'=>str_repeat('x',200001)]],
] as $pages){$failed=false;try{$gateway->evaluateDuplicateContent('https://example.org/a',$text,$pages);}catch(InvalidArgumentException $e){$failed=true;}check($failed,'reject invalid');}
echo "PASS duplicate content evidence v391\n";
