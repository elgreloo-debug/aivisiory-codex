<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/NativeLargeImportFile.php';
require_once __DIR__.'/fixtures/import_chunk_precision_20261123.php';
use AIVisiory\ServiceWorkbench\{LargeImportFile as F,NativeLargeImportFile as N};
use AIVisiory\Serialization\Json;
$old=ini_get('serialize_precision');$dir=sys_get_temp_dir().'/chunk-precision-'.bin2hex(random_bytes(8));mkdir($dir,0700);$n=0;
$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new RuntimeException($why);$n++;};
try{
 ini_set('serialize_precision','-1');$f=importChunkPrecisionFixture();$rows=$f['rows'];$meta=$f['metadata'];
 foreach($rows as $row)$check(strlen(json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))===1999,'literal byte boundary');
 $array=Json::encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$lines=implode("\n",array_map(static fn($row)=>Json::encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$rows));$envelope=Json::encode($meta+['rows'=>$rows],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 $nativeRows=[];foreach($rows as $i=>$row){$r=['keys'=>['2026-01-01',sprintf('q%03d',$i),'https://example.org/'],'clicks'=>1,'impressions'=>10,'position'=>1.23456];$r['keys'][2].=str_repeat('x',1999-strlen(Json::encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)));$nativeRows[]=$r;}
 $native=Json::encode(['provider'=>'google_gsc','period'=>$meta,'request_context'=>['property'=>'sc-domain:example.org','timezone'=>'UTC','dimensions'=>['date','query','page'],'filters'=>[],'sampled'=>false,'complete'=>true],'response'=>['rows'=>$nativeRows]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 foreach(['array.json'=>$array,'rows.ndjson'=>$lines,'rows.jsonl'=>$lines,'envelope.json'=>$envelope,'native.json'=>$native] as $name=>$source){
  $path=$dir.'/'.$name;file_put_contents($path,$source);$isEnvelope=$name==='envelope.json';$isNative=$name==='native.json';$expectedRows=$isNative?$nativeRows:$rows;$reference=null;
  foreach([-1,3,17] as $setting){ini_set('serialize_precision',(string)$setting);
   $info=$isNative?N::inspect($path,'gsc',$meta):($isEnvelope?N::inspectEnvelope($path,'gsc',$meta):F::inspect($path,'gsc',$meta));
   $reader=$isNative?N::chunks($path,$info):($isEnvelope?N::envelopeChunks($path,$info):F::chunks($path,'gsc',$meta));$sizes=[];$all=[];$hashes=[];
   foreach($reader as $payload){$batch=($isEnvelope||$isNative)?$payload['rows']:$payload;$sizes[]=count($batch);array_push($all,...$batch);$hashes[]=hash('sha256',Json::encode($batch,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
   $check($sizes===(($isEnvelope||$isNative)?[64,64,64,58]:[199,51]),'stable byte-budget partition: '.$name.' precision '.$setting);
   $check($all===$expectedRows,'exact rows/order retained');$check($info['bytes']===strlen($source)&&$info['sha256']===hash('sha256',$source),'actual original bytes/hash');
   if($reference!==null)$check($hashes===$reference,'replay chunk identities invariant');$reference=$hashes;
   $check(ini_get('serialize_precision')===(string)$setting,'caller setting restored');
  }
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'rows'=>250,'scope'=>'JSON/NDJSON/JSONL and canonical/native envelope literal chunk boundaries at serialize_precision -1/3/17; exact rows, original bytes/SHA and replay identities; not load/provider acceptance']).PHP_EOL;
}finally{if($old!==false)ini_set('serialize_precision',$old);foreach(glob($dir.'/*')?:[] as $p)unlink($p);rmdir($dir);}
