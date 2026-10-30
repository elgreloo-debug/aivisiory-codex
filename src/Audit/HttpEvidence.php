<?php
declare(strict_types=1);
namespace AIVisiory\Audit;
/** User supplied HTTP capture; never asserted to be independently verified or fetched. */
final class HttpEvidence {
 public static function normalize(array $input):array {
  if($input===[])return [];
  if(array_is_list($input)||array_diff(array_keys($input),['status','observed_at','headers','ttfb_ms','response_ms']))throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');
  if(!isset($input['status'],$input['observed_at'])||!is_int($input['status'])||$input['status']<100||$input['status']>599||!is_string($input['observed_at'])||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$input['observed_at']))throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');
  $dt=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$input['observed_at'],new \DateTimeZone('UTC'));
  if(!$dt||$dt->format('Y-m-d\TH:i:s\Z')!==$input['observed_at'])throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');
  $headers=$input['headers']??[];if(!is_array($headers)||count($headers)>8)throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');
  $normalized=[];
  foreach($headers as $key=>$value){
   if(!is_string($key)||!in_array(strtolower($key),['x-robots-tag','location','content-type','cache-control'],true))throw new \InvalidArgumentException('UNSUPPORTED_HTTP_HEADER');
   $key=strtolower($key);$values=is_string($value)?[$value]:$value;
   if(!is_array($values)||!array_is_list($values)||count($values)>8)throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');
   foreach($values as $v){if(!is_string($v)||strlen($v)>2048||!preg_match('//u',$v)||preg_match('/[\x00-\x1f\x7f]/',$v))throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');$normalized[$key][]=trim($v);}
  }
  ksort($normalized);$out=['status'=>$input['status'],'observed_at'=>$input['observed_at'],'headers'=>$normalized];
  foreach(['ttfb_ms','response_ms'] as $key)if(array_key_exists($key,$input)){if((!is_int($input[$key])&&!is_float($input[$key]))||!is_finite((float)$input[$key])||$input[$key]<0||$input[$key]>3600000)throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');$out[$key]=$input[$key];}
  if(isset($out['ttfb_ms'],$out['response_ms'])&&$out['response_ms']<$out['ttfb_ms'])throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');
  if(strlen(json_encode($out,JSON_THROW_ON_ERROR))>8192)throw new \InvalidArgumentException('INVALID_HTTP_EVIDENCE');
  return $out;
 }
 public static function checks(array $evidence,array $htmlChecks):array {
  if(!$evidence)return [];
  $headers=$evidence['headers'];$raw=implode(', ',$headers['x-robots-tag']??[]);
  // Parse only unscoped or Googlebot directives. Do not apply other crawlers' restrictions to Google.
  $noindex=false;
  foreach($headers['x-robots-tag']??[] as $line){$scoped=false;foreach(preg_split('/[,;]/',$line) as $part){$part=strtolower(trim($part));
   if(preg_match('/^([a-z0-9_-]+)\s*:\s*(.*)$/D',$part,$m)){if(!in_array($m[1],['unavailable_after','max-snippet','max-image-preview','max-video-preview'],true))$scoped=!in_array($m[1],['googlebot'],true);$part=$m[2];}
   if(!$scoped&&preg_match('/(?:^|\s)(?:noindex|none)(?:\s|$)/',$part))$noindex=true;
  }}
  $metaNoindex=false;$metaMeasured=false;foreach($htmlChecks as $c)if($c['code']==='NOINDEX_META'){$metaMeasured=true;if($c['status']==='ISSUE')$metaNoindex=true;}
  $make=static fn($code,$factors,$status,$data,$severity)=>['code'=>$code,'factors'=>$factors,'status'=>$status,'evidence'=>$data,'severity'=>$severity,'source'=>'USER_SUPPLIED_HTTP_CAPTURE'];
  return [
   $make('HTTP_STATUS',['A01','A26'],$evidence['status']>=200&&$evidence['status']<300?'PASS':($evidence['status']>=400?'ISSUE':'REVIEW'),['status'=>$evidence['status'],'observed_at'=>$evidence['observed_at']],'high'),
   $make('HTTP_ROBOTS',['A04'],!isset($headers['x-robots-tag'])?'NOT_MEASURED':($noindex?'ISSUE':'PASS'),['google_or_global_noindex'=>$noindex,'scope'=>'provided_headers_only'],'high'),
   $make('HTTP_META_CONFLICT',['A35'],(!$metaMeasured||!isset($headers['x-robots-tag']))?'NOT_MEASURED':($noindex!==$metaNoindex?'ISSUE':'PASS'),['header_noindex'=>$noindex,'meta_noindex'=>$metaNoindex,'scope'=>'restrictions_are_combined_not_overridden'],'high'),
   $make('HTTP_REDIRECT',['A08'],$evidence['status']>=300&&$evidence['status']<400?'REVIEW':'NOT_APPLICABLE',['status'=>$evidence['status'],'location_present'=>isset($headers['location']),'scope'=>'single_response_not_chain_or_loop_validation'],'medium'),
  ];
 }
}
