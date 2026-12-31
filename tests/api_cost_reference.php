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
$converter='appendix/goto_url_converter';
$converted=['cost'=>0.001,'tasks'=>[['cost'=>0.001,'path'=>explode('/','v3/'.$converter)]+$task]]+$data;
checkReceipt('dataforseo',$converter,$converted,1000);
checkReceipt('dataforseo',$converter,$data,null,true);
checkReceipt('dataforseo',$converter,['tasks_error'=>1]+$converted,null,true);
$links='backlinks/backlinks/live';
$emptyLinks=['cost'=>0.024,'tasks'=>[['cost'=>0.024,'path'=>explode('/','v3/'.$links),
 'result'=>[['total_count'=>0,'items_count'=>0,'items'=>null]]]+$task]]+$data;
checkReceipt('dataforseo',$links,$emptyLinks,24000);
checkReceipt('dataforseo','backlinks/summary/live',$emptyLinks,null,true);
checkReceipt('dataforseo',$api,['cost'=>0.002]+$data,null,true);
checkReceipt('dataforseo',$api,['tasks'=>[$task,$task]]+$data,null,true);
checkReceipt('dataforseo',$api,['_fixture'=>true]+$data,null,true);
$model='openai/gpt-oss-120b';
$usage=['prompt_tokens'=>1000,'completion_tokens'=>1000,'total_tokens'=>2000,'prompt_tokens_details'=>['cached_tokens'=>500]];
checkReceipt('groq',$model,compact('model','usage'),960);
checkReceipt('groq',$model,['service_tier'=>'on_demand']+compact('model','usage'),960);
foreach([['service_tier'=>'flex'],['service_tier'=>null],['executed_tools'=>[['type'=>'search']]],
 ['usage_breakdown'=>[['model'=>'unknown']]],['usage'=>['completion_tokens_details'=>['audio_tokens'=>10]]+$usage]] as $extra)
 checkReceipt('groq',$model,$extra+compact('model','usage'),null,true);
foreach(['gpt-5.4-nano'=>1360,'gpt-5.4-mini'=>4913,'gpt-5.4'=>16375] as $key=>$estimate){
 checkReceipt('openai',$key,['model'=>$key,'usage'=>$usage],$estimate);
 checkReceipt('openai',$key,['model'=>$key,'usage'=>$usage,'service_tier'=>'priority'],null,true);
}
checkReceipt('openai','gpt-5.4-mini',['model'=>'gpt-5.4-mini-2026-03-17','usage'=>$usage],4913);
checkReceipt('openai','gpt-5.4-mini',compact('model','usage'),null,true);
$usage['total_tokens']=0;
checkReceipt('groq',$model,compact('model','usage'),null,true);
$model='claude-sonnet-4-6';
$usage=['input_tokens'=>1000,'output_tokens'=>1000];
checkReceipt('claude',$model,compact('model','usage'),18000);
$usage['cache_read_input_tokens']=1000;
$usage['cache_creation_input_tokens']=2000;
$usage['cache_creation']=['ephemeral_5m_input_tokens'=>1000,'ephemeral_1h_input_tokens'=>1000];
checkReceipt('anthropic',$model,compact('model','usage'),28050);
$usage['cache_creation_input_tokens']=100;

checkReceipt('anthropic',$model,compact('model','usage'),null,true);
$payment=['status'=>'COMPLETED','seller_receivable_breakdown'=>['paypal_fee'=>['currency_code'=>'USD','value'=>'0.49']]];
checkReceipt('paypal','capture',$payment,490000);
checkReceipt('paypal','capture',['status'=>'PENDING']+$payment,null,true);
checkReceipt('google','gsc',[],0);
checkReceipt('google','merchant',[],null);
$csv=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../scripts/api_cost_reference.php').' --csv');
if(!$csv||substr_count($csv,'anthropic,claude-')!==15||!str_contains($csv,'groq,')||substr_count($csv,'openai,gpt-5.4')!==9)throw new RuntimeException('Invalid provider export');
echo "PASS offline provider cost classification and rejection tests\n";
$plan=json_decode(shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../scripts/api_cost_reference.php').' --scenario'),true,32,JSON_THROW_ON_ERROR);
$rows=$plan['services'];
if(count($rows)!==35||$plan['estimated_micro_usd']!==146200||$plan['billable']!==false||
 $rows['keyword_recommendations']['cost_micro_usd']!==13720||$rows['backlinks']['cost_micro_usd']!==24360||
 $rows['backlinks']['calls'][0]['operation']!==$links||
 $rows['ai_mentions']['minimum_api_only_cents']!==34||$rows['technical_seo']['minimum_api_only_cents']!==null||
 $rows['competitor_analysis']['existing_inputs']!==['rank_tracking'])throw new RuntimeException('Scenario mismatch, review prices');
foreach($rows as $row){
 if($row['actual_micro_usd']!==null||$row['approved']!==false||array_sum(array_column($row['calls'],'micro_usd'))!==$row['cost_micro_usd'])
  throw new RuntimeException('Unverified price or invalid allocation');
}
echo "PASS 35-service estimate, provider allocation, shared inputs and non-billable totals\n";

function compareStatement(array $calls,array $statement,bool $invalid=false,array $usage_log=[]):array{
 $p=proc_open([PHP_BINARY,'scripts/api_cost_reference.php','--reconcile-groq'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__));
 fwrite($pipes[0],json_encode(compact('calls','statement','usage_log'),JSON_THROW_ON_ERROR));fclose($pipes[0]);
 $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
 $error=stream_get_contents($pipes[2]);fclose($pipes[2]);
 if(proc_close($p)!==($invalid?2:0)||($invalid&&$out!=='')||preg_match('/sensitive|chatcmpl-|req_private/',$out.$error))
  throw new RuntimeException('Unsafe Groq reconciliation');
 return $invalid?[]:json_decode($out,true,64,JSON_THROW_ON_ERROR);
}
$model='openai/gpt-oss-20b';
$call=static fn($n)=>['service_id'=>'content','response'=>['model'=>$model,'service_tier'=>'on_demand',
 'id'=>'chatcmpl-'.$n,'x_groq'=>['id'=>'req_private'.$n],'choices'=>[['text'=>'sensitive']],
 'usage'=>['prompt_tokens'=>1,'completion_tokens'=>1,'total_tokens'=>2]]];
$calls=[$call(1),$call(2)];
$one=['request_id'=>'req_private1','model'=>$model,'amount_usd'=>'0.00000053'];
$alias=['request_id'=>'chatcmpl-1']+$one;
$two=['request_id'=>'chatcmpl-2','amount_usd'=>'0']+$one;
$partial=compareStatement($calls,[$one]);
$full=compareStatement($calls,[$two,$alias]);
if($partial['statement_pico_usd']!==null||$partial['services']['content']['statement_pico_usd']!==null||
 $full['statement_pico_usd']!==530000||$full['estimated_pico_usd']!==1060000||$full['billable']||
 $full['rows'][1]['difference_pico_usd']!==-530000||count($full['services'])!==35)
 throw new RuntimeException('Groq precision or matching');
foreach([[$one,$alias],[['amount_usd'=>'-1']+$one],[['request_id'=>'other']+$one],[['model'=>'other']+$one]] as $bad)
 compareStatement($calls,$bad,true);
compareStatement([$call(1),$call(1)],[],true);
echo "PASS Groq exact statement matching, precision, zero charge, duplicates, redaction and incomplete totals\n";
$timed=$call(1);
$timed['response']['created']=1790000000;
$log=['request_suffix'=>'ate1','utc'=>1789999999,'input'=>1,'output'=>1,'model'=>$model,'status'=>200];
$observed=compareStatement([$timed],[],false,[$log]);
if($observed['usage_log_matched']!==1||$observed['matched']!==0||$observed['statement_pico_usd']!==null)
 throw new RuntimeException('Log treated as invoice');
foreach([['input'=>2],['utc'=>1789999990],['model'=>'unrelated'],['status'=>400],['request_suffix'=>'abcd']]as $patch)
 if(compareStatement([$timed],[],false,[$patch+$log])['usage_log_matched']!==0)throw new RuntimeException('Wrong log match');
compareStatement([$timed],[],true,[$log,$log]);
echo "PASS Groq log matching independent from charges, mismatches and collisions\n";
