<?php
declare(strict_types=1);
namespace AIVisiory\Crawl;
require_once __DIR__.'/UrlReference.php';
/** Bounded UTF-8 REP matching: exact product groups, wildcard fallback, allow tie-break. */
final class RobotsPolicy {
 public static function evaluate(string $body,string $url,string $agent='Googlebot',int $status=200):array {
  if(strlen($body)>524288||!preg_match('//u',$body)||str_contains($body,"\0"))throw new \InvalidArgumentException('INVALID_ROBOTS_BODY');
  if(!preg_match('/^[a-z_-]{1,64}$/iD',$agent)||$status<100||$status>599)throw new \InvalidArgumentException('INVALID_ROBOTS_INPUT');
  $url=UrlReference::absolute($url);$agent=strtolower($agent);
  $base=['agent'=>$agent,'http_status'=>$status,'decision'=>'NOT_MEASURED','sitemaps'=>[],'matched_rule'=>null,'matched_group'=>null,'warnings'=>0,'scope'=>'provided_robots_response_not_index_coverage'];
  // Google treats429 as server unavailability, unlike other4xx robots responses.
  if($status===429)return array_replace($base,['decision'=>'UNREACHABLE']);
  if($status>=400&&$status<500)return array_replace($base,['decision'=>'NO_RULES_HTTP_4XX']);
  if($status<200||$status>=300)return array_replace($base,['decision'=>$status>=500?'UNREACHABLE':'NOT_MEASURED']);
  $groups=[];$agents=[];$rules=[];$hasRules=false;$warnings=0;$maps=[];
  $flush=static function()use(&$groups,&$agents,&$rules,&$hasRules):void {if($agents)$groups[]=['agents'=>$agents,'rules'=>$rules];$agents=[];$rules=[];$hasRules=false;};
  $body=preg_replace('/^\xEF\xBB\xBF/','',$body);
  foreach(preg_split('/\r\n|\n|\r/',$body) as $line){
   $line=trim(explode('#',$line,2)[0]);if($line==='')continue;
   if(!str_contains($line,':')){$warnings++;continue;}[$key,$value]=explode(':',$line,2);$key=strtolower(trim($key));$value=trim($value);
   if($key==='user-agent'){
    if($hasRules)$flush();if($value==='*'||preg_match('/^[a-z_-]{1,64}$/iD',$value))$agents[]=strtolower($value);else $warnings++;
   }elseif(in_array($key,['allow','disallow'],true)){
    if(!$agents){$warnings++;continue;}$hasRules=true;
    if($value==='')continue;
    if($value[0]!=='/'||strlen($value)>2048||preg_match('/[\x00-\x20\x7f]/',$value)){$warnings++;continue;}
    if(count($rules)>=4096||substr_count($value,'*')>32)throw new \InvalidArgumentException('ROBOTS_RULE_LIMIT');
    $rules[]=['allow'=>$key==='allow','pattern'=>$value];
   }elseif($key==='sitemap'){
    try{$map=UrlReference::absolute($value);$maps[$map]=true;}catch(\InvalidArgumentException $e){$warnings++;}
   }
  }
  $flush();$specific=[];$fallback=[];
  foreach($groups as $g){if(in_array($agent,$g['agents'],true))$specific=array_merge($specific,$g['rules']);if(in_array('*',$g['agents'],true))$fallback=array_merge($fallback,$g['rules']);}
  $hasSpecific=count(array_filter($groups,static fn($g)=>in_array($agent,$g['agents'],true)))>0;$selected=$hasSpecific?$specific:$fallback;
  $u=parse_url($url);$target=self::octets(($u['path']??'/').(isset($u['query'])?'?'.$u['query']:''),false);$best=null;$bestLength=-1;
  if(($u['path']??'/')!=='/robots.txt')foreach($selected as $rule){
   $pattern=self::octets($rule['pattern']);$end=str_ends_with($pattern,'$');if($end)$pattern=substr($pattern,0,-1);
   $regex='~(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=128)^'.str_replace('\\*','.*',preg_quote($pattern,'~')).($end?'$':'').'~D';
   $length=strlen(rawurldecode(str_replace('*','',$pattern)));
   $match=preg_match($regex,$target);if($match===false)throw new \RuntimeException('ROBOTS_MATCH_LIMIT');
   if($match===1&&($length>$bestLength||($length===$bestLength&&$rule['allow']))){$best=$rule;$bestLength=$length;}
  }
  return array_replace($base,['decision'=>$best!==null&&!$best['allow']?'DISALLOWED':'ALLOWED','matched_rule'=>$best?['type'=>$best['allow']?'allow':'disallow','pattern'=>$best['pattern']]:null,'matched_group'=>$hasSpecific?$agent:($fallback?'*':null),'sitemaps'=>array_keys($maps),'warnings'=>$warnings]);
 }
 private static function octets(string $s,bool $pattern=true):string {
  $s=preg_replace_callback('/%([0-9a-f]{2})/i',static function($m){$c=chr(hexdec($m[1]));return preg_match('/^[a-zA-Z0-9._~-]$/D',$c)?$c:'%'.strtoupper($m[1]);},$s);
  $out='';for($i=0;$i<strlen($s);$i++){$n=ord($s[$i]);$out.=($n>=128||(!$pattern&&in_array($s[$i],['*','$'],true)))?sprintf('%%%02X',$n):$s[$i];}return $out;
 }
}
