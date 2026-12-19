<?php
declare(strict_types=1);
require_once __DIR__.'/../tests/support/Batch10.php';

// Local draft only. No acceptance records, credentials, customer URLs or raw page content.
function batchRevision():string{
 foreach([['rev-parse','HEAD'],['status','--porcelain','--untracked-files=normal']] as $args){
  $p=proc_open(['git',...$args],[['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
  if(!$p)throw new RuntimeException('Cannot start git');
  $text=trim(stream_get_contents($pipes[1]));
  fclose($pipes[1]);
  if(proc_close($p)!==0)throw new RuntimeException('Cannot read revision');
  if($args[0]==='rev-parse')$sha=$text;
  elseif($text!=='')throw new RuntimeException('Clean checkout required for evidence');
 }
 if(!preg_match('/^[0-9a-f]{40}$/D',$sha))throw new RuntimeException('Invalid SHA');
 return $sha;
}
function batchDraft(string $dir,string $sha):void{
 $unit=file("$dir/tests.log",FILE_IGNORE_NEW_LINES);
 $ui=file("$dir/pair33.log",FILE_IGNORE_NEW_LINES);
 if(!preg_match('/^BROWSER chromium ([0-9.]+)$/D',$ui[0]??'',$browser)
  ||!preg_match('/^PASS ([1-9][0-9]*) PDF pages$/D',$unit[24]??'',$pages)
  ||($unit[25]??'')!=='PASS boundaries'||count($unit)!==26||count($ui)!==25)
  throw new RuntimeException('Missing batch checks');
 $rows=[];
 foreach(['en','ru','ua'] as $lang)foreach(batchCases() as $name=>$fixture){
  $ids=batchIds()[explode('/',$name)[0]];
  $key="$lang $name ".implode(',',$ids);
  if(!in_array("PASS $key",$unit,true)||!in_array("PAIR $key PASS",$ui,true))
   throw new RuntimeException("Incomplete $key");
  $rows[]=['language'=>$lang,'case'=>$name,'ids'=>$ids,'fixture_sha256'=>hash('sha256',json_encode($fixture,JSON_THROW_ON_ERROR)),
   'html_pdf'=>'PASS','chromium_mysql_reopen'=>'PASS'];
 }
 if($sha!==batchRevision()||$sha!==trim(file_get_contents("$dir/revision")))throw new RuntimeException('Revision changed');
 $draft=['sha'=>$sha,'scope'=>'LOCAL_ONLY','cloud_ci'=>'PENDING','accepted'=>false,
  'php'=>PHP_VERSION,'chromium'=>$browser[1],'pdf_pages'=>(int)$pages[1],'boundaries'=>'PASS',
  'tests_sha256'=>hash_file('sha256',"$dir/tests.log"),'browser_sha256'=>hash_file('sha256',"$dir/pair33.log"),'cases'=>$rows];
 $json=json_encode($draft,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
 if(file_put_contents("$dir/draft.tmp",$json)!==strlen($json)||!rename("$dir/draft.tmp","$dir/batch10.json"))
  throw new RuntimeException('Failed to save draft');
 echo "LOCAL evidence $dir/batch10.json\n";
}
