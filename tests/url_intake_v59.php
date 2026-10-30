<?php
declare(strict_types=1);require_once __DIR__.'/../src/Dashboard/UrlIntake.php';
use AIVisiory\Dashboard\UrlIntake;
function check59(bool $condition,string $label):void {if(!$condition)throw new RuntimeException($label);}
$p=UrlIntake::preview(['https://example.com/a','https://example.com/a','/b','https://evil.com/','http://blog.example.com/c','http://127.0.0.1/'], 'example.com');
check59($p['count']===3,'valid count');check59(count($p['duplicates'])===1,'duplicates');check59(count($p['invalid'])===2,'invalid');
check59(UrlIntake::normalize('/x','example.com')==='https://example.com/x','relative');
foreach(['https://example.com:8080/x','https://example.com@evil.com','ftp://example.com/a','https://example.com/a#fragment'] as $bad){try{UrlIntake::normalize($bad,'example.com');throw new RuntimeException('Accepted unsafe URL: '.$bad);}catch(InvalidArgumentException $ok){}}
echo "URL intake v59 OK\n";
