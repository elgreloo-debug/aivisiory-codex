<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/LargeDataset.php';require_once __DIR__.'/../../src/Security.php';
use AIVisiory\ServiceWorkbench\{BatchImport as B,LargeDataset as L,Store};use AIVisiory\Security\Security;
require_once __DIR__.'/../../src/ServiceWorkbench/NativeLargeImportFile.php';require_once __DIR__.'/../fixtures/import_chunk_precision_20261123.php';
$providerControls=in_array('--provider-controls',$argv,true);
$syntaxControls=in_array('--source-syntax-controls',$argv,true);
$groupControls=in_array('--group-controls',$argv,true);
$chunkControls=in_array('--chunk-controls',$argv,true);if(array_diff(array_slice($argv,1),['--chunk-controls','--group-controls','--source-syntax-controls','--provider-controls']))throw new InvalidArgumentException('UNKNOWN_TEST_MODE');
$ci=getenv('AIV_TEST_ISOLATED_SCHEMA')==='YES';$dsn=(string)getenv($ci?'AIV_TEST_MYSQL_DSN':'AIVISIORY_DSN');
if(!preg_match('/;dbname=(aivisiory_import_ci|aivisiory_integration_test)(?:;|$)/D',$dsn,$match)||(!$ci&&getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')||($ci&&$match[1]!=='aivisiory_import_ci'))throw new RuntimeException('ISOLATED_IMPORT_DATABASE_REQUIRED');
$user=(string)getenv($ci?'AIV_TEST_MYSQL_USER':'AIVISIORY_DB_USER');$pass=(string)getenv($ci?'AIV_TEST_MYSQL_PASSWORD':'AIVISIORY_DB_PASSWORD');$db=new PDO($dsn,$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if((string)$db->query('SELECT DATABASE()')->fetchColumn()!==$match[1])throw new RuntimeException('IMPORT_DATABASE_MISMATCH');
$names=['AIVISIORY_ENV','AIVISIORY_LARGE_DATASET_ENABLED','AIVISIORY_PILOT_LIMITS','AIVISIORY_DSN','AIVISIORY_DB_USER','AIVISIORY_DB_PASSWORD'];$old=[];foreach($names as $name)$old[$name]=getenv($name);
foreach(['AIVISIORY_ENV'=>'test','AIVISIORY_LARGE_DATASET_ENABLED'=>'YES','AIVISIORY_PILOT_LIMITS'=>'YES','AIVISIORY_DSN'=>$dsn,'AIVISIORY_DB_USER'=>$user,'AIVISIORY_DB_PASSWORD'=>$pass] as $name=>$value)putenv($name.'='.$value);
$precision=ini_get('serialize_precision');$n=0;$profiles=0;$t=$u=$p=0;$server=null;$sid=null;$log=tempnam(sys_get_temp_dir(),'import-json-');$digests=[];
$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new RuntimeException($why);$n++;};
$reject=static function(callable $run,string $code)use($check):void{try{$run();throw new LogicException('DISTINCT_IMPORT_REPLAYED');}catch(DomainException $e){$check($e->getMessage()===$code,'specific replay conflict');}};
try{
 $tag=bin2hex(random_bytes(8));$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['import-precision-'.$tag]);$t=(int)$db->lastInsertId();$db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['import-precision-'.$tag.'@example.invalid']);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);
 session_start(Security::sessionOptions(false));$sid=session_id();$csrf=bin2hex(random_bytes(32));$_SESSION=['tenant_id'=>$t,'user_id'=>$u,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>$csrf];session_write_close();
 $socket=stream_socket_server('tcp://127.0.0.1:0');if(!$socket)throw new RuntimeException('PORT_FAILED');$address=stream_socket_get_name($socket,false);fclose($socket);$server=proc_open([PHP_BINARY,'-d','serialize_precision=3','-d','session.save_path='.session_save_path(),'-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));if(!is_resource($server))throw new RuntimeException('SERVER_FAILED');
 $ready=false;for($i=0;$i<60;$i++){$s=@stream_socket_client('tcp://'.$address,$errno,$err,.1);if($s){fclose($s);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('SERVER_NOT_READY');
 $http=static function(string $engine,array $query,bool $post=false)use($address,$sid,$csrf,$p):array{$data=['project_id'=>$p]+$query;$url='http://'.$address.'/aivisiory/api/'.($engine==='batch'?'batch-imports':'large-datasets');$headers="Cookie: PHPSESSID=".$sid."\r\nConnection: close\r\n";$options=['method'=>$post?'POST':'GET','header'=>$headers,'ignore_errors'=>true,'timeout'=>10];if($post){$data['csrf']=$csrf;$setting=ini_get('serialize_precision');try{ini_set('serialize_precision','-1');$options['content']=json_encode($data,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);}finally{if($setting!==false)ini_set('serialize_precision',$setting);}$options['header'].="Content-Type: application/json\r\n";}else $url.='?'.http_build_query($data);$raw=file_get_contents($url,false,stream_context_create(['http'=>$options]));if(!is_string($raw))throw new RuntimeException('HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);return [(int)$m[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR)];};
 $rawImport=static function(string $engine,string $service,array $metadata,array $rows,string $key,?string $sourceOverride=null,string $format='json',?string $headerOverride=null)use($address,$sid,$csrf,$p):array{
  $prior=ini_get('serialize_precision');try{ini_set('serialize_precision','-1');$source=$sourceOverride??json_encode($rows,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);$header=json_encode(['project_id'=>$p,'csrf'=>$csrf,'service'=>$service,'metadata'=>$metadata,'format'=>$format,'request_key'=>$key,'lang'=>'en','sha256'=>hash('sha256',$source)],JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);}finally{if($prior!==false)ini_set('serialize_precision',$prior);}
  $body=($headerOverride??$header)."\n".$source;$ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/vnd.aivisiory.source\r\nCookie: PHPSESSID=".$sid."\r\nConnection: close\r\n",'content'=>$body,'ignore_errors'=>true,'timeout'=>10]]);$raw=file_get_contents('http://'.$address.'/aivisiory/api/'.($engine==='batch'?'batch-imports':'large-datasets'),false,$ctx);if(!is_string($raw))throw new RuntimeException('RAW_HTTP_FAILED');preg_match('~HTTP/\S+ (\d+)~',$http_response_header[0],$m);return [(int)$m[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR)];
 };
 if($providerControls){
  $period=['start'=>'2026-01-01','end'=>'2026-01-02'];
  foreach(['large','batch'] as $engine)foreach(['gsc','ga4'] as $service){
   $ga=$service==='ga4';
   $meta=$period+($ga?['currency'=>'USD']:[]);
   $request=['timezone'=>'UTC','complete'=>true,'sampled'=>false]+($ga?['property'=>'properties/123']:
     ['property'=>'sc-domain:example.org','dimensions'=>['date','query','page']]);
   $response=$ga?[
    'dimensionHeaders'=>[['name'=>'date'],['name'=>'pageLocation'],['name'=>'sessionDefaultChannelGroup']],
    'metricHeaders'=>[['name'=>'sessions'],['name'=>'keyEvents'],['name'=>'totalRevenue']],
    'metadata'=>['currencyCode'=>'USD','timeZone'=>'UTC'],
    'rows'=>[['dimensionValues'=>[['value'=>'20260101'],['value'=>'https://example.org/'],['value'=>'organic_search']],
        'metricValues'=>[['value'=>'10'],['value'=>'1'],['value'=>'2.50']]]]]:
    ['rows'=>[['keys'=>['2026-01-01','tea','https://example.org/'],'clicks'=>1,'impressions'=>10,'position'=>2]]];
   $source=['provider'=>'google_'.$service,'period'=>$period,'request_context'=>$request,'response'=>$response];
   $failed=$source;
   $failed['response']['error']=['code'=>429,'message'=>'PRIVATE_MARKER'];
   $table=$engine==='batch'?'service_import_sessions':'large_datasets';
   $count=static function()use($db,$table,$u):int{
    $q=$db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE user_id=?');
    $q->execute([$u]);return (int)$q->fetchColumn();
   };
   $before=$count();
   $key=bin2hex(random_bytes(16));
   [$status,$reply]=$rawImport($engine,$service,$meta,[],$key,json_encode($failed,JSON_THROW_ON_ERROR));
   $check($status===422&&($reply['error']??null)==='INVALID_NATIVE_RESPONSE',"$engine $service error $status ".($reply['error']??'missing'));
   $check(str_contains($reply['message'],'Google')&&!str_contains(json_encode($reply),'PRIVATE_MARKER'),'safe Google import message');
   $check($count()===$before,'no state after provider failure');
   $valid=json_encode($source,JSON_THROW_ON_ERROR);
   [$status,$reply]=$rawImport($engine,$service,$meta,[],$key,$valid);
   $check($status===200&&$reply['result']['state']==='COMPLETED',"$engine $service recovery $status ".($reply['error']??'missing'));
   $check($reply['result']['rows']===1&&$reply['source_file']['sha256']===hash('sha256',$valid),'corrected bytes');
   $check($count()===$before+1,'one import after correction');
   if($engine==='large')$db->prepare('DELETE FROM large_datasets WHERE id=? AND tenant_id=? AND user_id=?')->execute([$reply['result']['id'],$t,$u]);
   ++$profiles;
  }
 }
 if($syntaxControls){
  $meta=['start'=>'2026-01-01','end'=>'2026-01-02'];$rows=[['date'=>'2026-01-01','query'=>'q','url'=>'https://example.org/','clicks'=>1,'impressions'=>10,'position'=>1.23456]];$line=json_encode($rows[0],JSON_THROW_ON_ERROR);
  foreach(['{broken',"{\"lang\":\"\xFF\"}"] as $badHeader){[$status,$reply]=$rawImport('large','gsc',$meta,$rows,bin2hex(random_bytes(16)),null,'json',$badHeader);$check($status===422&&$reply['error']==='INVALID_SOURCE_HEADER','malformed header has distinct422 error');}
  foreach(['large'=>['json','ndjson','jsonl'],'batch'=>['json']] as $engine=>$formats)foreach($formats as $format)foreach(['syntax','utf8'] as $failure){
   $key=bin2hex(random_bytes(16));$valid=$format==='json'?'['.$line.']':$line."\n";$bad=$failure==='syntax'?($format==='json'?'['.$line.',]':$line."\n".'{"broken":'):str_replace('"q"',"\"q\xFF\"",$valid);
   $table=$engine==='batch'?'service_import_sessions':'large_datasets';$count=static function()use($db,$table,$u):int{$q=$db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE user_id=?');$q->execute([$u]);return (int)$q->fetchColumn();};$before=$count();
   [$status,$reply]=$rawImport($engine,'gsc',$meta,$rows,$key,$bad,$format);$check($status===422,'invalid source returns422: '.$engine.' '.$format.' '.$failure.' '.json_encode([$status,$reply]));$check($reply['error']==='LARGE_JSON_SYNTAX','source JSON syntax is not a header error: '.$format.' '.$failure.' '.($reply['error']??'missing'));$check($count()===$before,'invalid source creates no import state');
   [$status,$reply]=$rawImport($engine,'gsc',$meta,$rows,$key,$valid,$format);$check($status===200&&$reply['result']['state']==='COMPLETED'&&$reply['result']['rows']===1,'corrected original bytes recover same request key');$check($reply['source_file']['sha256']===hash('sha256',$valid)&&$reply['source_file']['bytes']===strlen($valid),'corrected actual bytes/SHA');$check($count()===$before+1,'exactly one corrected import');
   if($engine==='large')$db->prepare('DELETE FROM large_datasets WHERE id=? AND tenant_id=? AND user_id=?')->execute([$reply['result']['id'],$t,$u]);$profiles++;
  }
 }
 if($groupControls){
  $meta=['start'=>'2026-01-01','end'=>'2026-01-02'];$rows=[
   ['date'=>'2026-01-01','query'=>'a','url'=>'https://example.org/a','device'=>'all','country'=>'all','clicks'=>1,'impressions'=>100000000,'position'=>1.23456789012345],
   ['date'=>'2026-01-02','query'=>'a','url'=>'https://example.org/a','device'=>'all','country'=>'all','clicks'=>0,'impressions'=>200000000,'position'=>4.56789012345678],
   ['date'=>'2026-01-01','query'=>'b','url'=>'https://example.org/b','device'=>'all','country'=>'all','clicks'=>0,'impressions'=>0,'position'=>null]];
  $sha=hash('sha256','isolated grouped numeric fixture');$state=L::create($db,$t,$u,$p,'gsc',$meta,$sha,bin2hex(random_bytes(16)));$id=$state['id'];L::append($db,$t,$u,$p,$id,0,$rows);L::finish($db,$t,$u,$p,$id,3,1,$sha);
  // Literal independent oracles: 1/300000000 and (p1+2*p2)/3.
  $ctr=0.000000003333333333333333333333333333;$position=3.45678271234567;
  foreach([0,4,12] as $increment){$db->exec('SET SESSION div_precision_increment='.$increment);
   foreach(['query','url','device','country'] as $dimension){$group=L::groups($db,$t,$u,$p,$id,$dimension);$item=$group['items'][0];
    $check((float)$item['ctr']>0&&abs((float)$item['ctr']-$ctr)<1e-23,'positive rare grouped CTR at division increment '.$increment);
    $check(abs((float)$item['position']-$position)<1e-14,'full grouped weighted position');$check($item['clicks']==='1'&&$item['impressions']==='300000000','exact integer totals as decimal strings');
    $check($group['independently_verified']===false,'source remains unverified');
    if($dimension==='query'||$dimension==='url'){$zero=$group['items'][1];$check($zero['ctr']===null&&$zero['position']===null,'zero-impression group undefined');}
   }
  }
  $db->exec('SET SESSION div_precision_increment=4');
  [$status,$reply]=$http('large',['action'=>'groups','id'=>$id,'dimension'=>'query','limit'=>1]);$check($status===200&&count($reply['items'])===1&&$reply['has_more']===true,'actual HTTP grouped cursor page');$item=$reply['items'][0];$check(is_string($item['ctr'])&&abs((float)$item['ctr']-$ctr)<1e-23,'HTTP exact decimal CTR survives serialize_precision3');$check(is_string($item['position'])&&abs((float)$item['position']-$position)<1e-14,'HTTP weighted position preserves precision');
  [$status,$next]=$http('large',['action'=>'groups','id'=>$id,'dimension'=>'query','after'=>$reply['next_cursor'],'limit'=>1]);$check($status===200&&$next['items'][0]['group_key']==='b'&&$next['items'][0]['position']===null&&$next['has_more']===false,'actual HTTP zero group cursor');
  [$status,$denied]=$http('large',['action'=>'groups','id'=>$id,'dimension'=>'revenue_cents']);$check($status===422,'invalid dimension denied');$db->prepare('DELETE FROM project_memberships WHERE project_id=? AND user_id=?')->execute([$p,$u]);[$status]=$http('large',['action'=>'groups','id'=>$id,'dimension'=>'query']);$check($status===403,'revoked membership denied');$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);[$status]=$http('large',['action'=>'groups','id'=>$id,'dimension'=>'query']);$check($status===200,'membership restoration recovers read');
  $q=$db->prepare('SELECT row_json FROM large_dataset_rows WHERE dataset_id=? ORDER BY row_no');$q->execute([$id]);$stored=$q->fetchAll(PDO::FETCH_COLUMN);$check(count($stored)===3&&json_decode($stored[0],true)['position']===1.23456789012345,'group reads never rewrite retained rows');$profiles=1;
  $db->prepare('DELETE FROM large_datasets WHERE id=? AND tenant_id=? AND user_id=?')->execute([$id,$t,$u]);
  $gaRows=[['date'=>'2026-01-01','url'=>'https://example.org/a','channel'=>'organic','sessions'=>10,'converted_sessions'=>2,'conversions'=>1.23456,'revenue_cents'=>125],['date'=>'2026-01-02','url'=>'https://example.org/a','channel'=>'organic','sessions'=>20,'converted_sessions'=>4,'conversions'=>2.34567,'revenue_cents'=>-25],['date'=>'2026-01-01','url'=>'https://example.org/b','channel'=>'unknown','sessions'=>0,'converted_sessions'=>null,'conversions'=>0,'revenue_cents'=>0]];
  $state=L::create($db,$t,$u,$p,'ga4',$meta+['currency'=>'USD'],$sha,bin2hex(random_bytes(16)));$id=$state['id'];L::append($db,$t,$u,$p,$id,0,$gaRows);L::finish($db,$t,$u,$p,$id,3,1,$sha);
  foreach(['channel','url'] as $dimension){[$status,$reply]=$http('large',['action'=>'groups','id'=>$id,'dimension'=>$dimension]);$check($status===200,'GA4 grouped HTTP read');$item=$reply['items'][0];$check($item['sessions']==='30'&&$item['converted_sessions']==='6'&&$item['revenue_cents']==='100','GA4 integer counts/signed minor units unchanged');$check(rtrim(rtrim($item['conversions'],'0'),'.')==='3.58023','GA4 six-decimal attributed count unchanged');$check($reply['items'][1]['converted_sessions']===null&&$reply['items'][1]['revenue_cents']==='0','GA4 unknown converted sessions remain null');}$profiles++;
 }
 if($chunkControls){
  ini_set('serialize_precision','-1');$fixture=importChunkPrecisionFixture();$chunkRows=$fixture['rows'];$chunkMeta=$fixture['metadata'];
  foreach(['array','envelope'] as $format)foreach(['batch','large'] as $engine){
   $key=bin2hex(random_bytes(16));$source=json_encode($format==='array'?$chunkRows:$chunkMeta+['rows'=>$chunkRows],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$sha=hash('sha256',$source);$receipt=['sha256'=>$sha,'bytes'=>strlen($source),'format'=>'json','request_key'=>$key];
   $path=sys_get_temp_dir().'/resume-chunks-'.bin2hex(random_bytes(8)).'.json';
   try{
    file_put_contents($path,$source);
    if($format==='array')$reader=\AIVisiory\ServiceWorkbench\LargeImportFile::chunks($path,'gsc',$chunkMeta);
    else{$info=\AIVisiory\ServiceWorkbench\NativeLargeImportFile::inspectEnvelope($path,'gsc',$chunkMeta);$reader=\AIVisiory\ServiceWorkbench\NativeLargeImportFile::envelopeChunks($path,$info);}
    $first=$reader->current();if($format==='envelope')$first=$first['rows'];unset($reader);
   }finally{if(is_file($path))unlink($path);}
   $expectedFirst=$format==='array'?199:64;$check(count($first)===$expectedFirst,'literal first chunk at precision -1');
   $state=$engine==='batch'?B::create($db,$t,$u,$p,'gsc',$chunkMeta,$key,'en',$receipt):L::create($db,$t,$u,$p,'gsc',$chunkMeta,$sha,$key,$receipt);$id=$state['id'];
   $partial=$engine==='batch'?B::append($db,$t,$u,$p,$id,0,['rows'=>$first]):L::append($db,$t,$u,$p,$id,0,$first);
   $check($partial['rows']===$expectedFirst&&$partial['next_sequence']===1,'actual committed partial import');
   [$status,$reply]=$rawImport($engine,'gsc',$chunkMeta,$chunkRows,$key,$source);
   $check($status===200,'precision3 HTTP resume: '.($reply['error']??(string)$status));$check($reply['result']['id']===$id&&$reply['result']['state']==='COMPLETED'&&$reply['result']['rows']===250,'same import resumes exactly once');
   $check($reply['result']['next_sequence']===($format==='array'?2:4),'exact expected chunk partition');$check($reply['source_file']['sha256']===$sha&&$reply['source_file']['bytes']===strlen($source),'actual source receipt unchanged');
   if($engine==='batch'){$result=Store::get($db,$t,$u,$p,$reply['result']['report_id']);$metrics=$result['result']['metrics'];}
   else{$result=L::summary($db,$t,$u,$p,$id);$metrics=$result['metrics'];$retained=L::rows($db,$t,$u,$p,$id,0,250)['rows'];$ordered=static function(array $row):array{ksort($row,SORT_STRING);return $row;};$check(array_map($ordered,$retained)===array_map($ordered,$chunkRows),'all retained fields/types and row order exact');}
   $check($metrics['clicks']===250&&$metrics['impressions']===2500&&abs($metrics['position']-1.23456)<1e-12,'literal resumed aggregate');
   [$status,$again]=$rawImport($engine,'gsc',$chunkMeta,$chunkRows,$key,$source);$check($status===200&&$again['result']['id']===$id&&$again['result']['rows']===250,'completed replay without duplicate rows');
   $changedSource=str_replace('1.23456','1.23457',$source);[$status,$denied]=$rawImport($engine,'gsc',$chunkMeta,$chunkRows,$key,$changedSource);$check($status===409&&$denied['error']===($engine==='batch'?'IMPORT_REPLAY_CONFLICT':'LARGE_REPLAY_CONFLICT'),'changed original source rejected');$unchanged=$engine==='batch'?B::status($db,$t,$u,$p,$id):L::status($db,$t,$u,$p,$id);$check($unchanged['state']==='COMPLETED'&&$unchanged['rows']===250,'rejected retry preserves completed state');
   if($engine==='large')$db->prepare('DELETE FROM large_datasets WHERE id=? AND tenant_id=? AND user_id=?')->execute([$id,$t,$u]);$profiles++;
  }
 }
 foreach(($chunkControls||$groupControls||$syntaxControls||$providerControls)?[]:[3,-1] as $setting){ini_set('serialize_precision',(string)$setting);
  foreach(['batch','large'] as $engine)foreach(['gsc','ga4'] as $service){
   $ga=$service==='ga4';$meta=['start'=>'2026-01-01','end'=>'2026-01-02','_source_context'=>['property'=>'resource','timezone'=>'UTC','filters'=>['minimum'=>1.23456],'complete'=>true,'sampled'=>false]];if($ga)$meta['currency']='USD';
   $rows=$ga?[['date'=>'2026-01-01','url'=>'https://example.org/','channel'=>'organic','sessions'=>10,'converted_sessions'=>2,'conversions'=>1.23456,'revenue_cents'=>125],['date'=>'2026-01-02','url'=>'https://example.org/','channel'=>'organic','sessions'=>20,'converted_sessions'=>4,'conversions'=>2.34567,'revenue_cents'=>-25]]:[['date'=>'2026-01-01','query'=>'a','url'=>'https://example.org/','device'=>'all','country'=>'all','clicks'=>1,'impressions'=>10,'position'=>1.23456],['date'=>'2026-01-02','query'=>'b','url'=>'https://example.org/','device'=>'all','country'=>'all','clicks'=>2,'impressions'=>20,'position'=>4.56789]];
   $key=bin2hex(random_bytes(16));$source=hash('sha256','two-row-disposable-fixture');$create=static fn(array $m)=>$engine==='batch'?B::create($db,$t,$u,$p,$service,$m,$key):L::create($db,$t,$u,$p,$service,$m,$source,$key);$state=$create($meta);$id=$state['id'];$append=static fn(int $seq,array $r)=>$engine==='batch'?B::append($db,$t,$u,$p,$id,$seq,['rows'=>$r]):L::append($db,$t,$u,$p,$id,$seq,$r);
   $first=$append(0,[$rows[0]]);$changed=$rows[0];$changed[$ga?'conversions':'position']=1.23457;$reject(fn()=>$append(0,[$changed]),$engine==='batch'?'IMPORT_REPLAY_CONFLICT':'LARGE_REPLAY_CONFLICT');
   $check($append(0,[$rows[0]])['replayed']===true,'same chunk replays');$other=$setting===3?-1:3;ini_set('serialize_precision',(string)$other);try{$check($append(0,[$rows[0]])['replayed']===true,'chunk replay independent of precision');$check($create($meta)['replayed']===true,'metadata replay independent of precision');}finally{ini_set('serialize_precision',(string)$setting);}
   $changedMeta=$meta;$changedMeta['_source_context']['filters']['minimum']=1.23457;$reject(fn()=>$create($changedMeta),$engine==='batch'?'IMPORT_REPLAY_CONFLICT':'LARGE_REPLAY_CONFLICT');$check(!$db->inTransaction(),'rejections release transaction');$second=$append(1,[$rows[1]]);$check($second['rows']===2&&$second['next_sequence']===2,'exactly two accepted rows');
   $table=$engine==='batch'?'service_import_chunks':'large_dataset_chunks';$field=$engine==='batch'?'session_id':'dataset_id';$q=$db->prepare('SELECT payload_sha256 FROM '.$table.' WHERE '.$field.'=? ORDER BY sequence_no');$q->execute([$id]);$hashes=$q->fetchAll(PDO::FETCH_COLUMN);$digestKey=$engine.'-'.$service;if(isset($digests[$digestKey]))$check($hashes===$digests[$digestKey],'durable chunk digests invariant across settings');else $digests[$digestKey]=$hashes;
   if($engine==='batch'){$done=B::finish($db,$t,$u,$p,$id,2,2);$report=Store::get($db,$t,$u,$p,$done['report_id']);$metrics=$report['result']['metrics'];$preview=$report['result']['detail']['preview_rows'];$context=$report['result']['metric_provenance'][$ga?'conversions':'position']['sample_scope']['source_context'];$check($report['result']['input_provenance']['independently_verified']===false,'batch remains unverified');}
   else{L::finish($db,$t,$u,$p,$id,2,2,$source);$summary=L::summary($db,$t,$u,$p,$id);$metrics=$summary['metrics'];$preview=L::rows($db,$t,$u,$p,$id)['rows'];$context=$summary['source_context'];$check($summary['independently_verified']===false,'large remains unverified');}
   $check($context['filters']['minimum']===1.23456,'durable metadata exact');$check($preview[0][$ga?'conversions':'position']===1.23456&&$preview[1][$ga?'conversions':'position']===($ga?2.34567:4.56789),'durable rows/preview exact');$check($ga?($metrics['sessions']===30&&$metrics['converted_sessions']===6&&$metrics['revenue_cents']===100&&abs($metrics['conversions']-3.58023)<1e-12):($metrics['clicks']===3&&$metrics['impressions']===30&&abs($metrics['position']-3.45678)<1e-12),'independent aggregate oracle');
   [$status,$reply]=$http($engine,['action'=>$engine==='batch'?'status':'summary','id'=>$id]);$check($status===200,'real HTTP read');$check($reply['metadata']['_source_context']['filters']['minimum']===1.23456,'HTTP metadata exact');if($engine==='large'){$check(abs($reply['metrics'][$ga?'conversions':'position']-($ga?3.58023:3.45678))<1e-12,'HTTP summary exact');[$status,$reply]=$http($engine,['action'=>'rows','id'=>$id]);$check($status===200&&$reply['rows'][0][$ga?'conversions':'position']===1.23456,'HTTP rows exact');}
   $attempt=$engine==='batch'?['action'=>'append','id'=>$id,'sequence'=>0,'payload'=>['rows'=>[$rows[0]]]]:['action'=>'append','id'=>$id,'sequence'=>0,'rows'=>[$rows[0]]];[$status,$reply]=$http($engine,$attempt,true);$check($status===409&&$reply['error']==='RAW_SOURCE_REQUIRED','raw-source HTTP write restriction retained');$check(ini_get('serialize_precision')===(string)$setting,'caller precision retained');$profiles++;
   if($engine==='large')$db->prepare('DELETE FROM large_datasets WHERE id=? AND tenant_id=? AND user_id=?')->execute([$id,$t,$u]);
   $rawKey=bin2hex(random_bytes(16));[$status,$rawReply]=$rawImport($engine,$service,$meta,$rows,$rawKey);$check($status===200&&$rawReply['result']['state']==='COMPLETED'&&$rawReply['result']['rows']===2,'real measured raw-source HTTP import');$rawId=$rawReply['result']['id'];[$status,$again]=$rawImport($engine,$service,$meta,$rows,$rawKey);$check($status===200&&$again['result']['id']===$rawId,'raw-source completed replay');
   if($engine==='batch'){$check($rawReply['result']['metadata']['_source_context']['filters']['minimum']===1.23456,'raw endpoint metadata exact');$rawReport=Store::get($db,$t,$u,$p,$rawReply['result']['report_id']);$rawMetrics=$rawReport['result']['metrics'];$rawRows=$rawReport['result']['detail']['preview_rows'];}
   else{[$status,$summary]=$http($engine,['action'=>'summary','id'=>$rawId]);$check($status===200&&$summary['metadata']['_source_context']['filters']['minimum']===1.23456,'raw dataset HTTP metadata exact');$rawMetrics=$summary['metrics'];[$status,$resultRows]=$http($engine,['action'=>'rows','id'=>$rawId]);$rawRows=$resultRows['rows'];}
   $check($rawRows[0][$ga?'conversions':'position']===1.23456,'measured raw-source rows exact');$check($ga?($rawMetrics['revenue_cents']===100&&abs($rawMetrics['conversions']-3.58023)<1e-12):abs($rawMetrics['position']-3.45678)<1e-12,'raw-source aggregate oracle');if($engine==='large')$db->prepare('DELETE FROM large_datasets WHERE id=? AND tenant_id=? AND user_id=?')->execute([$rawId,$t,$u]);

  }
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'rows_per_profile'=>($syntaxControls||$providerControls)?1:($groupControls?3:($chunkControls?250:2)),'scope'=>$providerControls?'Authenticated Google import error and same-key recovery in disposable MySQL':($syntaxControls?'Actual MySQL/authenticated raw-source HTTP malformed JSON/NDJSON/JSONL syntax and UTF8 plus malformed headers; source422 not header error,no invalid state,corrected same-key recovery and actual SHA;not customer/provider/full acceptance':($groupControls?'Actual isolated MySQL grouped GSC rare CTR/full weighted position and GA4 signed minor units/attributed counts/nulls at division increments0/4/12; real authenticated HTTP decimal strings/cursor,zero group,invalid dimension,revocation/recovery and immutable rows;not load/provider/full acceptance':($chunkControls?'Actual MySQL partial first chunk at precision -1 resumes via precision3 authenticated measured raw-source HTTP; batch/retained-row x array/envelope, literal partition/aggregates/exact source SHA, completed replay; not load/provider acceptance':'Actual MySQL batch and retained-row GSC/GA4 at precision3/-1;trusted CLI chunks plus measured raw-source HTTP writes/replay and serialize_precision3 HTTP reads;replay conflicts,metadata/rows/aggregates/digests exact;raw-source HTTP write guard retained;not large-scale/customer/provider/lifecycle acceptance')))]).PHP_EOL;
}finally{
 if($precision!==false)ini_set('serialize_precision',$precision);if(is_resource($server)){proc_terminate($server);proc_close($server);}if(is_file($log))unlink($log);if($db->inTransaction())$db->rollBack();if($u){$db->prepare('DELETE FROM large_datasets WHERE user_id=?')->execute([$u]);$db->prepare('DELETE FROM service_import_sessions WHERE user_id=?')->execute([$u]);$db->prepare('DELETE FROM service_runs WHERE user_id=?')->execute([$u]);$db->prepare('DELETE FROM project_memberships WHERE user_id=?')->execute([$u]);$db->prepare('DELETE FROM projects WHERE tenant_id=?')->execute([$t]);$db->prepare('DELETE FROM tenant_memberships WHERE user_id=?')->execute([$u]);$db->prepare('DELETE FROM users WHERE id=?')->execute([$u]);}if($t)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$t]);if($p){$lock='raw-source:'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,12).':'.$p;$rate=sys_get_temp_dir().'/aivisiory-source-imports/attempt-'.hash('sha256',$lock.':'.$t.':'.$u);if(is_file($rate)&&!is_link($rate))unlink($rate);}if($sid){$file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$sid;if(is_file($file))unlink($file);}foreach($old as $name=>$value)if($value===false)putenv($name);else putenv($name.'='.$value);
}
