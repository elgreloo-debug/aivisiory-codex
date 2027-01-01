<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/StagingFiles.php';
require_once __DIR__.'/../Dashboard/ProjectRepository.php';
require_once __DIR__.'/../Operations/PrivateOperationsPath.php';
require_once __DIR__.'/NativeLargeImportFile.php';require_once __DIR__.'/SourceFileReceipt.php';
/** Pilot only: original bytes -> bounded server parsing -> existing import methods. */
final class RawSourceImport {
 public const VERSION='raw-source-import-20261115',TYPE='application/vnd.aivisiory.source',HEADER_BYTES=32768;
 public const MAX_STAGED_SOURCES=8,MIN_FREE_BYTES=1073741824;
 /** Reserve a complete source for each in-flight writer plus the new writer. Conservative even if some bytes are already written. */
 public static function hasStagingCapacity(float $free,int $active):bool {
  return $active>=0&&$active<self::MAX_STAGED_SOURCES&&is_finite($free)&&$free>=self::MIN_FREE_BYTES+($active+1)*PilotLimits::MAX_SOURCE_FILE_BYTES;
 }
 public static function header($stream):array {
  $line=fgets($stream,self::HEADER_BYTES+2);if(!is_string($line)||strlen($line)>self::HEADER_BYTES||!str_ends_with($line,"\n"))throw new \InvalidArgumentException('INVALID_SOURCE_HEADER');
  try{$h=json_decode($line,true,24,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \InvalidArgumentException('INVALID_SOURCE_HEADER',0,$e);}if(!is_array($h)||array_is_list($h)||array_diff(array_keys($h),['csrf','project_id','service','metadata','request_key','format','lang','sha256']))throw new \InvalidArgumentException('INVALID_SOURCE_HEADER');
  if(!is_int($h['project_id']??null)||$h['project_id']<1||!in_array($h['service']??null,['gsc','ga4'],true)||!is_array($h['metadata']??null)||array_is_list($h['metadata'])||!is_string($h['request_key']??null)||!preg_match('/^[a-f0-9]{32}$/D',$h['request_key'])||!is_string($h['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$h['sha256'])||!in_array($h['format']??null,['csv','ndjson','jsonl','json'],true))throw new \InvalidArgumentException('INVALID_SOURCE_HEADER');return $h;
 }
 public static function run(\PDO $db,int $tenant,int $user,string $kind,array $h,$stream):array {
  if(!PilotLimits::enabled())throw new \RuntimeException('RAW_SOURCE_DISABLED');if(!in_array($kind,['batch','large'],true)||$kind==='batch'&&!in_array($h['format'],['csv','json'],true))throw new \InvalidArgumentException('INVALID_SOURCE_HEADER');
  $project=$h['project_id'];if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$tenant,$user,$project))throw new \RuntimeException('FORBIDDEN');
  BatchImport::metadata($h['service'],$h['metadata'],$h['lang']??'en');
  $lock='raw-source:'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,12).':'.$project;$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new \RuntimeException('IMPORT_RATE_LIMIT');$file=null;$path=null;
  try{
   $configured=getenv('AIVISIORY_RAW_SOURCE_DIR');$dir=$configured===false||$configured===''?sys_get_temp_dir().'/aivisiory-source-imports':$configured;
   // An explicit mount must already exist with private permissions. Never fall back to RAM or create an arbitrary configured path.
   if(is_link($dir))throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');if($configured===false||$configured===''){if(!is_dir($dir)&&!@mkdir($dir,0700)&&!is_dir($dir))throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');}if(!is_dir($dir)||(fileperms($dir)&0077)!==0)throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
   try{\AIVisiory\Operations\PrivateOperationsPath::directory($dir);$gatePath=\AIVisiory\Operations\PrivateOperationsPath::file($dir.'/allocation.lock');}catch(\InvalidArgumentException $e){throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');}
   $gate=@fopen($gatePath,'c');if(!$gate)throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');if(!StagingFiles::sameFile($gatePath,$gate)||!@chmod($gatePath,0600)||!flock($gate,LOCK_EX)){fclose($gate);throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');}
   try{
    $remaining=StagingFiles::reclaim($dir);
    $attempt=$dir.'/attempt-'.hash('sha256',$lock.':'.$tenant.':'.$user);try{\AIVisiory\Operations\PrivateOperationsPath::file($attempt);}catch(\InvalidArgumentException $e){throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');}
    if(!is_file($attempt)&&$remaining['attempt']>=256)throw new \RuntimeException('IMPORT_RATE_LIMIT');
    StagingFiles::recordAttempt($attempt);
    $count=$remaining['source'];
    if($count>=self::MAX_STAGED_SOURCES)throw new \RuntimeException('IMPORT_RATE_LIMIT');if(!self::hasStagingCapacity((float)(disk_free_space($dir)?:0),$count))throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');$path=$dir.'/source-'.bin2hex(random_bytes(16)).'.'.$h['format'];$file=fopen($path,'x+b');if(!$file)throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');if(!@chmod($path,0600)||!flock($file,LOCK_EX))throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');}finally{flock($gate,LOCK_UN);fclose($gate);}
   $hash=hash_init('sha256');$bytes=0;while(!feof($stream)){$block=fread($stream,65536);if($block===false||$block===''&&!feof($stream))throw new \RuntimeException('SOURCE_READ_FAILED');$bytes+=strlen($block);PilotLimits::sourceBytes($bytes);hash_update($hash,$block);if(fwrite($file,$block)!==strlen($block))throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');}if(!fflush($file))throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');$sha=hash_final($hash);if($bytes===0)throw new \InvalidArgumentException('LARGE_FILE_SIZE');if(!hash_equals($h['sha256'],$sha))throw new \DomainException('LARGE_SOURCE_CHANGED');
   $envelope=$h['format']==='json'&&NativeLargeImportFile::recognizes($path);$info=$envelope?NativeLargeImportFile::inspectEnvelope($path,$h['service'],$h['metadata']):LargeImportFile::inspect($path,$h['service'],$h['metadata']);$metadata=$info['metadata_input']??$h['metadata'];$manifest=BatchImport::metadata($h['service'],$metadata,$h['lang']??'en');
   $chunks=static function()use($envelope,$path,$info,$h,$metadata):\Generator{if($envelope){yield from NativeLargeImportFile::envelopeChunks($path,$info);}else{foreach(LargeImportFile::chunks($path,$h['service'],$metadata) as $rows)yield ['rows'=>$rows];}};
   // Validate semantics and duplicates before creating any import state.
   $scope=new SearchScope();$seen=[];$total=0;$totals=[];foreach($chunks() as $payload){$input=isset($payload['native'])?NativeBatchImport::normalize($h['service'],$manifest,$payload['native']):$metadata+['rows'=>$payload['rows']];$allowed=$h['service']==='gsc'?['date','query','url','device','country','clicks','impressions','position']:['date','url','channel','sessions','converted_sessions','conversions','revenue_cents','currency'];foreach($input['rows'] as $row)if(array_diff(array_keys($row),$allowed))throw new \InvalidArgumentException('UNKNOWN_IMPORT_COLUMNS');$normalized=$h['service']==='gsc'?Analytics::gsc($input):Analytics::ga4($input);foreach($normalized['rows'] as $row){if($h['service']==='gsc')$scope->add($row['date'],$row['query'],$row['url'],$row['device'],$row['country']);
                $identity=$h['service']==='gsc'?[$row['date'],Input::key($row['query']),$row['url'],$row['device'],$row['country']]:[$row['date'],$row['url'],$row['channel']];$key=hash('sha256',json_encode($identity,JSON_THROW_ON_ERROR));if(isset($seen[$key]))throw new \DomainException('DUPLICATE_IMPORT_ROW');$seen[$key]=true;$total++;PilotLimits::rows($total);$metrics=$h['service']==='gsc'?['clicks','impressions']:['sessions','converted_sessions','conversions','revenue_cents'];foreach($metrics as $metric){$value=$row[$metric]??null;if($value===null)continue;if($metric==='conversions'){$totals[$metric]=AttributedCount::add($totals[$metric]??0,$value);continue;}$sum=$totals[$metric]??0;if(($value>0&&$sum>9007199254740991-$value)||($value<0&&$sum< -9007199254740991-$value))throw new \InvalidArgumentException('IMPORT_TOTAL_TOO_LARGE');$totals[$metric]=$sum+$value;}}}
   unset($scope,$seen);
   $receipt=['sha256'=>$sha,'bytes'=>$bytes,'format'=>$h['format'],'request_key'=>$h['request_key']];
   $state=$kind==='batch'?BatchImport::create($db,$tenant,$user,$project,$h['service'],$metadata,$h['request_key'],$h['lang']??'en',$receipt):LargeDataset::create($db,$tenant,$user,$project,$h['service'],$metadata,$sha,$h['request_key'],$receipt);$id=$state['id'];
   if($state['state']!=='COMPLETED'){$sequence=0;foreach($chunks() as $payload){$state=$kind==='batch'?BatchImport::append($db,$tenant,$user,$project,$id,$sequence,$payload):(isset($payload['native'])?LargeDataset::appendNative($db,$tenant,$user,$project,$id,$sequence,$payload['native']):LargeDataset::append($db,$tenant,$user,$project,$id,$sequence,$payload['rows']));$sequence++;}$state=$kind==='batch'?BatchImport::finish($db,$tenant,$user,$project,$id,$total,$sequence):LargeDataset::finish($db,$tenant,$user,$project,$id,$total,$sequence,$sha);}
   return ['version'=>self::VERSION,'result'=>$state,'source_file'=>$receipt];
  }finally{if($path!==null&&is_resource($file)&&StagingFiles::sameFile($path,$file))@unlink($path);if(is_resource($file))fclose($file);$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
 }
}
