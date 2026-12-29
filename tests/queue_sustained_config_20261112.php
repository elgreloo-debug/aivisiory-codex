<?php
declare(strict_types=1);
// Preflight failures must occur before database connection or worker creation.
$root=dirname(__DIR__);$n=0;$unused='verification/queue-config-probe-'.bin2hex(random_bytes(6));
$cases=[];
foreach(['','0','59','901','-60','60.5','60seconds',' 60','60 ','1e2','0600'] as $duration)$cases[]=['duration'=>$duration,'out'=>$unused,'error'=>'INVALID_SOAK_DURATION'];
foreach(['/tmp/queue','verification/../queue'] as $out)$cases[]=['duration'=>'60','out'=>$out,'error'=>'INVALID_OUTPUT'];
$cases[]=['duration'=>'60','out'=>'verification/metadata-local-2026-11-12/child','error'=>'REFUSE_SEALED_OR_SYMLINK_OUTPUT'];
foreach($cases as $case){
 $env=['AIVISIORY_ENV'=>'test','PATH'=>(string)getenv('PATH'),'AIVISIORY_DISPOSABLE_DB'=>'YES','AIVISIORY_SOAK_SECONDS'=>$case['duration'],'AIVISIORY_SOAK_OUT'=>$case['out']];
 $script='putenv("AIVISIORY_SOAK_SECONDS=".base64_decode("'.base64_encode($case['duration']).'"));require "tests/queue_sustained_20261109.php";';
 $proc=proc_open([PHP_BINARY,'-r',$script],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,$env);
 if(!is_resource($proc))throw new RuntimeException('PROBE_START_FAILED');fclose($pipes[0]);$output=stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);
 if($exit===0||!str_contains($output,$case['error']))throw new RuntimeException('WRONG_PREFLIGHT_FAILURE:'.$case['error'].' duration='.json_encode($case['duration']).' exit='.$exit.' output='.substr($output,0,600));$n++;
}
if(file_exists($root.'/'.$unused))throw new RuntimeException('INVALID_CONFIG_CREATED_OUTPUT');
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Invalid duration/output/sealed-proof rejected without DB credentials or workers']).PHP_EOL;
