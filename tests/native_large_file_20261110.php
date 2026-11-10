<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/NativeLargeImportFile.php';
use AIVisiory\ServiceWorkbench\NativeLargeImportFile as N;
$f=json_decode(file_get_contents(__DIR__.'/fixtures/p1_input_modes_20261106/extra.json'),true,64,JSON_THROW_ON_ERROR)['cases'];$n=0;$dir=sys_get_temp_dir().'/native-file-'.bin2hex(random_bytes(8));mkdir($dir,0700);
function nf(bool $v,string $why):void{global $n;$n++;if(!$v)throw new RuntimeException($why);}
function nfError(callable $f,string $code):void{try{$f();throw new LogicException('Accepted '.$code);}catch(InvalidArgumentException $e){nf($e->getMessage()===$code,'Expected '.$code.' got '.$e->getMessage());}}
try{
 foreach(['gsc','ga4'] as $service){$data=$f[$service.'/native_envelope']['input'];$rows=$data['response']['rows'];$data['response']['rowCount']=count($rows)+1;$data=['response'=>$data['response'],'request_context'=>$data['request_context'],'period'=>$data['period'],'provider'=>$data['provider']];$text="\xEF\xBB\xBF".json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$path=$dir.'/'.$service.'.json';file_put_contents($path,$text);$m=$data['period'];if($service==='ga4')$m['currency']='KWD';
  nf(N::recognizes($path),'native detected');$info=N::inspect($path,$service,$m);nf($info['sha256']===hash('sha256',$text)&&$info['bytes']===strlen($text),'exact raw hash');nf($info['rows']===count($rows)&&$info['header']['response']['rows']===[],'no full rows retained in manifest');$g=N::chunks($path,$info);$actual=[];$parts=0;foreach($g as $payload){nf(count($payload['rows'])<=500&&strlen(json_encode($payload,JSON_UNESCAPED_UNICODE))<=200000,'bounded native payload');array_push($actual,...$payload['rows']);$parts++;}nf($actual===$rows&&$parts===$info['chunks']&&$g->getReturn()['sha256']===$info['sha256'],'exact replay,late header and counts');
  $bad=$m;$bad['start']='2026-09-01';nfError(fn()=>N::inspect($path,$service,$bad),'IMPORT_METADATA_MISMATCH');
 }
 $path=$dir.'/gsc.json';$data=$f['gsc/native_envelope']['input'];$data['response']['rows']=array_fill(0,1001,$data['response']['rows'][0]);$text=json_encode($data);file_put_contents($path,$text);$m=$data['period'];$info=N::inspect($path,'gsc',$m);nf($info['rows']===1001&&$info['chunks']===3,'500 row boundaries');$g=N::chunks($path,$info);$counts=[];foreach($g as $payload)$counts[]=count($payload['rows']);nf($counts===[500,500,1],'deterministic chunking');
 foreach([$text.' trailing',substr($text,0,-1),'{"provider":"google_gsc","provider":"google_gsc"}','{"response":{"rows":[1]}}','{"response":{"rows":[{},]}}','{"response":{"rows":[{"x":1}],"rows":[]}}'] as $bad){file_put_contents($path,$bad);try{N::inspect($path,'gsc',$m);throw new LogicException('malformed accepted');}catch(InvalidArgumentException $e){nf(true,'malformed/duplicates rejected');}}
 $data=$f['gsc/native_envelope']['input'];$data['response']['rows']=array_fill(0,50001,['x'=>1]);file_put_contents($path,json_encode($data));nfError(fn()=>N::inspect($path,'gsc',$m),'IMPORT_TOTAL_LIMIT');
 $data=$f['gsc/native_envelope']['input'];$data['request_context']['padding']=str_repeat('x',65537);file_put_contents($path,json_encode($data));nfError(fn()=>N::inspect($path,'gsc',$m),'INVALID_NATIVE_MANIFEST');
 file_put_contents($path,'{"rows":[]}');nfError(fn()=>N::inspect($path,'gsc',$m),'INVALID_NATIVE_MANIFEST');
 $data=$f['gsc/native_envelope']['input'];$data['response']['rows'][0]['clicks']='MARK';file_put_contents($path,str_replace('"MARK"','1e0',json_encode($data)));$info=N::inspect($path,'gsc',$m);$g=N::chunks($path,$info);foreach($g as $payload){nf(is_float($payload['rows'][0]['clicks']),'PHP numeric literal type preserved');break;}unset($g);
 $data=$f['gsc/native_envelope']['input'];file_put_contents($path,json_encode($data));$link=$dir.'/link.json';symlink($path,$link);nfError(fn()=>N::inspect($link,'gsc',$m),'NATIVE_FILE_SIZE');unlink($link);
 $data=$f['gsc/native_envelope']['input'];$data['response']['rowCount']=1;file_put_contents($path,json_encode($data));nfError(fn()=>N::inspect($path,'gsc',$m),'NATIVE_ROW_COUNT_MISMATCH');
 $data=$f['gsc/native_envelope']['input'];$data['request_context']['access_token']='fixture-only';file_put_contents($path,json_encode($data));nfError(fn()=>N::inspect($path,'gsc',$m),'SECRET_FIELD_NOT_ALLOWED');
 $data=$f['gsc/native_envelope']['input'];$data['response']['rows'][0]['keys'][0]=str_repeat('q',130001);file_put_contents($path,json_encode($data));nfError(fn()=>N::inspect($path,'gsc',$m),'IMPORT_RECORD_LIMIT');
 $handle=fopen($path,'wb');fwrite($handle,'{');ftruncate($handle,N::MAX_FILE+1);fclose($handle);nfError(fn()=>N::inspect($path,'gsc',$m),'NATIVE_FILE_SIZE');
 file_put_contents($path,'[]');nf(!N::recognizes($path),'canonical array remains canonical');
 echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Native bounded file parser;late metadata,hash,chunking,limits,duplicates andPHP number fidelity'])."\n";
}finally{foreach(glob($dir.'/*') as $p)unlink($p);rmdir($dir);}
