<?php
declare(strict_types=1);
namespace AIVisiory\Platform;

/** Reads the newest checked-in release audit and its complete service/factor matrices. */
final class ReadinessSnapshot {
 public static function load(string $projectRoot):array {
  $verification=rtrim($projectRoot,'/\\').'/verification';$candidates=glob($verification.'/v*/full_audit_v*.json')?:[];$latest=null;$version=-1;
  foreach($candidates as $path)if(preg_match('~/(?:v(\d+))/full_audit_v\1\.json$~',$path,$m)){if((int)$m[1]>$version){$version=(int)$m[1];$latest=$path;}}
  if(!is_string($latest)||$version<1)throw new \RuntimeException('READINESS_AUDIT_NOT_FOUND');
  $audit=self::readJson($latest,524288);if((int)($audit['version_number']??$version)!==$version&&($audit['version']??null)!=='v'.$version)throw new \RuntimeException('READINESS_AUDIT_VERSION_MISMATCH');
  $dir=dirname($latest);$factors=self::readCsv($dir.'/FACTOR_349_STATUS_MATRIX_v'.$version.'.csv');$services=self::readCsv($dir.'/SERVICE_35_DEVELOPMENT_MATRIX_v'.$version.'.csv');
  $factorTotal=(int)($audit['factors_total']??$audit['factors']['total']??0);$serviceTotal=(int)($audit['services_total']??$audit['services']['total']??0);
  if($factorTotal<1||$serviceTotal<1||count($factors)!==$factorTotal||count($services)!==$serviceTotal)throw new \RuntimeException('READINESS_MATRIX_COUNT_MISMATCH');
  $factorCertified=0;foreach($factors as $row)if(self::isCertified($row['end_to_end_certified']??''))$factorCertified++;
  $serviceCertified=0;foreach($services as $row)if(self::isCertified($row['e2e_certified']??''))$serviceCertified++;
  $auditFactorCertified=(int)($audit['factor_e2e_certified']??$audit['factors']['e2e_certified']??-1);$auditServiceCertified=(int)($audit['service_e2e_certified']??$audit['services']['e2e_certified']??-1);
  if($factorCertified!==$auditFactorCertified||$serviceCertified!==$auditServiceCertified)throw new \RuntimeException('READINESS_MATRIX_CERTIFICATION_MISMATCH');
  return ['version'=>'v'.$version,'audit'=>$audit,'factors'=>$factors,'services'=>$services,'factor_total'=>$factorTotal,'service_total'=>$serviceTotal,'factor_certified'=>$factorCertified,'service_certified'=>$serviceCertified,'factor_blocked'=>$factorTotal-$factorCertified,'service_blocked'=>$serviceTotal-$serviceCertified];
 }
 private static function isCertified(mixed $value):bool{return in_array(strtoupper(trim((string)$value)),['YES','TRUE','1','PASS'],true);}
 private static function readJson(string $path,int $limit):array {
  if(!is_file($path)||filesize($path)>$limit)throw new \RuntimeException('READINESS_AUDIT_UNAVAILABLE');$raw=file_get_contents($path);if(!is_string($raw))throw new \RuntimeException('READINESS_AUDIT_UNAVAILABLE');$data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);if(!is_array($data))throw new \RuntimeException('READINESS_AUDIT_INVALID');return $data;
 }
 private static function readCsv(string $path):array {
  if(!is_file($path)||filesize($path)>8388608)throw new \RuntimeException('READINESS_MATRIX_UNAVAILABLE');$f=fopen($path,'rb');if($f===false)throw new \RuntimeException('READINESS_MATRIX_UNAVAILABLE');$header=fgetcsv($f);if(!is_array($header)){fclose($f);throw new \RuntimeException('READINESS_MATRIX_INVALID');}$header[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$header[0]);$rows=[];
  while(($line=fgetcsv($f))!==false){if($line===[null])continue;if(count($line)!==count($header)){fclose($f);throw new \RuntimeException('READINESS_MATRIX_INVALID');}$row=array_combine($header,$line);if(!is_array($row))throw new \RuntimeException('READINESS_MATRIX_INVALID');$rows[]=$row;if(count($rows)>1000){fclose($f);throw new \RuntimeException('READINESS_MATRIX_TOO_LARGE');}}
  fclose($f);return $rows;
 }
}
