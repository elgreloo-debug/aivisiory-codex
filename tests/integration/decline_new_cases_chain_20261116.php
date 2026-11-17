<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Store,View,Pdf};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$n=0;$profiles=0;
function nc(bool $b,string $label):void{global $n;if(!$b)throw new RuntimeException($label);$n++;}
try{
 $cases=json_decode(file_get_contents(__DIR__.'/../fixtures/decline_semantic_extension_20261116.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
 foreach($cases as $case)foreach(['en','ru','ua'] as $lang){
  $c=['page_url'=>'https://example.com/chain-new','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];$history=[];
  foreach($case['dates'] as $i=>$date)$history[]=['date'=>$date,'value'=>$case['values'][$i]];
  $data=['history'=>$history,'content_context'=>$c];$key=bin2hex(random_bytes(16));$save=Store::save($f->db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);
  nc(!$save['replayed'],'fresh');$a=Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$save['report_id']);$r=$a['result'];
  nc(count($r['detail']['alerts'])===count($case['indices']),'literal-count');nc($r['detail']['content_context']==$c,'identity');nc(count($r['recommendations'])===count($case['indices']),'recommendations');
  $texts=[html_entity_decode(strip_tags(View::render($a,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'),PdfUnicodeText::extract(Pdf::render($a,$lang))];
  foreach($case['indices'] as $j=>$i){$alert=$r['detail']['alerts'][$j];nc($alert['date']===$case['dates'][$i]&&$alert['previous_date']===$case['dates'][$i-1],'dates');nc(sprintf('%.0f',$alert['previous'])===(string)$case['values'][$i-1]&&sprintf('%.0f',$alert['current'])===(string)$case['values'][$i],'exact-values');nc(abs($alert['change_percent']-$case['percents'][$j])<0.000001,'percent');
   foreach($texts as $text)foreach([$c['page_url'],$case['dates'][$i],(string)$case['values'][$i-1],(string)$case['values'][$i]] as $literal)nc(str_contains($text,$literal),'presentation');
  }
  $replay=Store::save($f->db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);nc($replay['replayed']&&$replay['report_id']===$save['report_id'],'replay');nc(Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$save['report_id'])===$a,'unchanged');$profiles++;
 }
 $q=$f->db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$q->execute([$f->tenant]);nc((int)$q->fetchColumn()===count($cases)*3,'exact-row-count');
 echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles,'cases'=>count($cases),'scope'=>'Current literal fixture set x3locales through real MySQL save,replay,HTML andPDF extracted text;not manual/source/full acceptance']).PHP_EOL;
}finally{$f->db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
