<?php
declare(strict_types=1);
// Deliberately synthetic, local response. Replay with PHP CLI only.
if(PHP_SAPI==='cli-server'){
 if(($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1')exit;
 header('X-Robots-Tag: otherbot: none',false);
 header('X-Robots-Tag: Googlebot: '.($_SERVER['REQUEST_URI']==='/blocked'?'none':'all'),false);
 echo '<html><head><title>Fixture</title><meta name="robots" content="index, follow"></head><body>Fixture</body></html>';
 exit;
}
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../../src/ServiceWorkbench/Executor.php';
$socket=stream_socket_server('tcp://127.0.0.1:0');
$address=stream_socket_get_name($socket,false);
fclose($socket);
$server=proc_open([PHP_BINARY,'-S',$address,__FILE__],[0=>['file','/dev/null','r'],1=>STDERR,2=>STDERR],$pipes);
if(!is_resource($server))throw new RuntimeException('server');
try{
 foreach(['/blocked'=>'ISSUE','/fixed'=>'PASS'] as $route=>$expected){
  for($i=0;$i<40;++$i){
   $html=@file_get_contents('http://'.$address.$route);
   if($html!==false)break;
   usleep(50000);
  }
  $headers=[];
  foreach($http_response_header as $line)if(stripos($line,'X-Robots-Tag:')===0)$headers[]=trim(substr($line,13));
  if(count($headers)!==2||!str_contains($http_response_header[0],' 200 '))throw new RuntimeException('capture');
  $input=['html'=>$html,'http_evidence'=>['status'=>200,'observed_at'=>gmdate('Y-m-d\TH:i:s\Z'),'headers'=>['X-Robots-Tag'=>$headers]]];
  $r=AIVisiory\ServiceWorkbench\Executor::run('page_seo',$input,7,'ru',['url'=>'https://large.example/new']);
  $checks=array_column($r['checks'],'status','code');
  foreach(['HTTP_ROBOTS','HTTP_META_CONFLICT'] as $key)if($checks[$key]!==$expected)throw new RuntimeException($key);
  echo "PASS synthetic loopback response $route, two headers, A04 A35 $expected\n";
 }
}finally{proc_terminate($server);proc_close($server);}
