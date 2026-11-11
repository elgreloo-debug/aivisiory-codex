<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqQuoteConsent.php';
use AIVisiory\AI\GroqQuoteConsent as C;
$n=0;function qc(bool $ok):void{global $n;$n++;if(!$ok)throw new RuntimeException('consent assertion');}function qcReject(callable $fn):void{try{$fn();throw new LogicException('unbound consent accepted');}catch(DomainException $e){qc(true);}}
$j=['id'=>str_repeat('a',32),'tenant_id'=>1,'project_id'=>2,'user_id'=>3];$s=['quote'=>['client_price_cents'=>20,'currency'=>'USD'],'request_sha256'=>str_repeat('b',64),'facts'=>[['field'=>'value','value'=>10]]];$secret=str_repeat('s',64);$t=C::issue($j,$s,200,$secret);C::verify($t,$j,$s,199,$secret);qc(true);qcReject(fn()=>C::verify($t,$j,$s,200,$secret));qcReject(fn()=>C::verify($t,$j,$s,199,str_repeat('x',64)));
foreach(['tenant_id','project_id','user_id','id'] as $field){$bad=$j;$bad[$field]=$field==='id'?str_repeat('c',32):99;qcReject(fn()=>C::verify($t,$bad,$s,199,$secret));}
foreach(['price','request','facts'] as $what){$bad=$s;if($what==='price')$bad['quote']['client_price_cents']=21;if($what==='request')$bad['request_sha256']=str_repeat('d',64);if($what==='facts')$bad['facts'][0]['value']=11;qcReject(fn()=>C::verify($t,$j,$bad,199,$secret));}
C::verify($t,$j,array_reverse($s,true),199,$secret);qc(true);qcReject(fn()=>C::verify($t.'x',$j,$s,199,$secret));
echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'HMAC identity,full quote/facts/request binding,expiry,MySQL-style object key reordering'])."\n";
