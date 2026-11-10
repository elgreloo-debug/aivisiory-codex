<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/LargeImportFile.php';
use AIVisiory\ServiceWorkbench\{LargeDataset as D,LargeImportFile as F};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$root=dirname(__DIR__,2);$out=$root.'/'.(getenv('AIVISIORY_JSON_CLI_OUT')?:'verification/large-json-array-2026-11-09');
if(!str_starts_with($out,$root.'/verification/')||str_contains($out,'..'))throw new RuntimeException('INVALID_OUTPUT');for($parent=$out;$parent!==$root;$parent=dirname($parent))if(is_link($parent)||is_file($parent.'/receipt.json'))throw new RuntimeException('SEALED_PROOF');
if(file_exists($out.'/integration.json')||file_exists($out.'/receipt.json'))throw new RuntimeException('NEW_PROOF_REQUIRED');
if(!is_dir($out))mkdir($out,0775,true);
putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');$f=new LargeDatasetFixture();$n=0;$details=[];
$small=getenv('AIVISIORY_JSON_CLI_SMALL')==='YES';$sourceRows=$small?1001:7000;
$dir=sys_get_temp_dir().'/large-json-cli-'.bin2hex(random_bytes(8));mkdir($dir,0700);
function jsonCliCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function jsonCliRun(string $file,string $service,string $metadata,int $user,?string $key=null):array{
 global $f,$root,$dir;
 $args=[PHP_BINARY,'-d','memory_limit=32M','-d','auto_append_file='.$dir.'/meter.php',$root.'/scripts/import_large_dataset.php','--file='.$file,'--service='.$service,'--metadata='.$metadata,'--tenant='.$f->tenant,'--user='.$user,'--project='.$f->projects[0],'--key='.($key??bin2hex(random_bytes(16)))];
 $process=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);if(!is_resource($process))throw new RuntimeException('CLI_PROCESS_FAILED');fclose($pipes[0]);
 $stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($process);
 return ['exit_code'=>$code,'stdout'=>$stdout,'stderr'=>$stderr];
}
try{
 file_put_contents($dir.'/meter.php',"<?php fwrite(STDERR,'PEAK_BYTES='.memory_get_peak_usage(true).PHP_EOL);");
 $metadata=['start'=>'2026-10-01','end'=>'2026-10-31'];file_put_contents($dir.'/metadata.json',json_encode($metadata));
 $file=$dir.'/gsc.json';$handle=fopen($file,'wb');fwrite($handle,"\xEF\xBB\xBF[\n");
 for($i=0;$i<$sourceRows;$i++){
  $row=['date'=>'2026-10-20','query'=>str_repeat('q',480).sprintf('%05d',$i),'url'=>'https://example.org/'.str_repeat('p',1980).'/'.$i,'clicks'=>1,'impressions'=>2,'position'=>3];
  fwrite($handle,($i?",\n":'').json_encode($row,JSON_UNESCAPED_SLASHES));
 }
 fwrite($handle,"\n]\n");fclose($handle);
 $sourceBytes=filesize($file);$sourceHash=hash_file('sha256',$file);jsonCliCheck(($small?$sourceBytes<16*1024*1024:$sourceBytes>16*1024*1024),'selected source profile byte bound');
 $key=bin2hex(random_bytes(16));$run=jsonCliRun($file,'gsc',$dir.'/metadata.json',$f->user,$key);jsonCliCheck($run['exit_code']===0,'CLI completed: '.$run['stderr']);$summary=json_decode($run['stdout'],true,32,JSON_THROW_ON_ERROR);
 jsonCliCheck($summary['state']==='COMPLETED'&&$summary['rows']===$sourceRows,'all canonical rows retained');jsonCliCheck($summary['source_sha256']===$sourceHash,'consumed source hashbound tocompletion');
 jsonCliCheck($summary['metrics']['clicks']===$sourceRows&&$summary['metrics']['impressions']===2*$sourceRows&&$summary['metrics']['ctr']===0.5&&(float)$summary['metrics']['position']===3.0,'independent sums andweighted position');
 jsonCliCheck($summary['source']==='USER_IMPORTED'&&!$summary['independently_verified']&&$summary['billing_status']==='NOT_BILLABLE','no provider/billing promotion');
 preg_match('/PEAK_BYTES=(\d+)/',$run['stderr'],$peak);jsonCliCheck(isset($peak[1])&&(int)$peak[1]<32*1024*1024,'successful import within32MiB PHP limit');
 $id=$summary['id'];$first=D::rows($f->db,$f->tenant,$f->user,$f->projects[0],$id,0,1);$last=D::rows($f->db,$f->tenant,$f->user,$f->projects[0],$id,$sourceRows-1,1);
 jsonCliCheck($first['rows'][0]['query']===str_repeat('q',480).'00000'&&$last['rows'][0]['query']===str_repeat('q',480).sprintf('%05d',$sourceRows-1)&&!$last['has_more'],'first/last rows exact without preview truncation');
 $reader=F::chunks($file,'gsc',$metadata);foreach($reader as $batch){$replay=D::append($f->db,$f->tenant,$f->user,$f->projects[0],$id,0,$batch);break;}unset($reader);jsonCliCheck($replay['replayed']&&$replay['rows']===$sourceRows,'completed chunk replay doesnotdouble count');
 foreach([[$f->other,$f->projects[0]],[$f->user,$f->projects[1]]] as [$user,$project])try{D::summary($f->db,$f->tenant,$user,$project,$id);throw new LogicException('foreign dataset accepted');}catch(RuntimeException $e){jsonCliCheck($e->getMessage()==='LARGE_DATASET_NOT_FOUND','owner/project isolation');}
 $factors=D::factors($f->db,$f->tenant,$f->user,$f->projects[0],$id)['factors'];jsonCliCheck($factors['K01']['evidence']['impressions']===2*$sourceRows&&$factors['K02']['evidence']['clicks']===$sourceRows,'whole retained dataset factor input');
 $details['large_source']=['bytes'=>$sourceBytes,'rows'=>$sourceRows,'sha256'=>$sourceHash,'chunks'=>$summary['next_sequence'],'php_memory_limit'=>'32M','peak_allocated_bytes'=>(int)$peak[1],'metrics'=>$summary['metrics']];
 // A full CLI replay must preserve both the completed dataset ID and totals.
 $replayRun=jsonCliRun($file,'gsc',$dir.'/metadata.json',$f->user,$key);jsonCliCheck($replayRun['exit_code']===0,'CLI replay succeeds');$replaySummary=json_decode($replayRun['stdout'],true,32,JSON_THROW_ON_ERROR);jsonCliCheck($replaySummary['id']===$id&&$replaySummary['metrics']===$summary['metrics'],'CLI replay neither creates nor double-counts');
 file_put_contents($dir.'/changed.json','[{"date":"2026-10-20","query":"different","url":"https://example.org/a","clicks":1,"impressions":2,"position":3}]');$changed=jsonCliRun($dir.'/changed.json','gsc',$dir.'/metadata.json',$f->user,$key);jsonCliCheck($changed['exit_code']===1&&trim($changed['stderr'])==='LARGE_REPLAY_CONFLICT','changed source cannot reuse committed key');
 $before=D::listing($f->db,$f->tenant,$f->user,$f->projects[0]);
 // Structural errors anywhere in the file must be rejected before dataset creation.

 $bad=$dir.'/trailing.json';$handle=fopen($bad,'wb');fwrite($handle,'[');for($i=0;$i<501;$i++)fwrite($handle,($i?',':'').json_encode(['date'=>'2026-10-20','query'=>'bad'.$i,'url'=>'https://example.org/'.$i,'clicks'=>1,'impressions'=>2,'position'=>3]));fwrite($handle,'] invalid-tail');fclose($handle);
 $run=jsonCliRun($bad,'gsc',$dir.'/metadata.json',$f->user);jsonCliCheck($run['exit_code']===1&&trim($run['stderr'])==='LARGE_JSON_SYNTAX','strict trailing dataerror throughCLI');
 $list=D::listing($f->db,$f->tenant,$f->user,$f->projects[0]);jsonCliCheck($list===$before,'invalid tail creates no dataset and preserves prior data');
 $invalidFiles=[
  'empty.json'=>'',
  'bad.ndjson'=>"{\"query\":\"valid\"}\n{broken",
  'quote.csv'=>"Date,Query,Page,Clicks,Impressions,Position\n2026-10-20,\"unterminated",
  'oversize.json'=>'[{"text":"'.str_repeat('x',65537).'"}]',
  'depth.json'=>'[{"x":'.str_repeat('[',16).'1'.str_repeat(']',16).'}]',
  'not-json.json'=>'{"rows":[]}',
  'unknown.ext'=>'[]'
 ];
 foreach($invalidFiles as $name=>$text){file_put_contents($dir.'/'.$name,$text);$badRun=jsonCliRun($dir.'/'.$name,'gsc',$dir.'/metadata.json',$f->user);jsonCliCheck($badRun['exit_code']===1&&$badRun['stdout']==='','invalid file fails without success output '.$name);jsonCliCheck(D::listing($f->db,$f->tenant,$f->user,$f->projects[0])===$before,'invalid file creates no DB dataset '.$name);}
 file_put_contents($dir.'/bad-meta.json',json_encode(['start'=>'bad','end'=>'2026-10-31']));$badRun=jsonCliRun($dir.'/not-json.json','gsc',$dir.'/bad-meta.json',$f->user);jsonCliCheck(trim($badRun['stderr'])==='INVALID_DATE'&&D::listing($f->db,$f->tenant,$f->user,$f->projects[0])===$before,'metadata validated before source scan and DB create');
 $jsonl=$dir.'/rows.jsonl';$stream=fopen($jsonl,'wb');fwrite($stream,"\xEF\xBB\xBF");for($i=0;$i<1001;$i++)fwrite($stream,($i?"\r\n":'').json_encode(['date'=>'2026-10-20','query'=>'line'.$i,'url'=>'https://example.org/'.$i,'clicks'=>1,'impressions'=>2,'position'=>3]));fclose($stream);
 $jsonlRun=jsonCliRun($jsonl,'gsc',$dir.'/metadata.json',$f->user);jsonCliCheck($jsonlRun['exit_code']===0,'JSONL CLI alias accepted');$jsonlSummary=json_decode($jsonlRun['stdout'],true,32,JSON_THROW_ON_ERROR);jsonCliCheck($jsonlSummary['rows']===1001&&$jsonlSummary['next_sequence']===3&&$jsonlSummary['metrics']['clicks']===1001&&$jsonlSummary['metrics']['impressions']===2002,'JSONL independent totals/chunk boundaries');jsonCliCheck($jsonlSummary['source_sha256']===hash_file('sha256',$jsonl),'JSONL raw SHA includes BOM/CRLF/no final LF');D::erase($f->db,$f->tenant,$f->user,$f->projects[0],$jsonlSummary['id']);
 $ga=[['date'=>'2026-10-20','url'=>'https://example.org/a','channel'=>'organic','sessions'=>3,'converted_sessions'=>1,'conversions'=>0.125001,'revenue_cents'=>-125],['date'=>'2026-10-20','url'=>'https://example.org/b','channel'=>'email','sessions'=>2,'conversions'=>0.874999,'revenue_cents'=>25]];
 file_put_contents($dir.'/ga.json',json_encode($ga));file_put_contents($dir.'/ga-meta.json',json_encode($metadata+['currency'=>'USD']));$run=jsonCliRun($dir.'/ga.json','ga4',$dir.'/ga-meta.json',$f->other);jsonCliCheck($run['exit_code']===0,'GA4 canonical JSON completed');$gaSummary=json_decode($run['stdout'],true,32,JSON_THROW_ON_ERROR);
 jsonCliCheck($gaSummary['metrics']['sessions']===5&&$gaSummary['metrics']['conversions']===1&&$gaSummary['metrics']['revenue_cents']===-100,'signed money andsix-decimal event totals');jsonCliCheck($gaSummary['metrics']['converted_sessions']===null&&$gaSummary['metrics']['conversion_rate']===null,'unknown converted sessions never inferred');
 $ga[0]['unexpected_dimension']='x';file_put_contents($dir.'/unknown.json',json_encode($ga));$run=jsonCliRun($dir.'/unknown.json','ga4',$dir.'/ga-meta.json',$f->other);jsonCliCheck($run['exit_code']===1&&trim($run['stderr'])==='UNKNOWN_IMPORT_COLUMNS','new transport preserves schema rejection');
 $details['bad_tail']=['datasets_created'=>0,'existing_datasets_unchanged'=>true];
 file_put_contents($out.'/integration.json',json_encode(['status'=>'PASS','assertions'=>$n,'profile'=>$small?'small-regression':'large-source','scope'=>'Actual CLI→stream reader→disposable MySQL;Selected canonical JSON profile,32M PHP limit,hash,retention,ACL,replay,GA4 signed/fractional values andinvalid-tail/unknown-field rejection. Not browser JSON/native envelopes orfull factor analysis.','details'=>$details],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL);
 echo "PASS $n streaming canonical JSON CLI/MySQL assertions\n";
}finally{$f->cleanup();foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);}
