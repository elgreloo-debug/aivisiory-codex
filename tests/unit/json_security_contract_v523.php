<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Input.php';
use AIVisiory\ServiceWorkbench\Input;
$n=0;
$pass=static function(bool $ok,string $name)use(&$n):void{if(!$ok)throw new RuntimeException($name);$n++;};
$reject=static function(callable $fn,string $error)use(&$n):void{try{$fn();throw new RuntimeException('Accepted forbidden payload');}catch(InvalidArgumentException $e){if($e->getMessage()!==$error)throw new RuntimeException('Unexpected '.$e->getMessage());$n++;}};
$decode=static function(string $json):array{$data=json_decode($json,true,32,JSON_THROW_ON_ERROR);if(!is_array($data))throw new InvalidArgumentException('INVALID_JSON_ROOT');Input::clean($data);return $data;};
$pass($decode('{"project":{"site":"https://example.org","count":1,"enabled":true,"null":null}}')['project']['count']===1,'valid nested JSON');
foreach(['password','api_key','access_token','refresh_token','authorization','cookie','client_secret','private_key'] as $field){
 $reject(static fn()=> $decode('{"nested":{"'.$field.'":"secret"}}'),'SECRET_FIELD_NOT_ALLOWED');
}
$reject(static fn()=> $decode('{"nested":{"  ReFrEsH_ToKeN  ":"secret"}}'),'SECRET_FIELD_NOT_ALLOWED');
$reject(static fn()=> $decode('{"nested":{"AUTHORIZATION":"Bearer x"}}'),'SECRET_FIELD_NOT_ALLOWED');
$reject(static fn()=> $decode('{"items":[{"cookie":"secret"}]}'),'SECRET_FIELD_NOT_ALLOWED');
$reject(static fn()=> $decode('"scalar"'),'INVALID_JSON_ROOT');
$reject(static fn()=> $decode('null'),'INVALID_JSON_ROOT');
$reject(static fn()=> $decode('{"x":{},"y":{"z":{"q":{"t":{"r":{"s":{"a":{"b":{"c":{"d":{"e":{"f":{"g":{"h":{"i":{"j":{"k":1}}}}}}}}}}}}}}}}}}'),'INPUT_DEPTH');
try{$decode('{"broken":');throw new RuntimeException('Malformed JSON accepted');}catch(JsonException $e){$n++;}
$pass(json_encode($decode('{"x":[1,2,3]}'),JSON_THROW_ON_ERROR)==='{"x":[1,2,3]}','JSON roundtrip');
echo 'PASS '.$n." JSON security assertions\n";
