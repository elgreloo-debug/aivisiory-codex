<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/UrlIntake.php';
use AIVisiory\Dashboard\UrlIntake;
set_error_handler(static function(int $severity,string $message):never {throw new ErrorException($message,0,$severity);});
$ok=UrlIntake::normalize('https://example.com/ok','example.com');if($ok!=='https://example.com/ok')throw new RuntimeException('URL_NORMALIZE');
foreach (["https://example.com/a\\b", "https://example.com/a\tb", "https://example.com/a\nb"] as $bad) {
 try {UrlIntake::normalize($bad,'example.com');throw new RuntimeException('UNSAFE_ACCEPTED');}catch(InvalidArgumentException $expected){}
}
$preview=UrlIntake::preview(['/one','/one','https://other.example/b'],'example.com');if($preview['count']!==1||count($preview['duplicates'])!==1||count($preview['invalid'])!==1)throw new RuntimeException('PREVIEW');
echo "audit_regression_v83 PASS\n";
