<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
/** Pure preflight: never creates directories, changes permissions or follows symlinks. */
final class PrivateOperationsPath {
 private static function clean(string $path):string{
  if($path===''||$path[0]!=='/'||strlen($path)>4096||preg_match('~[\x00-\x1f\x7f\\\\]|(?:^|/)\.{1,2}(?:/|$)|//~',$path))throw new \InvalidArgumentException('PRIVATE_OPERATIONS_PATH_REQUIRED');
  $path=rtrim($path,'/');if($path==='')throw new \InvalidArgumentException('PRIVATE_OPERATIONS_PATH_REQUIRED');$part='';foreach(explode('/',ltrim($path,'/')) as $name){$part.='/'.$name;if(is_link($part))throw new \InvalidArgumentException('PRIVATE_OPERATIONS_PATH_REQUIRED');}
  $public=realpath(__DIR__.'/../../public');if($path===$public||str_starts_with($path,$public.'/'))throw new \InvalidArgumentException('PRIVATE_OPERATIONS_PATH_REQUIRED');return $path;
 }
 public static function directory(string $path,bool $future=false):string{
  $path=self::clean($path);$nearest=$path;while(!file_exists($nearest)&&$future)$nearest=dirname($nearest);
  if(!is_dir($nearest)||(fileperms($nearest)&0077)!==0||!is_readable($nearest)||!is_writable($nearest)||!is_executable($nearest))throw new \InvalidArgumentException('PRIVATE_OPERATIONS_DIRECTORY_REQUIRED');return $path;
 }
 public static function file(string $path,bool $required=false):string{
  $path=self::clean($path);self::directory(dirname($path));
  if(file_exists($path)){if(!is_file($path)||(fileperms($path)&0777)!==0600||!is_readable($path))throw new \InvalidArgumentException('PRIVATE_OPERATIONS_FILE_REQUIRED');}
  elseif($required)throw new \InvalidArgumentException('PRIVATE_OPERATIONS_FILE_REQUIRED');return $path;
 }
}
