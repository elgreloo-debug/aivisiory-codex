<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf,DeclinePdfSections as D,PdfText,Text,RecommendationValueText};
$n=0;$profiles=[];function dpc(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$directory=null;$output=getenv('AIVISIORY_DECLINE_COMPACT_OUT');if(is_string($output)&&$output!==''){
 if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$output)||str_contains($output,'..'))throw new RuntimeException('INVALID_OUTPUT');
 $root=dirname(__DIR__);$directory=$root.'/'.$output;
 for($at=$directory;$at!==$root;$at=dirname($at))if(is_link($at)||is_file($at.'/receipt.json')||is_file($at.'/ledger.json'))throw new RuntimeException('SEALED_OUTPUT');
 if(file_exists($directory))throw new RuntimeException('NEW_OUTPUT_REQUIRED');
 if(!mkdir($directory,0700,true))throw new RuntimeException('OUTPUT_CREATE_FAILED');
}

$history=[];$date=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$value=100.0;for($i=0;$i<365;$i++){$history[]=['date'=>$date->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$value];$value*=0.5;}
$norm=static fn(string $s):string=>preg_replace('/\s+/u',' ',trim($s));
foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin)foreach(['en','ru','uk','ua'] as $lang){
 $input=['history'=>$history];if($origin==='USER_IMPORTED')$input['_input_origin']=$origin;$r=Executor::run('decline_detection',$input,7,$lang);$saved=['id'=>42,'created_at'=>'2026-11-13 00:00:00','result'=>$r];$before=serialize($saved);dpc(D::supports($r),'bounded current producer selected');
 $pdf=Pdf::render($saved,$lang);$text=$norm(PdfUnicodeText::extract(preg_replace('~/Artifact BMC.*?EMC~s','',$pdf)));$pages=preg_match_all('~/Type /Page\s~',$pdf);
 $legacy=$saved;$legacy['result']['version']='decline-evidence-advice-20261113';dpc(!D::supports($legacy['result']),'legacy uses unchanged generic layout');$old=Pdf::render($legacy,$lang);$oldPages=preg_match_all('~/Type /Page\s~',$old);dpc($pages<$oldPages,'compact has fewer pages than generic same-payload legacy control');
 $head=D::headings($lang);dpc(str_contains($text,$head[0])&&str_contains($text,$head[1]),'localized section headings');$last=-1;
 foreach($r['detail']['alerts'] as $i=>$alert){
  $needle=($i+1).'. '.$alert['previous_date'].' → '.$alert['date'];
  $position=strpos($text,$needle);
  dpc($position!==false&&$position>$last,'all chronological observation headings');
  $last=$position;
  $next=$r['detail']['alerts'][$i+1]??null;
  $end=$next===null?strlen($text):strpos($text,($i+2).'. '.$next['previous_date'].' → '.$next['date'],$position+strlen($needle));
  dpc($end!==false,'next observation heading found');
  $finding=substr($text,$position,$end-$position);
  $rec=$r['recommendations'][$i];
  dpc(str_contains($text,$rec['recommendation_id']),'each recommendation ID retained');
  dpc(str_contains($text,$norm($rec['problem'])),'all individual problems');
  dpc(str_contains($text,$norm($rec['recommended_fix'])),'all individual fixes');
  foreach($rec['implementation_steps'] as $step)dpc(str_contains($text,$norm($step)),'all implementation steps');

  // Compare the exported evidence to its original numbers, independently of the
  // production formatter and PHP's precision for casting floats to strings.
  $evidence=$r['checks'][$i]['evidence'];
  $labels=match($lang){
   'ru'=>['Предыдущее значение','Текущее значение','Изменение','Интервал в календарных днях','Предыдущая дата','Текущая дата','Важность'],
   'uk','ua'=>['Попереднє значення','Поточне значення','Зміна','Інтервал у календарних днях','Попередня дата','Поточна дата','Важливість'],
   default=>['Previous value','Current value','Change','Calendar-day interval','Previous date','Current date','Severity']
  };
  foreach(['previous','current','change_percent','comparison_days'] as $index=>$field){
   $suffix=$field==='change_percent'?'%':'';
   $pattern='~(?:^| )'.preg_quote($labels[$index],'~').': (-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?)'.$suffix.'(?= |$)~';
   $matched=preg_match($pattern,$finding,$matches);
   dpc($matched===1&&(float)json_decode($matches[1],true,512,JSON_THROW_ON_ERROR)===(float)$evidence[$field],'exact finding number '.$field);
   unset($evidence[$field]);
  }
  foreach(['previous_date','date','severity'] as $index=>$field){
   $value=$field==='severity'?PdfText::state($evidence[$field],$lang):$evidence[$field];
   dpc(str_contains($finding,$labels[4+$index].': '.$value),'localized '.$field);
   unset($evidence[$field]);
  }
  foreach(PdfText::evidence($evidence,$lang) as $line)dpc(str_contains($finding,$norm($line)),'all nonnumeric finding evidence');
 }
 dpc(serialize($saved)===$before,'export leaves report immutable');dpc(str_contains($pdf,'/StructTreeRoot')&&str_contains($pdf,'/ParentTree'),'tagged structure retained, not PDF-UA certification');
 $cost=RecommendationValueText::value($r['recommendations'][0],'cost',($r['recommendations'][0]['priority_inputs']['estimated_cost']??$r['recommendations'][0]['cost_basis']),$lang);dpc(substr_count($text,$cost)===1,'shared unknown cost disclosed exactly once');
 $file='compact-'.($origin==='USER_IMPORTED'?'imported':'supplied').'-'.$lang.'.pdf';if($directory!==null){$path=$directory.'/'.$file;if(file_exists($path))throw new RuntimeException('NEW_PROOF_REQUIRED');file_put_contents($path,$pdf);}$profiles[]=['origin'=>$origin,'lang'=>$lang,'pages'=>$pages,'generic_control_pages'=>$oldPages,'pdf_bytes'=>strlen($pdf),'file'=>$file];unset($pdf,$old,$text);
}
// Never hide suppressed observations when there are no recommendation objects.
foreach(['en','ru','uk','ua'] as $lang){$input=['history'=>array_slice($history,0,3),'_source_context'=>['complete'=>false]];$r=Executor::run('decline_detection',$input,7,$lang);$saved=['id'=>43,'created_at'=>'2026-11-13 00:00:00','result'=>$r];dpc(D::supports($r)&&count($r['recommendations'])===0,'suppression supported');$text=PdfUnicodeText::extract(Pdf::render($saved,$lang));dpc(str_contains($text,'2024-01-02')&&str_contains($text,'2024-01-03'),'suppressed observations retained');foreach($r['limits'] as $limit)dpc(str_contains($norm($text),$norm($limit)),'quality limitations retained');}
$small=Executor::run('decline_detection',['history'=>array_slice($history,0,3)],7);$bad=$small;$bad['checks'][0]['evidence']['date']='wrong';dpc(!D::supports($bad),'mismatched evidence falls back');$bad=$small;$bad['source']='GROQ';dpc(!D::supports($bad),'other sources do not use local template');
$keys=array_keys(Text::errors('en'));foreach(['ru','uk','ua'] as $lang){dpc(array_keys(Text::errors($lang))===$keys,'error translation keys match');foreach(Text::errors($lang) as $message)dpc(is_string($message)&&trim($message)!=='','all translated errors nonempty');}
if($directory!==null)file_put_contents($directory.'/compact-profile.json',json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL);echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>$profiles]).PHP_EOL;
