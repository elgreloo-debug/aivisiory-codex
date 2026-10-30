<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
use AIVisiory\Security\Security;
$valid=['application/json','application/json; charset=utf-8','APPLICATION/JSON; CHARSET="UTF-8"',' application/json '];
$invalid=[null,'','text/plain','application/x-www-form-urlencoded','application/jsonp','application/json; charset=iso-8859-1','application/json; boundary=foo','application/json, text/plain',[], 'application/json; charset=utf-8; boundary=x'];
$n=0;
foreach($valid as $v){Security::requireJsonContentType($v);$n++;}
foreach($invalid as $v){try{Security::requireJsonContentType($v);throw new Exception('Accepted invalid content type: '.json_encode($v));}catch(InvalidArgumentException $e){$n++;}}
echo "PASS: $n JSON media type assertions\n";
