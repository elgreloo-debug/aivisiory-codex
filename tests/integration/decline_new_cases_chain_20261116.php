<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Store,View,Pdf};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$imported=getenv('AIVISIORY_DECLINE_CHAIN_IMPORTED')?:'NO';if(!in_array($imported,['NO','YES'],true))throw new RuntimeException('INVALID_CHAIN_ORIGIN_SELECTION');
$f=new LargeDatasetFixture();$n=0;$profiles=0;$extraProfiles=0;
function nc(bool $b,string $label):void{global $n;if(!$b)throw new RuntimeException($label);$n++;}
try{
 $cases=json_decode(file_get_contents(__DIR__.'/../fixtures/decline_semantic_extension_20261116.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
 foreach($cases as $case)foreach(['en','ru','ua'] as $lang){
  $c=['page_url'=>'https://example.com/chain-new','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];$history=[];
  foreach($case['dates'] as $i=>$date)$history[]=['date'=>$date,'value'=>$case['values'][$i]];
  $data=['history'=>$history,'content_context'=>$c];if($imported==='YES')$data['_input_origin']='USER_IMPORTED';$key=bin2hex(random_bytes(16));$save=Store::save($f->db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);
  nc(!$save['replayed'],'fresh');$a=Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$save['report_id']);$r=$a['result'];
  nc(count($r['detail']['alerts'])===count($case['indices']),'literal-count');nc($r['detail']['content_context']==$c,'identity');nc(count($r['recommendations'])===count($case['indices']),'recommendations');
  nc($r['source']===($imported==='YES'?'USER_IMPORTED':'USER_SUPPLIED_DATA'),'source preserved');
  foreach($r['recommendations'] as $rec)nc($rec['evidence']['observations']['content_context']==$c,'advice evidence identity');
  $texts=[html_entity_decode(strip_tags(View::render($a,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'),PdfUnicodeText::extract(Pdf::render($a,$lang))];
  foreach($case['indices'] as $j=>$i){$alert=$r['detail']['alerts'][$j];nc($alert['date']===$case['dates'][$i]&&$alert['previous_date']===$case['dates'][$i-1],'dates');nc(sprintf('%.0f',$alert['previous'])===(string)$case['values'][$i-1]&&sprintf('%.0f',$alert['current'])===(string)$case['values'][$i],'exact-values');nc(abs($alert['change_percent']-$case['percents'][$j])<0.000001,'percent');
   foreach($texts as $text)foreach([$c['page_url'],$case['dates'][$i],(string)$case['values'][$i-1],(string)$case['values'][$i]] as $literal)nc(str_contains($text,$literal),'presentation');
  }
  $replay=Store::save($f->db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);nc($replay['replayed']&&$replay['report_id']===$save['report_id'],'replay');nc(Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$save['report_id'])===$a,'unchanged');$profiles++;
  if($imported==='YES'){
   $next=Store::save($f->db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,bin2hex(random_bytes(16)),$lang);$again=Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$next['report_id']);
   nc(!$next['replayed']&&$next['report_id']!==$save['report_id'],'explicit reanalysis new report');nc($again['result']['metrics']===$r['metrics']&&$again['result']['detail']['alerts']===$r['detail']['alerts'],'reanalysis observations stable');nc(Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$save['report_id'])===$a,'reanalysis preserves history');
   $f->db->prepare('DELETE FROM service_runs WHERE tenant_id=? AND id=?')->execute([$f->tenant,$next['report_id']]);
   if($case['id']===$cases[0]['id']){
    $denied=static function(callable $fn,string $expected):void{try{$fn();throw new LogicException('ACCESS_ACCEPTED');}catch(RuntimeException $e){nc($e->getMessage()===$expected,'access reason '.$expected);}};
    $denied(fn()=>Store::get($f->db,$f->tenant,$f->other,$f->projects[0],$save['report_id']),'LOCAL_REPORT_NOT_FOUND');
    $denied(fn()=>Store::get($f->db,$f->tenant,$f->user,$f->projects[1],$save['report_id']),'LOCAL_REPORT_NOT_FOUND');
    $f->db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$f->projects[0],$f->user]);
    try{$denied(fn()=>Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$save['report_id']),'FORBIDDEN');$denied(fn()=>Store::save($f->db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,bin2hex(random_bytes(16)),$lang),'FORBIDDEN');}
    finally{$f->db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$f->projects[0],$f->user]);}
    nc(Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$save['report_id'])===$a,'restore access preserves report');
    $sampled=$data;$sampled['_source_context']=['sampled'=>true];$ss=Store::save($f->db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$sampled,bin2hex(random_bytes(16)),$lang);$sr=Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$ss['report_id']);
    nc($sr['result']['recommendations']===[]&&count($sr['result']['detail']['alerts'])===count($case['indices']),'sampled observations not false zero');nc($sr['result']['detail']['data_quality']['independently_verified']===false,'sampled source unverified');
    $html=View::render($sr,$lang);$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);nc((new DOMXPath($dom))->query('//details[@class="recommendation"]')->length===0,'sampled HTML no advice');
    $warning=match($lang){'ru'=>'Рекомендации по снижению отключены','ua'=>'Рекомендації щодо зниження вимкнено',default=>'Decline recommendations are disabled'};
    nc(str_contains($html,$warning),'sampled HTML warning');nc(str_contains(preg_replace('/\s+/u',' ',PdfUnicodeText::extract(Pdf::render($sr,$lang))),$warning),'sampled PDF warning');$extraProfiles++;
    $f->db->prepare('DELETE FROM service_runs WHERE tenant_id=? AND id=?')->execute([$f->tenant,$ss['report_id']]);
   }
  }
 }
 $q=$f->db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$q->execute([$f->tenant]);nc((int)$q->fetchColumn()===count($cases)*3,'exact-row-count');
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'cases'=>count($cases),'origin'=>$imported==='YES'?'USER_IMPORTED':'USER_SUPPLIED_DATA','extra_profiles'=>$extraProfiles,'scope'=>'Current literal fixture set x3locales through MySQL/HTML/PDF text/replay;imported selection adds reanalysis,first-case ACL/revocation and sampled presentation;not manual/provider/full acceptance']).PHP_EOL;
}finally{$f->db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
