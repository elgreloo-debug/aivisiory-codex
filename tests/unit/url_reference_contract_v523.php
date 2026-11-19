<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Crawl/UrlReference.php';
use AIVisiory\Crawl\UrlReference as U;
$n=0;
$equal=static function(string $actual,string $expected)use(&$n):void{if($actual!==$expected)throw new RuntimeException("Expected {$expected}, got {$actual}");$n++;};
$reject=static function(callable $fn)use(&$n):void{try{$fn();throw new RuntimeException('Invalid reference accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_REFERENCE')throw $e;$n++;}};
$equal(U::absolute('https://EXAMPLE.com:443/a/./b/../c?x=1'),'https://example.com/a/c?x=1');
$equal(U::absolute('http://example.com:80'),'http://example.com/');
$equal(U::origin('https://EXAMPLE.com:8443/a'),'https://example.com:8443');
$equal(U::resolve('https://example.com/a/b','../c'),'https://example.com/c');
$equal(U::resolve('https://example.com/a/b?x=1','?y=2'),'https://example.com/a/b?y=2');
$equal(U::resolve('https://example.com/a/b','//other.example/c'),'https://other.example/c');
foreach(['javascript:alert(1)','file:///etc/passwd','https://user:pass@example.com/','https://example.com/a b',"https://example.com/\0"] as $bad)$reject(static fn()=>U::absolute($bad));
$reject(static fn()=>U::resolve('https://example.com/','javascript:alert(1)'));
echo 'PASS '.$n." URL reference assertions\n";
