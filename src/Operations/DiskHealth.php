<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
/** Read-only local filesystem signal; never deletes files or exposes paths. */
final class DiskHealth {
 public static function assess(int|float|false $free,int|float|false $total):array {
  if($free===false||$total===false||!is_finite((float)$free)||!is_finite((float)$total)||$free<0||$total<=0||$free>$total)return ['state'=>'UNKNOWN','requires_attention'=>true];
  $low=$free<1073741824||$free/$total<0.10;
  return ['state'=>$low?'LOW':'OK','requires_attention'=>$low,'free_bytes'=>(int)$free,'total_bytes'=>(int)$total];
 }
 public static function inspect(array $paths):array {
  $samples=[];$attention=false;
  foreach($paths as $label=>$path){if(!in_array($label,['application','backup'],true)||!is_string($path))throw new \InvalidArgumentException('INVALID_DISK_PROBE');
   $probe=$path;while(!file_exists($probe)&&dirname($probe)!==$probe)$probe=dirname($probe);
   $sample=is_dir($probe)?self::assess(@disk_free_space($probe),@disk_total_space($probe)):self::assess(false,false);
   $samples[$label]=$sample;$attention=$attention||$sample['requires_attention'];
  }
  if(!$samples)throw new \InvalidArgumentException('INVALID_DISK_PROBE');
  return ['requires_attention'=>$attention,'filesystems'=>$samples,'policy'=>'Warn below 1 GiB or 10 percent; no automatic deletion'];
 }
}
