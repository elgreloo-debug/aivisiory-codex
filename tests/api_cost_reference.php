<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
function checkReceipt(string $name,string $id,array $body,?int $expected,bool $reject=false):void{
 $p=proc_open([PHP_BINARY,'scripts/api_cost_reference.php',$name,$id],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__));
 fwrite($pipes[0],json_encode($body+['private'=>'sensitive-test-token'],JSON_THROW_ON_ERROR));fclose($pipes[0]);
 $out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
 if(proc_close($p)!==($reject?2:0)||str_contains($out.$err,'sensitive-test-token'))throw new RuntimeException('Unsafe result');
 if($reject){if($out!=='')throw new RuntimeException('Rejected output');return;}
 $r=json_decode($out,true,8,JSON_THROW_ON_ERROR);
 if($r['billable']!==false||$r['micro_usd']!==$expected)throw new RuntimeException('Unexpected cost');
}
$api='serp/google/organic/live/advanced';
$task=['cost'=>0.004,'status_code'=>20000,'path'=>explode('/','v3/'.$api)];
$data=['cost'=>0.004,'status_code'=>20000,'tasks_error'=>0,'tasks'=>[$task]];
checkReceipt('dataforseo',$api,$data,4000);
checkReceipt('dataforseo',$api,['cost'=>0.002]+$data,null,true);
checkReceipt('dataforseo',$api,['tasks'=>[$task,$task]]+$data,null,true);
checkReceipt('dataforseo',$api,['_fixture'=>true]+$data,null,true);
$model='openai/gpt-oss-120b';
$usage=['prompt_tokens'=>1000,'completion_tokens'=>1000,'total_tokens'=>2000,'prompt_tokens_details'=>['cached_tokens'=>500]];
checkReceipt('groq',$model,compact('model','usage'),960);
$usage['total_tokens']=0;
checkReceipt('groq',$model,compact('model','usage'),null,true);
$model='claude-sonnet-4-6';
$usage=['input_tokens'=>1000,'output_tokens'=>1000];
checkReceipt('anthropic',$model,compact('model','usage'),18000);
$usage['cache_creation_input_tokens']=100;
checkReceipt('anthropic',$model,compact('model','usage'),null,true);
$payment=['status'=>'COMPLETED','seller_receivable_breakdown'=>['paypal_fee'=>['currency_code'=>'USD','value'=>'0.49']]];
checkReceipt('paypal','capture',$payment,490000);
checkReceipt('paypal','capture',['status'=>'PENDING']+$payment,null,true);
checkReceipt('google','gsc',[],0);
checkReceipt('google','merchant',[],null);
echo "PASS offline provider cost classification and rejection tests\n";
