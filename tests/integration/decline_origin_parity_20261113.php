<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,Pdf};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$pdfPath=null;$requested=getenv('AIVISIORY_ORIGIN_PDF_OUT');
if($requested!==false){
 $root=realpath(__DIR__.'/../..');$base=realpath($root.'/verification');$parent=realpath(dirname($root.'/'.$requested));
 if(!preg_match('~^verification/[A-Za-z0-9_./-]+\.pdf$~D',$requested)||str_contains($requested,'..')||$parent===false||($parent!==$base&&!str_starts_with($parent,$base.'/')))throw new RuntimeException('INVALID_PROOF_PATH');
 for($dir=dirname($root.'/'.$requested);$dir!==$root&&$dir!==dirname($dir);$dir=dirname($dir))if(is_link($dir)||is_file($dir.'/receipt.json')||is_file($dir.'/ledger.json'))throw new RuntimeException('REFUSE_SEALED_OUTPUT');
 $pdfPath=$root.'/'.$requested;if(file_exists($pdfPath)||is_link($pdfPath))throw new RuntimeException('NEW_PROOF_REQUIRED');
}
$f=new LargeDatasetFixture();$db=$f->db;$n=0;$sizes=[];
function doi(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 $h=[];$d=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$v=100.0;for($i=0;$i<365;$i++){$h[]=['date'=>$d->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$v];$v*=0.5;}
 foreach(['en','ru','uk','ua'] as $lang){$numeric=null;$baseKey=bin2hex(random_bytes(16));foreach([false,true] as $imported){$input=['history'=>$h];if($imported)$input['_input_origin']='USER_IMPORTED';$key=$imported?bin2hex(random_bytes(16)):$baseKey;
  if($imported)try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,$baseKey,$lang);throw new LogicException('changed origin replay accepted');}catch(DomainException $e){doi($e->getMessage()==='IDEMPOTENCY_CONFLICT','origin changes require new request key');}
  $saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,$key,$lang);$r=Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id']);$report=$r['result'];$source=$imported?'USER_IMPORTED':'USER_SUPPLIED_DATA';doi($r['source']===$source&&$report['source']===$source,'stored origin retained');doi($report['metrics']['points_checked']===365&&$report['metrics']['alerts']===364&&count($report['recommendations'])===364,'full maximum retained');doi($report['detail']['data_quality']['independently_verified']===false,'not provider authenticated');if($numeric===null)$numeric=$report['detail']['alerts'];else doi($report['detail']['alerts']===$numeric,'identical observed evidence');
  $q=$db->prepare('SELECT OCTET_LENGTH(report_json) FROM service_runs WHERE id=?');$q->execute([$saved['report_id']]);$bytes=(int)$q->fetchColumn();$sizes[$lang][$source]=$bytes;doi($bytes>524288&&$bytes<=2097152,'bounded large record');doi(Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,$key,$lang)['replayed'],'same-origin replay');doi(Store::get($db,$f->tenant,$f->user,$f->projects[0],$saved['report_id'])===$r,'immutable saved report');
  foreach([[$f->other,$f->projects[0]],[$f->user,$f->projects[1]]] as [$user,$project])try{Store::get($db,$f->tenant,$user,$project,$saved['report_id']);throw new LogicException('foreign report read');}catch(RuntimeException $e){doi($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','origin cannot bypass ACL');}
  if($imported&&$lang==='ru'){$pdf=Pdf::render($r,'ru');doi(str_starts_with($pdf,'%PDF-'),'actual imported maximum PDF');if($pdfPath!==null){$stream=fopen($pdfPath,'x');if($stream===false)throw new RuntimeException('NEW_PROOF_REQUIRED');try{if(fwrite($stream,$pdf)!==strlen($pdf))throw new RuntimeException('PROOF_WRITE_FAILED');}finally{fclose($stream);}}}
 }}
 echo json_encode(['status'=>'PASS','checks'=>$n,'report_bytes'=>$sizes,'peak_bytes'=>memory_get_peak_usage(true),'scope'=>'Actual disposable MySQL both origins/max365/364/provenance/replay/ACL;one actual imported maximum RU PDF;own rows removed']).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
