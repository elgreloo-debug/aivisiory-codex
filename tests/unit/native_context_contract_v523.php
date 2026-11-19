<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/NativeImport.php';
use AIVisiory\ServiceWorkbench\NativeImport;
$n=0;
$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
$reject=static function(callable $fn,string $expected)use(&$n):void{try{$fn();throw new RuntimeException('Invalid context accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!==$expected)throw new RuntimeException('Expected '.$expected.', got '.$e->getMessage());$n++;}};
$context=NativeImport::context(['dimensions'=>['query','date','page']]);
$check($context['dimensions']===['date','page','query'],'canonical dimension order');
$reject(static fn()=>NativeImport::context(['dimensions'=>['date',7]]),'INVALID_SOURCE_CONTEXT');
$reject(static fn()=>NativeImport::context(['dimensions'=>['date','date']]),'INVALID_SOURCE_CONTEXT');
$reject(static fn()=>NativeImport::context(['dimensions'=>['date'=>true]]),'INVALID_SOURCE_CONTEXT');
$reject(static fn()=>NativeImport::context(['timezone'=>'Invalid/Timezone']),'INVALID_SOURCE_TIMEZONE');
$reject(static fn()=>NativeImport::context(['complete'=>'yes']),'INVALID_SOURCE_CONTEXT');
$reject(static fn()=>NativeImport::context(['filters'=>'invalid']),'INVALID_SOURCE_FILTERS');
$reject(static fn()=>NativeImport::context(['access_token'=>'secret']),'SECRET_FIELD_NOT_ALLOWED');
$check(NativeImport::context(['complete'=>false])['complete']===false,'explicit incomplete source');
echo 'PASS '.$n." native JSON context assertions\n";
