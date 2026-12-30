<?php
declare(strict_types=1);
namespace AIVisiory\AI;
/** Runtime-only secret loader. Never persists or returns a secret in status/diagnostics. */
final class GroqRuntimeSecret {
 public static function load():string {
  $env=getenv('GROQ_API_KEY');$path=getenv('GROQ_API_KEY_FILE');$hasEnv=is_string($env)&&$env!=='';$hasFile=is_string($path)&&$path!=='';
  // Legacy settings are valid only in an isolated test and only for the fixed Groq endpoint.
  if(!$hasEnv&&!$hasFile&&getenv('AIVISIORY_ENV')==='test'&&getenv('AIVISIORY_DISPOSABLE_DB')==='YES'
    &&getenv('AI_API_URL')==='https://api.groq.com/openai/v1/chat/completions'){
   $env=getenv('AI_API_KEY');$hasEnv=is_string($env)&&$env!=='';
  }
  if($hasEnv&&$hasFile)throw new \RuntimeException('GROQ_SECRET_AMBIGUOUS');
  if(!$hasEnv&&!$hasFile)throw new \RuntimeException('GROQ_SECRET_NOT_CONFIGURED');
  if($hasFile){
   clearstatcache(true,$path);
   if(!str_starts_with($path,'/')||!is_file($path)||is_link($path))throw new \RuntimeException('GROQ_SECRET_FILE_UNSAFE');
   $real=realpath($path);$public=realpath(__DIR__.'/../../public');
   if(!$real||$public&&($real===$public||str_starts_with($real,$public.'/')))throw new \RuntimeException('GROQ_SECRET_FILE_UNSAFE');
   for($node=$path;$node!=='/';$node=dirname($node))if(is_link($node))throw new \RuntimeException('GROQ_SECRET_FILE_UNSAFE');
   $stat=stat($path);if(!$stat||!in_array($stat['mode']&0777,[0400,0600],true)||!function_exists('posix_geteuid')||$stat['uid']!==posix_geteuid()||$stat['size']>1024)throw new \RuntimeException('GROQ_SECRET_FILE_UNSAFE');
   $handle=fopen($path,'rb');if(!$handle)throw new \RuntimeException('GROQ_SECRET_UNREADABLE');
   try{$opened=fstat($handle);if(!$opened||$opened['ino']!==$stat['ino']||$opened['dev']!==$stat['dev']||($opened['mode']&0777)!==($stat['mode']&0777))throw new \RuntimeException('GROQ_SECRET_FILE_UNSAFE');$env=stream_get_contents($handle,1025);}finally{fclose($handle);}
   if(!is_string($env)||strlen($env)>1024)throw new \RuntimeException('GROQ_SECRET_UNREADABLE');$env=rtrim($env,"\r\n");
  }
  if(!preg_match('/^gsk_[A-Za-z0-9_-]{20,160}$/D',$env))throw new \RuntimeException('GROQ_SECRET_INVALID_FORMAT');
  return $env;
 }
 public static function status():array {
  try{self::load();return ['status'=>'CONFIGURED_FORMAT_VALID','source'=>getenv('GROQ_API_KEY_FILE')?'FILE':'ENV','authenticated'=>false,'production_enabled'=>false];}
  catch(\RuntimeException $e){return ['status'=>$e->getMessage(),'authenticated'=>false,'production_enabled'=>false];}
 }
}
