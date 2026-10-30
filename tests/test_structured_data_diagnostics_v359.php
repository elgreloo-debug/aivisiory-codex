<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/StructuredDataDiagnostics.php';
use AIVisiory\Seo\StructuredDataDiagnostics as S;
function check(bool $v,string $name):void{if(!$v)throw new RuntimeException($name);}
$r=S::inspect(['{"@context":"https://schema.org","@graph":[{"@type":"Article","headline":"News"},{"@type":"Person","name":"Author"}]}','{invalid','{"@type":"Product","offers":{"@type":"Offer"}}']);
check($r['blocks']===3&&$r['valid_json']===2&&$r['invalid_json']===1,'counts');
check($r['entities']===4,'entities');
check($r['types']===['Article','Offer','Person','Product'],'types');
check(in_array('CONTEXT_MISSING',array_column($r['issues'],'code'),true),'context warning');
check(in_array('INVALID_JSON',array_column($r['issues'],'code'),true),'invalid json warning');
try{S::inspect([str_repeat('a',262145)]);throw new RuntimeException('size not blocked');}catch(InvalidArgumentException $e){}
try{S::inspect(array_fill(0,101,'{}'));throw new RuntimeException('count not blocked');}catch(InvalidArgumentException $e){}
echo "PASS structured data diagnostics v359\n";
