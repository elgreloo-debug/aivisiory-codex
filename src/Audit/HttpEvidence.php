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
 public static function disallowsIndex(array $evidence,string $agent):bool {
  $tokens=self::robotTokens($evidence,$agent);
  return isset($tokens['none'])||isset($tokens['noindex']);
 }
 private static function robotTokens(array $evidence,string $agent):array {
  // Each repeated header starts with a global scope. Never copy raw header data into a report.
  $tokens=[];
  foreach($evidence['headers']['x-robots-tag']??[] as $line){
   $applies=true;
   foreach(preg_split('/[,;]/',strtolower($line)) as $part){
    $part=trim($part);
    if(preg_match('/^([^\s:]+)\s*:\s*(.*)$/D',$part,$match)){
     if(in_array($match[1],['unavailable_after','max-snippet','max-image-preview','max-video-preview'],true))continue;
     $applies=$match[1]===strtolower(trim($agent));
     $part=$match[2];
    }
    if(!$applies)continue;
    foreach(preg_split('/\s+/',$part) as $word){
     if(in_array($word,['index','noindex','follow','nofollow','all','none'],true))$tokens[$word]=true;
    }
   }
  }
  return $tokens;
 }
 public static function checks(array $evidence,array $htmlChecks):array {
  if(!$evidence)return [];
  $headers=$evidence['headers'];
  $tokens=self::robotTokens($evidence,'googlebot');
  $meta=[];
  foreach($htmlChecks as $row){
   if($row['code']==='ROBOTS_CONFLICT')$meta=array_filter(explode(',',$row['evidence']['directives']??''));
  }
  $expand=static function(array $words):array{
   $set=array_fill_keys($words,true);
   if(isset($set['none']))$set+=['noindex'=>true,'nofollow'=>true];
   if(isset($set['all']))$set+=['index'=>true,'follow'=>true];
   return $set;
  };
  $header=$expand(array_keys($tokens));
  $html=$expand($meta);
  $conflicts=[];$comparable=false;
  foreach(['index'=>'noindex','follow'=>'nofollow'] as $allow=>$deny){
   if((isset($header[$allow])||isset($header[$deny]))&&(isset($html[$allow])||isset($html[$deny])))$comparable=true;
   if(isset($header[$allow],$html[$deny])||isset($header[$deny],$html[$allow])||isset($header[$allow],$header[$deny]))$conflicts[]="$allow/$deny";
  }
  $noindex=isset($header['noindex']);
  $indexStatus=$noindex?'ISSUE':(isset($header['index'])?'PASS':'NOT_MEASURED');
  $comparison=$conflicts?'ISSUE':($comparable?'PASS':'NOT_MEASURED');
  $common=['observed_at'=>$evidence['observed_at'],'header_directives'=>implode(', ',array_keys($tokens))];
  $make=static fn($code,$factors,$status,$data,$severity)=>['code'=>$code,'factors'=>$factors,'status'=>$status,'evidence'=>$data,'severity'=>$severity,'source'=>'USER_SUPPLIED_HTTP_CAPTURE'];
  return [
   $make('HTTP_STATUS',['A01','A26'],$evidence['status']>=200&&$evidence['status']<300?'PASS':($evidence['status']>=400?'ISSUE':'REVIEW'),['status'=>$evidence['status'],'observed_at'=>$evidence['observed_at']],'high'),
   $make('HTTP_ROBOTS',['A04'],$indexStatus,$common+['google_or_global_noindex'=>$indexStatus==='NOT_MEASURED'?null:$noindex],'high'),
   $make('HTTP_META_CONFLICT',['A35'],$comparison,$common+['meta_directives'=>implode(', ',$meta),'opposing_rules'=>implode(', ',$conflicts)],'high'),
   $make('HTTP_REDIRECT',['A08'],$evidence['status']>=300&&$evidence['status']<400?'REVIEW':'NOT_APPLICABLE',['status'=>$evidence['status'],'location_present'=>isset($headers['location']),'scope'=>'single_response_not_chain_or_loop_validation'],'medium'),
  ];
 }
}
