<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/StreamSnapshot.php';
/** Separate namespace: legacy archives and unknown/corrupt files are never deleted. */
final class StreamBackupRotation {
 private static function inspect(string $sidecar,#[\SensitiveParameter] string $key):array{
  $path=substr($sidecar,0,-5);$name=basename($path);
  if(!preg_match('/^stream-[0-9]{8}-[0-9]{6}-[a-f0-9]{12}\.aivs$/D',$name)||is_link($sidecar)||is_link($path)||!is_file($sidecar)||!is_file($path)||filesize($sidecar)>16384)throw new \DomainException('INVALID_BACKUP_MANIFEST');
  $m=json_decode(file_get_contents($sidecar),true,16,JSON_THROW_ON_ERROR);
  if(!is_array($m)||($m['file']??null)!==$name||($m['format']??null)!=='aivisiory-stream-v1'||!is_string($m['sha256']??null)||!hash_equals($m['sha256'],hash_file('sha256',$path))||($m['bytes']??null)!==filesize($path)||!is_numeric($m['created_epoch']??null)||!is_finite((float)$m['created_epoch']))throw new \DomainException('BACKUP_CHECKSUM_MISMATCH');
  StreamSnapshot::verify($path,$key);return ['path'=>$path,'epoch'=>(float)$m['created_epoch']];
 }
 public static function run(\PDO $db,string $directory,#[\SensitiveParameter] string $key,int $keep=7):array{
  if($keep<1||$keep>365||strlen($key)!==32)throw new \InvalidArgumentException('INVALID_BACKUP_ROTATION');
  if(is_link($directory)||(!is_dir($directory)&&!mkdir($directory,0700,true)))throw new \InvalidArgumentException('PRIVATE_BACKUP_DIRECTORY_REQUIRED');$real=realpath($directory);$public=realpath(__DIR__.'/../../public');if(!$real||$real===$public||str_starts_with($real,$public.DIRECTORY_SEPARATOR))throw new \InvalidArgumentException('PRIVATE_BACKUP_DIRECTORY_REQUIRED');chmod($real,0700);
  $lockPath=$real.'/stream-rotation.lock';if(is_link($lockPath))throw new \InvalidArgumentException('PRIVATE_BACKUP_LOCK_REQUIRED');$lock=fopen($lockPath,'c');if(!$lock)throw new \RuntimeException('BACKUP_LOCK_UNAVAILABLE');chmod($lockPath,0600);if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new \DomainException('BACKUP_ROTATION_BUSY');}
  $path=null;$published=false;$created=false;
  try{
   $name='stream-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.aivs';$path=$real.'/'.$name;$meta=StreamSnapshot::export($db,$path,$key);$created=true;
   $manifest=['file'=>$name,'format'=>'aivisiory-stream-v1','sha256'=>$meta['sha256'],'bytes'=>$meta['bytes'],'created_epoch'=>sprintf('%.6f',microtime(true)),'verified_at'=>gmdate('c')];$m=fopen($path.'.json','xb');if(!$m)throw new \RuntimeException('BACKUP_MANIFEST_WRITE_FAILED');chmod($path.'.json',0600);
   try{$json=json_encode($manifest,JSON_THROW_ON_ERROR);if(fwrite($m,$json)!==strlen($json)||!fflush($m)||(function_exists('fsync')&&!fsync($m)))throw new \RuntimeException('BACKUP_MANIFEST_WRITE_FAILED');}finally{fclose($m);}$published=true;
   $valid=[['path'=>$path,'epoch'=>(float)$manifest['created_epoch']]];$preserved=[];foreach(glob($real.'/stream-*.aivs.json')?:[] as $sidecar){if($sidecar===$path.'.json')continue;try{$valid[]=self::inspect($sidecar,$key);}catch(\Throwable $e){$preserved[]=basename(substr($sidecar,0,-5));}}
   usort($valid,static fn($a,$b)=>$b['epoch']<=>$a['epoch']?:strcmp($b['path'],$a['path']));$owned=array_column($valid,'path');$owned=array_values(array_unique(array_merge([$path],array_values(array_diff($owned,[$path])))));$removed=[];
   foreach(array_slice($owned,$keep) as $old){if(!unlink($old)||!unlink($old.'.json'))throw new \RuntimeException('BACKUP_ROTATION_REMOVE_FAILED');$removed[]=basename($old);}
   return ['created'=>$name,'format'=>'aivisiory-stream-v1','verified'=>true,'retained'=>min(count($owned),$keep),'removed'=>$removed,'unverified_preserved'=>$preserved,'requires_attention'=>$preserved!==[],'backup'=>$meta];
  }catch(\Throwable $e){if($created&&!$published){if(is_file($path))unlink($path);if(is_file($path.'.json'))unlink($path.'.json');}throw $e;}
  finally{flock($lock,LOCK_UN);fclose($lock);}
 }
 public static function verifyDirectory(string $directory,#[\SensitiveParameter] string $key):array{
  $rows=[];foreach(glob(rtrim($directory,'/').'/stream-*.aivs.json')?:[] as $sidecar){$valid=false;try{self::inspect($sidecar,$key);$valid=true;}catch(\Throwable $e){}$rows[]=['file'=>basename(substr($sidecar,0,-5)),'valid'=>$valid];}
  return ['files'=>$rows,'ok'=>$rows!==[]&&!in_array(false,array_column($rows,'valid'),true)];
 }
}
