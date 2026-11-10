<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
use AIVisiory\ServiceWorkbench\LargeDataset as D;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];$n=0;
function ln(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException($label);}
function lnDeny(callable $call,string $code):void{try{$call();throw new LogicException('unexpected success '.$code);}catch(RuntimeException|DomainException|InvalidArgumentException $e){ln($e->getMessage()===$code,'expected '.$code.' got '.$e->getMessage());}}
$cases=json_decode(file_get_contents(__DIR__.'/../fixtures/p1_input_modes_20261106/extra.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
$hash=str_repeat('a',64);putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
try{
 foreach(['gsc','ga4'] as $service){
  $header=$cases[$service.'/native_envelope']['input'];$rows=$header['response']['rows'];$header['response']['rows']=[];
  // Provider rowCount deliberately exceeds the supplied file: never promote coverage.
  $header['response']['rowCount']=count($rows)+10;
  $meta=$header['period']+['native'=>['header'=>$header,'rows'=>count($rows)]];if($service==='ga4')$meta['currency']='KWD';
  $create=fn(array $m)=>D::create($db,$t,$u,$p,$service,$m,$hash,bin2hex(random_bytes(16)));
  $s=$create($meta);$id=$s['id'];$payload=['header'=>$header,'rows'=>[$rows[0]],'file_rows'=>count($rows)];
  lnDeny(fn()=>D::append($db,$t,$u,$p,$id,0,[['date'=>'2026-10-20']]),'NATIVE_CHUNK_REQUIRED');
  lnDeny(fn()=>D::appendNative($db,$t,$u,$p,$id,1000,$payload),'IMPORT_CHUNK_LIMIT');
  $bad=$payload;$bad['header']['request_context']['property']=$service==='gsc'?'sc-domain:elsewhere.org':'properties/999';lnDeny(fn()=>D::appendNative($db,$t,$u,$p,$id,0,$bad),'NATIVE_MANIFEST_MISMATCH');
  $bad=$payload;$bad['unexpected']=true;lnDeny(fn()=>D::appendNative($db,$t,$u,$p,$id,0,$bad),'INVALID_NATIVE_MANIFEST');
  lnDeny(fn()=>D::appendNative($db,$t,$f->other,$p,$id,0,$payload),'LARGE_DATASET_NOT_FOUND');
  lnDeny(fn()=>D::appendNative($db,$t,$u,$f->projects[1],$id,0,$payload),'LARGE_DATASET_NOT_FOUND');
  // Simulate an already consumed byte budget in this disposable fixture only.
  $db->prepare('UPDATE large_datasets SET byte_count=? WHERE id=?')->execute([33554432,$id]);
  lnDeny(fn()=>D::appendNative($db,$t,$u,$p,$id,0,$payload),'IMPORT_TOTAL_LIMIT');ln(D::status($db,$t,$u,$p,$id)['rows']===0,'byte quota rejection atomic');
  $db->prepare('UPDATE large_datasets SET byte_count=0 WHERE id=?')->execute([$id]);
  $s=D::appendNative($db,$t,$u,$p,$id,0,$payload);ln($s['rows']===1,'first native chunk persisted');ln(D::appendNative($db,$t,$u,$p,$id,0,$payload)['replayed'],'native replay');
  if($service==='gsc'){
   lnDeny(fn()=>D::finish($db,$t,$u,$p,$id,1,1,$hash),'NATIVE_FILE_INCOMPLETE');ln(D::status($db,$t,$u,$p,$id)['state']==='OPEN','premature finish rolled back');
   $payload['rows']=[$rows[1]];D::appendNative($db,$t,$u,$p,$id,1,$payload);
  }
  lnDeny(fn()=>D::appendNative($db,$t,$u,$p,$id,count($rows),$payload),'NATIVE_ROW_COUNT_MISMATCH');
  D::finish($db,$t,$u,$p,$id,count($rows),count($rows),$hash);$sum=D::summary($db,$t,$u,$p,$id);$m=$sum['metrics'];
  ln($sum['source_context']['complete']===false&&!$sum['independently_verified'],'incomplete source and provenance retained');
  ln(count(D::rows($db,$t,$u,$p,$id)['rows'])===count($rows),'all native rows retained');
  ln(D::rows($db,$t,$u,$p,$id)['source_context']===$sum['source_context'],'row view source context retained');
  ln(D::groups($db,$t,$u,$p,$id,$service==='gsc'?'query':'channel')['source_context']===$sum['source_context'],'group view source context retained');
  ln(D::factors($db,$t,$u,$p,$id)['source_context']===$sum['source_context'],'factor view source context retained');

  $factors=D::factors($db,$t,$u,$p,$id)['factors'];$factor=$factors[$service==='gsc'?'K01':'H31'];ln($factor['evidence']['source_context']['complete']===false&&!$factor['evidence']['provider_independently_verified'],'factor source limitations retained');
  if($service==='gsc')ln($m['clicks']===5&&$m['impressions']===400&&$m['ctr']===0.0125&&$m['position']===7.0,'independent GSC oracle');
  else ln($m['sessions']===100&&$m['conversions']===3&&$m['revenue_cents']===1234&&$m['conversion_rate']===null,'independent KWD oracle; events are not sessions');
  D::erase($db,$t,$u,$p,$id);
  $bad=$meta;$bad['native']['rows']=50001;lnDeny(fn()=>$create($bad),'INVALID_INTEGER');
 }
 $s=D::create($db,$t,$u,$p,'gsc',['start'=>'2026-10-01','end'=>'2026-10-31'],$hash,bin2hex(random_bytes(16)));lnDeny(fn()=>D::appendNative($db,$t,$u,$p,$s['id'],0,$payload),'NATIVE_MANIFEST_REQUIRED');
 echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Native server persistence; synthetic supplied envelopes, no provider verification'])."\n";
}finally{$f->cleanup();}
