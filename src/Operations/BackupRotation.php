<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
require_once __DIR__.'/EncryptedSnapshot.php';
/** Private local rotation. Never deletes an unverified/unowned filename or a pre-existing archive. */
final class BackupRotation {
 public static function run(\PDO $db,string $directory,string $key,int $keep=7):array {
  if($keep<1||$keep>365||strlen($key)!==32)throw new \InvalidArgumentException('INVALID_BACKUP_ROTATION');
  if(!is_dir($directory)&&!mkdir($directory,0700,true))throw new \RuntimeException('BACKUP_DIRECTORY_UNAVAILABLE');$real=realpath($directory);$public=realpath(__DIR__.'/../../public');if(!$real||$real===$public||str_starts_with($real,$public.DIRECTORY_SEPARATOR)||is_link($directory))throw new \InvalidArgumentException('PRIVATE_BACKUP_DIRECTORY_REQUIRED');chmod($real,0700);
  $lock=fopen($real.'/rotation.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new \DomainException('BACKUP_ROTATION_BUSY');chmod($real.'/rotation.lock',0600);$path=null;
  try{
   $name='snapshot-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.aiv';$path=$real.'/'.$name;$meta=EncryptedSnapshot::export($db,$path,$key);EncryptedSnapshot::read($path,$key);
   $manifest=['file'=>$name,'sha256'=>hash_file('sha256',$path),'bytes'=>filesize($path),'verified_at'=>gmdate('c'),'created_epoch'=>sprintf('%.6f',microtime(true))];$sidecar=$path.'.json';if(file_put_contents($sidecar,json_encode($manifest,JSON_THROW_ON_ERROR))===false)throw new \RuntimeException('BACKUP_MANIFEST_WRITE_FAILED');chmod($sidecar,0600);
   $owned=[];$order=[];foreach(glob($real.'/snapshot-*.aiv.json')?:[] as $file){$base=substr($file,0,-5);if(!preg_match('/^snapshot-[0-9]{8}-[0-9]{6}-[a-f0-9]{12}\.aiv$/D',basename($base))||is_link($file)||is_link($base)||!is_file($base))continue;$m=json_decode((string)file_get_contents($file),true);if(!is_array($m)||($m['file']??null)!==basename($base)||!hash_equals((string)($m['sha256']??''),(string)hash_file('sha256',$base)))continue;try{EncryptedSnapshot::read($base,$key);}catch(\Throwable $e){continue;}$owned[]=$base;$order[$base]=(float)($m['created_epoch']??filemtime($base));}
   usort($owned,static fn($a,$b)=>$order[$b]<=>$order[$a]?:strcmp($b,$a));$owned=array_values(array_unique(array_merge([$path],array_values(array_diff($owned,[$path])))));$removed=[];
   foreach(array_slice($owned,$keep) as $old){if(!unlink($old))throw new \RuntimeException('BACKUP_ROTATION_REMOVE_FAILED');unlink($old.'.json');$removed[]=basename($old);}
   return ['created'=>$name,'verified'=>true,'retained'=>min(count($owned),$keep),'removed'=>$removed,'backup'=>$meta];
  }catch(\Throwable $e){if($path!==null&&is_file($path)&&!is_file($path.'.json'))unlink($path);throw $e;}
  finally{flock($lock,LOCK_UN);fclose($lock);}
 }
 public static function verifyDirectory(string $directory,string $key):array {
  $rows=[];foreach(glob(rtrim($directory,'/').'/snapshot-*.aiv.json')?:[] as $sidecar){$path=substr($sidecar,0,-5);$ok=false;try{$m=json_decode((string)file_get_contents($sidecar),true,16,JSON_THROW_ON_ERROR);if(is_link($path)||!is_file($path)||($m['file']??null)!==basename($path)||!hash_equals((string)($m['sha256']??''),(string)hash_file('sha256',$path)))throw new \DomainException('BACKUP_CHECKSUM_MISMATCH');EncryptedSnapshot::read($path,$key);$ok=true;}catch(\Throwable $e){}$rows[]=['file'=>basename($path),'valid'=>$ok];}return ['files'=>$rows,'ok'=>$rows!==[]&&!in_array(false,array_column($rows,'valid'),true)];
 }
}
