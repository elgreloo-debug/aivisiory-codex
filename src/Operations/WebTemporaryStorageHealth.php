<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
/** Read-only Linux /tmp availability; no paths, cookies or automatic cleanup in results. */
final class WebTemporaryStorageHealth {
 public static function assess(int $free,int $total,int $freeInodes,int $totalInodes):array {
  if($free<0||$total<=0||$free>$total||$freeInodes<0||$totalInodes<=0||$freeInodes>$totalInodes)return self::unknown();
  $bytesLow=$free<8388608||$free/$total<0.10;
  $inodesLow=$freeInodes<64||$freeInodes/$totalInodes<0.05;
  return ['state'=>$bytesLow||$inodesLow?'LOW':'OK','requires_attention'=>$bytesLow||$inodesLow,'bytes_low'=>$bytesLow,'inodes_low'=>$inodesLow,'free_bytes'=>$free,'total_bytes'=>$total,'free_inodes'=>$freeInodes,'total_inodes'=>$totalInodes];
 }
 public static function unknown():array {return ['state'=>'UNKNOWN','requires_attention'=>true];}
 public static function parse(string $sample):array {
  if(!preg_match('/^([1-9][0-9]{0,9}):([0-9]{1,15}):([0-9]{1,15}):([0-9]{1,15}):([0-9]{1,15})\n?$/D',$sample,$m))return self::unknown();
  [$block,$available,$total,$inodes,$freeInodes]=array_map('intval',array_slice($m,1));
  if($total>intdiv(PHP_INT_MAX,$block)||$available>intdiv(PHP_INT_MAX,$block))return self::unknown();
  return self::assess($available*$block,$total*$block,$freeInodes,$inodes);
 }
 public static function inspect():array {
  if(!function_exists('proc_open')||!function_exists('proc_get_status')||!is_executable('/usr/bin/stat'))return self::unknown();
  $p=null;$pipes=[];
  try{
   // Fixed binary/arguments, no shell, bounded nonblocking read. %a excludes reserved blocks.
   $p=@proc_open(['/usr/bin/stat','-f','--format=%S:%a:%b:%c:%d','--','/tmp'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
   if(!is_resource($p))return self::unknown();
   if(!stream_set_blocking($pipes[1],false))return self::unknown();
   $deadline=hrtime(true)+1000000000;$sample='';
   do{
    $chunk=stream_get_contents($pipes[1],256);if($chunk===false)return self::unknown();$sample.=$chunk;
    if(strlen($sample)>128)return self::unknown();
    $status=proc_get_status($p);
    if(!$status['running']){$tail=stream_get_contents($pipes[1],256);if($tail===false)return self::unknown();$sample.=$tail;return $status['exitcode']===0?self::parse($sample):self::unknown();}
    usleep(10000);
   }while(hrtime(true)<$deadline);
   return self::unknown();
  }catch(\Throwable $e){return self::unknown();}
  finally{
   foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
   if(is_resource($p)){if(proc_get_status($p)['running'])proc_terminate($p,9);proc_close($p);}
  }
 }
}
