<?php
declare(strict_types=1);
require_once __DIR__.'/provenance.php';
$now=strtotime('2026-12-19T06:00:00Z');
function trial(array $m,array $export,string $expect='consistent'):void {
 global $now;
 $bytes=json_encode($export,JSON_THROW_ON_ERROR);
 $m['sha256']??=hash('sha256',$bytes);
 $m['row_count']??=count($export['rows']);
 try{
  $r=StoreExportPreflight::check($m,$bytes,$now);
  if(!$r['consistent']||$r['provider_verified'])throw new RuntimeException('incorrect scope');
  $actual='consistent';
 }catch(InvalidArgumentException $e){$actual=$e->getMessage();}
 if($actual!==$expect)throw new RuntimeException("$actual instead of $expect");
 echo "PASS $m[factor] $actual\n";
}
foreach(['M11','M18','M22'] as $factor){
 $e=['factor'=>$factor,'project'=>'test','source'=>'account-1','captured_at'=>'2026-12-19T05:59:30Z'];
 $m=$e+['max_age_seconds'=>30];
 if($factor==='M22'){
  $m+=['cohort'=>'sample','from'=>'2026-12-18T00:00:00Z','to'=>'2026-12-19T00:00:00Z','funnel'=>[2,2,2,2]];
  foreach(['a','b'] as $v)foreach(['view','cart','checkout','purchase'] as $i=>$stage)
   $e['rows'][]=['visit'=>$v,'stage'=>$stage,'event'=>$v.$i,'cohort'=>'sample','at'=>"2026-12-18T00:00:0".$i."Z"]+($i===3?['order'=>$v]:[]);
  foreach([['event','a3','duplicate_event'],['order','a','duplicate_order'],['cohort','extra','cohort'],['at',$m['to'],'outside_period'],['stage','view','sequence']] as [$k,$v,$reason]){
   $bad=$e;$bad['rows'][7][$k]=$v;trial($m,$bad,$reason);
  }
  trial(['funnel'=>[2,2,2,1]]+$m,$e,'totals');
 }else{
  $row=['sku'=>'TEA-1']+($factor==='M11'?['variant'=>'red','price'=>'1.90','currency'=>'USD']:['warehouse'=>'west','status'=>'InStock']);
  $m+=$row;$e['rows']=[$row];
  trial($m,['rows'=>[$row,$row]]+$e,'ambiguous_sku');
  trial(['sku'=>'other']+$m,$e,'ambiguous_sku');
  if($factor==='M11'){
   trial(['price'=>'0']+$m,$e,'amount');
   trial(['variant'=>'blue']+$m,$e,'ambiguous_sku');
  }else{
   trial(['status'=>'OutOfStock']+$m,$e,'stock');
   trial(['warehouse'=>'east']+$m,$e,'ambiguous_sku');
  }
 }
 trial($m,$e);
 trial(['max_age_seconds'=>29]+$m,$e,'freshness');
 trial(['source'=>'account-2']+$m,$e,'binding');
 trial(['project'=>'another']+$m,$e,'binding');
 trial(['row_count'=>0]+$m,$e,'incomplete');
 trial(['sha256'=>str_repeat('0',64)]+$m,$e,'digest');
 foreach(['2026-12-19T06:00:01Z'=>'freshness','2026-02-30T00:00:00Z'=>'date'] as $ts=>$reason)
  trial(['captured_at'=>$ts]+$m,['captured_at'=>$ts]+$e,$reason);
}
