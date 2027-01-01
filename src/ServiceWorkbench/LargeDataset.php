<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Json.php';
require_once __DIR__.'/BatchImport.php';
require_once __DIR__.'/../Dashboard/ProjectRepository.php';
use AIVisiory\Security\Security;
use AIVisiory\DataLifecycle\{Policy,LegalHold};

/** Explicit local-validation feature. Full normalized rows retained; standard imports unchanged. */
final class LargeDataset {
 public const VERSION='large-dataset-20261105';
 public const MAX_ROWS=1000000,MAX_BYTES=268435456,MAX_CHUNKS=4096,CHUNK_ROWS=500,CHUNK_BYTES=524288;
 private static function json(mixed $v):string{return \AIVisiory\Serialization\Json::encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);}
 private static function enabled():void{if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_LARGE_DATASET_ENABLED')!=='YES')throw new \RuntimeException('LARGE_DATASET_DISABLED');}
 private static function begin(\PDO $db,int $t,int $u,int $p):void{
  self::enabled();if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');$db->beginTransaction();Policy::readLock($db);Security::lockProjectAccess($db,$t,$u,$p,activeOnly:true);
 }
 private static function read(\PDO $db,int $t,int $u,int $p,string $id,bool $lock=false):array{
  if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('INVALID_DATASET_ID');
  $q=$db->prepare('SELECT * FROM large_datasets WHERE id=? AND tenant_id=? AND project_id=? AND user_id=?'.($lock?' FOR UPDATE':''));$q->execute([$id,$t,$p,$u]);$r=$q->fetch(\PDO::FETCH_ASSOC);if(!$r)throw new \RuntimeException('LARGE_DATASET_NOT_FOUND');return $r;
 }
 private static function state(array $r,bool $replayed=false):array{return ['id'=>$r['id'],'service'=>$r['service_id'],'state'=>$r['state'],'rows'=>(int)$r['row_count'],'bytes'=>(int)$r['byte_count'],'next_sequence'=>(int)$r['next_sequence'],'source_sha256'=>$r['source_sha256'],'replayed'=>$replayed,'version'=>self::VERSION,'billing_status'=>'NOT_BILLABLE']+((isset(json_decode($r['metadata_json'],true)['_source_file']))?['source_file'=>json_decode($r['metadata_json'],true)['_source_file']]:[]);}
 private static function add(int $a,int $b):int{if(($b>0&&$a>9007199254740991-$b)||($b<0&&$a< -9007199254740991-$b))throw new \InvalidArgumentException('IMPORT_TOTAL_TOO_LARGE');return $a+$b;}
 public static function create(\PDO $db,int $t,int $u,int $p,string $service,array $metadata,string $sourceHash,string $key,?array $sourceFile=null):array{
  if(!preg_match('/^[a-f0-9]{64}$/D',$sourceHash)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new \InvalidArgumentException('INVALID_LARGE_METADATA');
  require_once __DIR__.'/SourceFileReceipt.php';$m=SourceFileReceipt::attach(BatchImport::metadata($service,$metadata),$sourceFile);$json=self::json($m);$digest=hash('sha256',$service.$json.$sourceHash,true);
  try{self::begin($db,$t,$u,$p);$db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$u]);
   $q=$db->prepare('SELECT * FROM large_datasets WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=?');$q->execute([$t,$p,$u,$key]);$old=$q->fetch(\PDO::FETCH_ASSOC);
   if($old){if(!hash_equals($old['metadata_sha256'],$digest))throw new \DomainException('LARGE_REPLAY_CONFLICT');$db->commit();return self::state($old,true);}
   $q=$db->prepare('SELECT COUNT(*) FROM large_datasets WHERE user_id=?');$q->execute([$u]);if((int)$q->fetchColumn()>=2)throw new \DomainException('LARGE_USER_QUOTA');
   $q=$db->prepare("SELECT COUNT(*) FROM large_datasets WHERE user_id=? AND state='OPEN'");$q->execute([$u]);if((int)$q->fetchColumn()>0)throw new \DomainException('LARGE_ACTIVE_QUOTA');
   $id=bin2hex(random_bytes(16));$agg=['totals'=>[],'weighted_position'=>0.0,'converted_complete'=>true];
   if($service==='gsc')$agg['dimension_complete']=['device'=>true,'country'=>true];
   $db->prepare('INSERT INTO large_datasets(id,tenant_id,project_id,user_id,request_key,service_id,metadata_json,metadata_sha256,source_sha256,aggregate_json) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$id,$t,$p,$u,$key,$service,$json,$digest,$sourceHash,self::json($agg)]);
   $r=self::read($db,$t,$u,$p,$id);$db->commit();return self::state($r);
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function listing(\PDO $db,int $t,int $u,int $p):array{
  self::enabled();if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$t,$u,$p))throw new \RuntimeException('FORBIDDEN');$q=$db->prepare('SELECT id,service_id,state,row_count,created_at,metadata_json FROM large_datasets WHERE tenant_id=? AND project_id=? AND user_id=? ORDER BY created_at DESC,id DESC LIMIT 2');$q->execute([$t,$p,$u]);$items=[];foreach($q as $r){$m=json_decode($r['metadata_json'],true,32,JSON_THROW_ON_ERROR);$items[]=['id'=>$r['id'],'service'=>$r['service_id'],'state'=>$r['state'],'rows'=>(int)$r['row_count'],'created_at'=>$r['created_at'],'period'=>['start'=>$m['start'],'end'=>$m['end']],'currency'=>$m['currency']??null];}return ['items'=>$items];
 }
 public static function status(\PDO $db,int $t,int $u,int $p,string $id):array{
  self::enabled();if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$t,$u,$p))throw new \RuntimeException('FORBIDDEN');return self::state(self::read($db,$t,$u,$p,$id));
 }
 public static function append(\PDO $db,int $t,int $u,int $p,string $id,int $sequence,array $rows):array{
  return self::appendChunk($db,$t,$u,$p,$id,$sequence,$rows,null);
 }
 public static function appendNative(\PDO $db,int $t,int $u,int $p,string $id,int $sequence,array $payload):array{
  return self::appendChunk($db,$t,$u,$p,$id,$sequence,[],$payload);
 }
 private static function appendChunk(\PDO $db,int $t,int $u,int $p,string $id,int $sequence,array $rows,?array $native):array{
  if($sequence<0||$sequence>=self::MAX_CHUNKS||strlen(self::json($native??$rows))>self::CHUNK_BYTES)throw new \InvalidArgumentException('LARGE_CHUNK_LIMIT');Input::clean($native??$rows);if($native===null)Input::rows($rows,self::CHUNK_ROWS);
  try{self::begin($db,$t,$u,$p);$s=self::read($db,$t,$u,$p,$id,true);$m=json_decode($s['metadata_json'],true,32,JSON_THROW_ON_ERROR);unset($m['lang'],$m['_reader']);
   if(isset($m['_native'])){if($sequence>=1000)throw new \InvalidArgumentException('IMPORT_CHUNK_LIMIT');if($native===null)throw new \InvalidArgumentException('NATIVE_CHUNK_REQUIRED');$mapped=NativeBatchImport::normalize($s['service_id'],$m,$native);$rows=$mapped['rows'];Input::rows($rows,self::CHUNK_ROWS);}
   elseif($native!==null)throw new \InvalidArgumentException('NATIVE_MANIFEST_REQUIRED');
   $allowed=$s['service_id']==='gsc'?['date','query','url','device','country','clicks','impressions','position']:['date','url','channel','sessions','converted_sessions','conversions','revenue_cents','currency'];foreach($rows as $row)if(array_diff(array_keys($row),$allowed))throw new \InvalidArgumentException('UNKNOWN_IMPORT_COLUMNS');
   $input=$m+['rows'=>$rows];$normalized=$s['service_id']==='gsc'?Analytics::gsc($input):Analytics::ga4($input);$rows=$normalized['rows'];$canonical=self::json($rows);$digest=hash('sha256',$canonical,true);
   $q=$db->prepare('SELECT payload_sha256 FROM large_dataset_chunks WHERE dataset_id=? AND sequence_no=?');$q->execute([$id,$sequence]);$old=$q->fetchColumn();
   if($old!==false){if(!hash_equals($old,$digest))throw new \DomainException('LARGE_REPLAY_CONFLICT');$db->commit();return self::state($s,true);}
   if($s['state']!=='OPEN')throw new \DomainException('LARGE_NOT_OPEN');if($sequence!==(int)$s['next_sequence'])throw new \DomainException('LARGE_SEQUENCE_CONFLICT');
   $count=(int)$s['row_count']+count($rows);PilotLimits::rows($count);if(isset($m['_native'])&&$count>$m['_native']['expected_rows'])throw new \DomainException('NATIVE_ROW_COUNT_MISMATCH');$bytes=(int)$s['byte_count']+strlen($canonical);if(isset($m['_native'])&&($count>BatchImport::MAX_ROWS||$bytes>BatchImport::MAX_BYTES))throw new \InvalidArgumentException('IMPORT_TOTAL_LIMIT');if($count>self::MAX_ROWS||$bytes>self::MAX_BYTES)throw new \InvalidArgumentException('LARGE_TOTAL_LIMIT');
   $agg=json_decode($s['aggregate_json'],true,32,JSON_THROW_ON_ERROR);$values=[];$params=[];
   $scopes=$s['service_id']==='gsc'?SearchScope::checkChunk($db,$id,$rows,true):[];
   foreach($rows as $i=>$row){
    // Keep completeness across chunks. A replay returns before this loop.
    if(isset($agg['dimension_complete'])){
     foreach(['device','country'] as $field)if($row[$field]==='all')$agg['dimension_complete'][$field]=false;
    }
    $identity=$s['service_id']==='gsc'?[$row['date'],Input::key($row['query']),$row['url'],$row['device'],$row['country']]:[$row['date'],$row['url'],$row['channel']];
    $values[]='(?,?,?,?,UNHEX(?),UNHEX(?),UNHEX(?))';array_push($params,$id,(int)$s['row_count']+$i+1,hash('sha256',self::json($identity),true),self::json($row),...($scopes[$i]??[null,null,null]));
    foreach(($s['service_id']==='gsc'?['clicks','impressions']:['sessions','conversions','revenue_cents']) as $k)$agg['totals'][$k]=$k==='conversions'?AttributedCount::add($agg['totals'][$k]??0,$row[$k]):self::add($agg['totals'][$k]??0,$row[$k]);
    if($s['service_id']==='gsc')$agg['weighted_position']+=($row['position']??0)*$row['impressions'];elseif($row['converted_sessions']===null)$agg['converted_complete']=false;else $agg['totals']['converted_sessions']=self::add($agg['totals']['converted_sessions']??0,$row['converted_sessions']);
   }
   try{$db->prepare('INSERT INTO large_dataset_rows(dataset_id,row_no,identity_sha256,row_json,gsc_scope,gsc_device,gsc_country) VALUES'.implode(',',$values))->execute($params);}catch(\PDOException $e){if(($e->errorInfo[1]??0)===1062)throw new \DomainException('DUPLICATE_LARGE_ROW');throw $e;}
   $db->prepare('INSERT INTO large_dataset_chunks(dataset_id,sequence_no,payload_sha256) VALUES(?,?,?)')->execute([$id,$sequence,$digest]);
   $db->prepare('UPDATE large_datasets SET row_count=?,byte_count=?,next_sequence=next_sequence+1,aggregate_json=? WHERE id=?')->execute([$count,$bytes,self::json($agg),$id]);$r=self::read($db,$t,$u,$p,$id);$db->commit();return self::state($r);
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function finish(\PDO $db,int $t,int $u,int $p,string $id,int $rows,int $chunks,string $verifiedSourceHash):array{
  try{self::begin($db,$t,$u,$p);$s=self::read($db,$t,$u,$p,$id,true);
   if($rows<1||$rows!==(int)$s['row_count']||$chunks!==(int)$s['next_sequence']||!hash_equals($s['source_sha256'],$verifiedSourceHash))throw new \DomainException('LARGE_COMPLETION_MISMATCH');
   if($s['state']!=='COMPLETED')PilotLimits::rows($rows);
   $metadata=json_decode($s['metadata_json'],true,32,JSON_THROW_ON_ERROR);if(isset($metadata['_native'])&&$rows!==$metadata['_native']['expected_rows'])throw new \DomainException('NATIVE_FILE_INCOMPLETE');
   if ($s['state'] === 'COMPLETED') { $db->commit(); return self::state($s, true); }
   $db->prepare("UPDATE large_datasets SET state='COMPLETED' WHERE id=?")->execute([$id]);$s['state']='COMPLETED';$db->commit();return self::state($s);
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function summary(\PDO $db,int $t,int $u,int $p,string $id):array{
  self::status($db,$t,$u,$p,$id);$s=self::read($db,$t,$u,$p,$id);if($s['state']!=='COMPLETED')throw new \DomainException('LARGE_INCOMPLETE');$a=json_decode($s['aggregate_json'],true,32,JSON_THROW_ON_ERROR);$metrics=$a['totals'];
  if($s['service_id']==='gsc'){$i=$metrics['impressions'];$metrics['ctr']=$i?$metrics['clicks']/$i:null;$metrics['position']=$i?$a['weighted_position']/$i:null;}
  else{$metrics['converted_sessions']=$a['converted_complete']?($metrics['converted_sessions']??0):null;$metrics['conversion_rate']=$metrics['sessions']&&$metrics['converted_sessions']!==null?$metrics['converted_sessions']/$metrics['sessions']:null;}
  return self::state($s)+['metadata'=>json_decode($s['metadata_json'],true,32,JSON_THROW_ON_ERROR),'metrics'=>$metrics,'source'=>'USER_IMPORTED','independently_verified'=>false,'source_context'=>json_decode($s['metadata_json'],true,32,JSON_THROW_ON_ERROR)['_source_context']??null,'retained_rows'=>true,'scope'=>'COMPLETE_SUPPLIED_DATASET_NOT_PROVIDER_VERIFIED'];
 }
 public static function rows(\PDO $db,int $t,int $u,int $p,string $id,int $after=0,int $limit=100):array{
  self::status($db,$t,$u,$p,$id);if($after<0||$after>self::MAX_ROWS||$limit<1||$limit>500)throw new \InvalidArgumentException('INVALID_DATASET_CURSOR');$s=self::read($db,$t,$u,$p,$id);if($s['state']!=='COMPLETED')throw new \DomainException('LARGE_INCOMPLETE');
  $q=$db->prepare('SELECT row_no,row_json FROM large_dataset_rows WHERE dataset_id=? AND row_no>? ORDER BY row_no LIMIT '.$limit);$q->execute([$id,$after]);$rows=[];$next=$after;foreach($q as $row){$next=(int)$row['row_no'];$rows[]=json_decode($row['row_json'],true,32,JSON_THROW_ON_ERROR);}return ['rows'=>$rows,'next_cursor'=>$next,'has_more'=>$next<(int)$s['row_count'],'source_context'=>json_decode($s['metadata_json'],true,32,JSON_THROW_ON_ERROR)['_source_context']??null];
 }
 /** Bounded output and query timeout; exact decimal strings preserve large financial totals. */
 public static function groups(\PDO $db,int $t,int $u,int $p,string $id,string $dimension,string $after='',int $limit=25):array{
  $summary=self::summary($db,$t,$u,$p,$id);$service=$summary['service'];
  $allowed=$service==='gsc'?['query','url','device','country']:['url','channel'];
  if(!in_array($dimension,$allowed,true)||$limit<1||$limit>50)throw new \InvalidArgumentException('INVALID_DATASET_DIMENSION');Input::text($after,2048,true);
  $field=static fn(string $name):string=>"JSON_UNQUOTE(JSON_EXTRACT(row_json,'$.".$name."'))";
  $integer=static fn(string $name):string=>'CAST('.$field($name).' AS DECIMAL(24,0))';
  $key=$field($dimension).' COLLATE utf8mb4_bin';
  if($service==='gsc'){
   $i='SUM('.$integer('impressions').')';$clicks='SUM('.$integer('clicks').')';
   // Fixed scale keeps small ratios and accepted position decimals independent of div_precision_increment.
   $columns=$clicks.' AS clicks,'.$i.' AS impressions,CAST('.$clicks.' AS DECIMAL(50,30))/NULLIF('.$i.',0) AS ctr,SUM(CAST('.$field('position').' AS DECIMAL(38,30))*'.$integer('impressions').')/NULLIF('.$i.',0) AS position';
  }else{
   $converted="CASE WHEN SUM(JSON_TYPE(JSON_EXTRACT(row_json,'$.converted_sessions'))='NULL')=0 THEN SUM(".$integer('converted_sessions').') ELSE NULL END';
   $columns='SUM('.$integer('sessions').') AS sessions,'.$converted.' AS converted_sessions,SUM(CAST('.$field('conversions').' AS DECIMAL(30,6))) AS conversions,SUM('.$integer('revenue_cents').') AS revenue_cents';
  }
  $sql='SELECT /*+ MAX_EXECUTION_TIME(10000) */ '.$key.' AS group_key,COUNT(*) AS row_count,'.$columns.' FROM large_dataset_rows WHERE dataset_id=? AND '.$key.'>CONVERT(? USING utf8mb4) COLLATE utf8mb4_bin GROUP BY group_key ORDER BY group_key LIMIT '.($limit+1);
  $q=$db->prepare($sql);$q->execute([$id,$after]);$items=$q->fetchAll(\PDO::FETCH_ASSOC);$more=count($items)>$limit;if($more)array_pop($items);
  foreach($items as &$item){$item['row_count']=(int)$item['row_count'];}unset($item);
  return ['source_context'=>$summary['source_context'],'dimension'=>$dimension,'items'=>$items,'next_cursor'=>$items?$items[array_key_last($items)]['group_key']:$after,'has_more'=>$more,'numeric_encoding'=>'EXACT_DECIMAL_STRINGS','source'=>'USER_IMPORTED','independently_verified'=>false,'scope'=>'PROVIDED_DIMENSION_VALUES_NOT_PROVIDER_COMPLETENESS'];
 }
 /** Existing scalar factors remeasured over the whole retained dataset, not a preview. */
 public static function factors(\PDO $db,int $t,int $u,int $p,string $id,bool $dimensions=false):array{
  require_once __DIR__.'/../Seo/CanonicalFactorCatalog.php';$s=self::summary($db,$t,$u,$p,$id);$m=$s['metrics'];$items=[];
  $add=static function(string $factor,array $evidence,bool $measured)use(&$items,$s):void{$items[$factor]=['factor_id'=>$factor,'status'=>$measured?'OBSERVED':'NOT_MEASURED','source'=>'USER_IMPORTED_DATA','evidence'=>['dataset_id'=>$s['id'],'source_sha256'=>$s['source_sha256'],'rows'=>$s['rows'],'period'=>['start'=>$s['metadata']['start'],'end'=>$s['metadata']['end']],'measurement_version'=>self::VERSION,'source_context'=>$s['source_context'],'provider_independently_verified'=>false]+$evidence,'limitation'=>'Entire retained supplied dataset, not preview rows. Provider ownership, authenticity, freshness and coverage are unverified. No causal, ranking or business-benefit claim.'];};
  if($s['service']==='gsc')foreach(['K01'=>'impressions','K02'=>'clicks','K03'=>'ctr','K04'=>'position'] as $factor=>$metric)$add($factor,[$metric=>$m[$metric]],$m[$metric]!==null);
  else{
   $add('H25',['currency'=>$s['metadata']['currency'],'sessions'=>$m['sessions'],'converted_sessions'=>$m['converted_sessions'],'session_conversion_rate'=>$m['conversion_rate']],$m['conversion_rate']!==null);
   $add('H27',['currency'=>$s['metadata']['currency'],'sessions'=>$m['sessions'],'revenue_cents'=>$m['revenue_cents'],'revenue_minor_units_per_session'=>$m['sessions']?$m['revenue_cents']/$m['sessions']:null],$m['sessions']>0);
   foreach(['H31','O13'] as $factor)$add($factor,['currency'=>$s['metadata']['currency'],'revenue_cents'=>$m['revenue_cents']],true);
  }
  if($dimensions&&$s['service']==='gsc'){
   $state=self::read($db,$t,$u,$p,$id);
   $coverage=json_decode($state['aggregate_json'],true,32,JSON_THROW_ON_ERROR)['dimension_complete']??null;
   if($coverage===null){
    // Legacy datasets can include chunks written before the flags existed.
    $q=$db->prepare("SELECT /*+ MAX_EXECUTION_TIME(10000) */ COUNT(*) AS n,
      MIN(JSON_UNQUOTE(JSON_EXTRACT(row_json,'$.device')) <> 'all') AS device,
      MIN(JSON_UNQUOTE(JSON_EXTRACT(row_json,'$.country')) <> 'all') AS country
      FROM large_dataset_rows WHERE dataset_id=?");
    $q->execute([$id]);
    $coverage=$q->fetch(\PDO::FETCH_ASSOC);
    if((int)$coverage['n']!==$s['rows'])throw new \DomainException('LARGE_INCOMPLETE');
   }
   foreach(['K05'=>'query','K06'=>'url','K07'=>'device','K08'=>'country'] as $factor=>$dimension){
    $complete=in_array($dimension,['query','url'],true)||!empty($coverage[$dimension]);
    $add($factor,['dimension'=>$dimension,'dimension_complete'=>$complete,
      'group_action'=>$complete?'groups':null,'aggregation'=>'SUM_CLICKS_IMPRESSIONS_WEIGHTED_POSITION'],$complete);
   }
  }elseif($dimensions){
   // pageLocation describes page views. It does not establish landing-page scope.
   $add('O11',['url_dimension'=>null,'reason'=>'LANDING_PAGE_DIMENSION_REQUIRED'],false);
  }
  $catalog=\AIVisiory\Seo\CanonicalFactorCatalog::load(dirname(__DIR__,2).'/config/factors.json');$report=\AIVisiory\Seo\CanonicalFactorCatalog::report($catalog,['factors'=>$items]);return ['source_context'=>$s['source_context'],'version'=>self::VERSION,'factors'=>array_intersect_key($report['factors'],$items),'fully_accepted'=>false];
 }
 public static function erase(\PDO $db,int $t,int $u,int $p,string $id,bool $openOnly=false):void{
  try{self::begin($db,$t,$u,$p);LegalHold::assertUnheld($db,$t,$p);$s=self::read($db,$t,$u,$p,$id,true);
   // A concurrent finish may have committed since the browser checked status.
   if($openOnly&&$s['state']!=='OPEN')throw new \DomainException('LARGE_NOT_OPEN');
   $plan=['dataset_id'=>$id,'rows'=>(int)$s['row_count'],'bytes'=>(int)$s['byte_count']];
   $db->prepare('DELETE FROM large_datasets WHERE id=?')->execute([$id]);Policy::audit($db,$t,'PROJECT',$p,$u,null,'LARGE_DATASET_DELETED',bin2hex(random_bytes(16)),Policy::hash($plan),$plan);$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
