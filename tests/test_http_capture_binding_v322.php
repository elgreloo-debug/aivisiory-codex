<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HttpCaptureBinding.php';
use AIVisiory\Seo\HttpCaptureBinding;
$valid=['source'=>'HTTP_CAPTURE','responses'=>[['status'=>301,'url'=>'https://example.org/old','headers'=>['Location'=>'/new']],['status'=>200,'url'=>'https://EXAMPLE.org:443/new','headers'=>[]]]];
HttpCaptureBinding::assertMatches($valid,'https://example.org/new',200);
foreach ([
 [$valid,'https://other.org/new',200],
 [$valid,'https://example.org/new',404],
 [array_replace($valid,['source'=>'HTML_ONLY']),'https://example.org/new',200],
 [array_replace($valid,['responses'=>[]]),'https://example.org/new',200],
] as [$capture,$url,$status]) {
 try {HttpCaptureBinding::assertMatches($capture,$url,$status);throw new RuntimeException('BAD_CAPTURE_ACCEPTED');}
 catch (\DomainException|\InvalidArgumentException $expected) {}
}
echo "PASS HTTP capture binding v322\n";
