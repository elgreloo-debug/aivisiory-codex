<?php
declare(strict_types=1);
// Private offline worksheet only. Never creates a quote or stores provider bodies.
if(PHP_SAPI!=='cli')exit(77);
function positiveUnits(mixed $value):int{
 if(!is_int($value)||$value<0||$value>100000000)throw new DomainException('INVALID_USAGE');
 return $value;
}
function receiptCost(array $rates,string $provider,string $key,array $body,?int &$pico=null):array{
 if($provider==='claude')$provider='anthropic';
 $rate=$rates[$provider][$key]??null;
 if($provider==='paypal'&&$key==='capture'){
  $fee=$body['seller_receivable_breakdown']['paypal_fee']??[];
  if(($body['status']??null)!=='COMPLETED'||($fee['currency_code']??null)!=='USD'||!is_string($fee['value']??null)||
      !preg_match('/^(0|[1-9][0-9]{0,8})\.([0-9]{2})$/D',$fee['value'],$m))throw new DomainException('REVIEW_PAYMENT');
  return ['PAYMENT_FEE',((int)$m[1]*100+(int)$m[2])*10000];
 }
 // The converter posts a separate receipt. Only accept its reported amount, never infer a unit rate.
 if($provider==='dataforseo'&&$key==='appendix/goto_url_converter')$rate=[];
 if(!is_array($rate))throw new DomainException('NO_RATE');
 if($provider==='google')return ['REFERENCE_ONLY',$rate['request_micro_usd']];
 if($provider==='dataforseo'){
  $task=$body['tasks'][0]??[];
  $cost=$task['cost']??null;
  if(isset($body['_fixture'])||($body['status_code']??null)!==20000||($body['tasks_error']??null)!==0||
     count($body['tasks']??[])!==1||($task['status_code']??null)!==20000||($task['path']??[])!==explode('/','v3/'.$key)||
     (!is_float($cost)&&!is_int($cost))||$cost<=0||$cost>100000||round($cost,6)!==(float)$cost||
     $cost!==($body['cost']??null))throw new DomainException('REVIEW_TASK');
  return ['REPORTED_TASK',(int)round($cost*1000000)];
 }
 if($provider==='groq'&&(
    (array_key_exists('service_tier',$body)&&$body['service_tier']!=='on_demand')||
    !empty($body['usage_breakdown'])||!empty($body['executed_tools'])||
    !empty($body['usage']['prompt_tokens_details']['audio_tokens'])||
    !empty($body['usage']['completion_tokens_details']['audio_tokens'])
 ))throw new DomainException('REVIEW_GROQ_USAGE');
 $models=[$key];
 if($provider==='anthropic'&&isset($rate['snapshot']))$models[]=$rate['snapshot'];
 if($provider==='openai'){
  $models[]=$rate['snapshot'];
  if(!in_array($body['service_tier']??'default',['default','standard'],true))throw new DomainException('REVIEW_TIER');
 }
 if(!in_array($body['model']??null,$models,true)||isset($body['error']))throw new DomainException('REVIEW_MODEL');
 $u=$body['usage']??[];
 if($provider==='groq'||$provider==='openai'){
  // Text usage only, excluding tool fees and other modalities.
  if($provider==='openai'&&(($u['prompt_tokens_details']['audio_tokens']??0)!==0||
      ($u['completion_tokens_details']['audio_tokens']??0)!==0||($u['prompt_tokens']??0)>272000))
   throw new DomainException('REVIEW_USAGE');
  $cached=positiveUnits($u['prompt_tokens_details']['cached_tokens']??0);
  $in=positiveUnits($u['prompt_tokens']??null);
  $out=positiveUnits($u['completion_tokens']??null);
  if($cached>$in||($u['total_tokens']??null)!==$in+$out)throw new DomainException('INVALID_USAGE');
  $parts=['input'=>$in-$cached,'cached'=>$cached,'output'=>$out];
 }elseif($provider==='anthropic'){
  $writes=$u['cache_creation']??[];
  $short=positiveUnits($writes['ephemeral_5m_input_tokens']??0);
  $long=positiveUnits($writes['ephemeral_1h_input_tokens']??0);
  if(($u['cache_creation_input_tokens']??0)!==$short+$long)throw new DomainException('UNKNOWN_CACHE_TERM');
  $parts=['input'=>$u['input_tokens']??null,'output'=>$u['output_tokens']??null,'cached'=>$u['cache_read_input_tokens']??0,
    'cache_write_5m'=>$short,'cache_write_1h'=>$long];
 }else throw new DomainException('UNKNOWN_PROVIDER');
 $sum=0;
 foreach($parts as $type=>$tokens)$sum+=positiveUnits($tokens)*positiveUnits($rate[$type.'_per_million_micro_usd']??null);
 if(!$sum)throw new DomainException('EMPTY_USAGE');
 $pico=$sum;
 return ['TOKEN_ESTIMATE',intdiv($sum+999999,1000000)];
}
// Offline comparison of saved on-demand calls with request-level USD statement lines.
// Never infer an invoice from token usage or allocate an account-wide total to one client.
function reconcileGroq(array $rates,array $input):array {
 $calls=$input['calls']??null;$statement=$input['statement']??null;
 if(!is_array($calls)||!array_is_list($calls)||!$calls||count($calls)>1000||
    !is_array($statement)||!array_is_list($statement)||count($statement)>1000)
  throw new DomainException('INVALID_LEDGER');
 $catalog=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,64,JSON_THROW_ON_ERROR);
 $services=array_fill_keys(array_column($catalog,'id'),['calls'=>0,'matched'=>0,'estimated_pico_usd'=>null,'statement_pico_usd'=>null]);
 $links=[];$rows=[];$total=0;$actual=0;
 foreach($calls as $i=>$call){
  $service=$call['service_id']??null;$response=$call['response']??null;
  $model=$response['model']??null;$id=$response['id']??null;$request=$response['x_groq']['id']??null;
  if(!isset($services[$service])||!is_string($model)||!is_string($id)||!is_string($request)||
     !preg_match('/^chatcmpl-[a-zA-Z0-9_-]{1,120}$/D',$id)||!preg_match('/^req_[a-zA-Z0-9_-]{1,120}$/D',$request)||
     isset($links[$id])||isset($links[$request])||($response['service_tier']??null)!=='on_demand')
   throw new DomainException('INVALID_CALL');
  $pico=null;
  receiptCost($rates,'groq',$model,$response,$pico);
  if(!is_int($pico)||$pico<1||$pico>1000000000000000)throw new DomainException('INVALID_COST');
  $links[$id]=$links[$request]=$i;
  $rows[]=['service_id'=>$service,'model'=>$model,'receipt_id'=>hash('sha256',$id),
   'estimated_pico_usd'=>$pico,'statement_pico_usd'=>null,'difference_pico_usd'=>null];
  $services[$service]['calls']++;
  $services[$service]['estimated_pico_usd']=($services[$service]['estimated_pico_usd']??0)+$pico;
  $total+=$pico;
 }
 // Normalized console logs provide evidence of usage, never a per-request invoice.
 $logs=$input['usage_log']??[];
 if(!is_array($logs)||!array_is_list($logs)||count($logs)>1000)throw new DomainException('INVALID_LOG');
 $index=[];$used=[];$matchedLogs=0;
 foreach($logs as $j=>$log){
  $suffix=$log['request_suffix']??null;
  if(!is_string($suffix)||!preg_match('/^[a-zA-Z0-9]{4}$/D',$suffix)||!is_int($log['utc']??null)||
     !is_string($log['model']??null)||!is_int($log['status']??null)||$log['status']<100||$log['status']>599)
   throw new DomainException('INVALID_LOG');
  positiveUnits($log['input']??null);positiveUnits($log['output']??null);
  if($log['status']===200)$index[$suffix][]=$j;
 }
 foreach($calls as $i=>$call){
  $r=$call['response'];$rows[$i]['usage_log_matched']=false;
  $matches=[];
  foreach($index[substr($r['x_groq']['id'],-4)]??[] as $j){
   $log=$logs[$j];
   if(is_int($r['created']??null)&&$r['created']>0&&abs($r['created']-$log['utc'])<=5&&
      $r['model']===$log['model']&&$r['usage']['prompt_tokens']===$log['input']&&
      $r['usage']['completion_tokens']===$log['output'])$matches[]=$j;
  }
  if(!$matches)continue;
  if(count($matches)!==1||isset($used[$matches[0]]))throw new DomainException('AMBIGUOUS_LOG');
  $used[$matches[0]]=true;
  $rows[$i]['usage_log_matched']=true;
  ++$matchedLogs;
 }
 foreach($statement as $line){
  $key=$line['request_id']??null;$usd=$line['amount_usd']??null;
  if(!is_string($key)||!isset($links[$key])||!is_string($usd)||
     !preg_match('/^(0|[1-9][0-9]{0,2})(?:\.([0-9]{1,12}))?$/D',$usd,$m))
   throw new DomainException('UNMATCHED_CHARGE');
  $i=$links[$key];$row=$rows[$i];$service=$row['service_id'];
  if($row['statement_pico_usd']!==null||($line['model']??null)!==$row['model'])
   throw new DomainException('AMBIGUOUS_CHARGE');
  $cost=(int)$m[1]*1000000000000+(int)str_pad($m[2]??'',12,'0');
  $rows[$i]['statement_pico_usd']=$cost;
  $rows[$i]['difference_pico_usd']=$cost-$row['estimated_pico_usd'];
  $actual+=$cost;$services[$service]['matched']++;
  $services[$service]['statement_pico_usd']=($services[$service]['statement_pico_usd']??0)+$cost;
 }
 foreach($services as &$service){
  if($service['matched']!==$service['calls'])$service['statement_pico_usd']=null;
 }
 unset($service);
 return ['usage_log_matched'=>$matchedLogs,'unmatched_log_rows'=>count($logs)-$matchedLogs,
  'scope'=>'USER_SUPPLIED_GROQ_STATEMENT','billable'=>false,'calls'=>count($rows),'matched'=>count($statement),
  'estimated_pico_usd'=>$total,'statement_pico_usd'=>count($rows)===count($statement)?$actual:null,
  'services'=>$services,'rows'=>$rows];
}
try{
 $rates=json_decode(file_get_contents(__DIR__.'/../config/api_rate_reference.json'),true,32,JSON_THROW_ON_ERROR);
 if($argc===2&&$argv[1]==='--reconcile-groq'){
  $raw=stream_get_contents(STDIN,4194305);
  if(strlen($raw)>4194304)throw new DomainException('INPUT_TOO_LARGE');
  echo json_encode(reconcileGroq($rates,json_decode($raw,true,64,JSON_THROW_ON_ERROR)),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
  exit;
 }
 if($argc===2&&$argv[1]==='--scenario'){
  // One page, one query, text only. Budget ten link rows from the same endpoint as the client importer. This is an operator worksheet, not a dispatch plan.
  require_once __DIR__.'/../src/Finance/TargetMarginPolicy.php';
  $catalog=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,64,JSON_THROW_ON_ERROR);
  $keys=array_column($catalog,'id');
  if(count($catalog)!==35||count(array_unique($keys))!==35)throw new DomainException('INVALID_CATALOG');
  $dfs=[
   'keyword_recommendations'=>['dataforseo_labs/google/keyword_ideas/live',10],
   'rank_tracking'=>['serp/google/organic/live/advanced',0],
   'ai_mentions'=>['ai_optimization/llm_mentions/target_metrics/live',1],
   'backlinks'=>['backlinks/backlinks/live',10],
  ];
  $ai=['content','keyword_recommendations','content_gaps','search_intent','ai_page_analysis','geo_readiness','action_plan'];
  $model='openai/gpt-oss-20b';
  [, $text]=receiptCost($rates,'groq',$model,['model'=>$model,'usage'=>['prompt_tokens'=>2000,'completion_tokens'=>500,'total_tokens'=>2500]]);
  $reuse=['competitor_analysis'=>'rank_tracking','growth_opportunities'=>'rank_tracking','fix_verification'=>'history','page_seo'=>'local'];
  $rows=[];$total=0;
  foreach($catalog as $item){
   $id=$item['id'];$cost=0;$items=[];
   if(isset($dfs[$id])){
    [$endpoint,$n]=$dfs[$id];$rate=$rates['dataforseo'][$endpoint];
    $v=positiveUnits($rate['task_micro_usd'])+positiveUnits($rate['row_micro_usd'])*$n;
    $items[]=['operation'=>$endpoint,'tasks'=>1,'rows'=>$n,'micro_usd'=>$v,'source'=>$rate['source']];
    $cost+=$v;
   }
   if(in_array($id,$ai,true)){
    $items[]=['operation'=>'Groq '.$model,'input'=>2000,'output'=>500,'micro_usd'=>$text,'source'=>$rates['groq'][$model]['source']];
    $cost+=$text;
   }
   $inputs=array_values(array_intersect($item['sources'],['gsc','ga4','pagespeed']));
   if(isset($reuse[$id]))$inputs[]=$reuse[$id];
   $rows[$id]=['title'=>$item['title_ru'],'cost_micro_usd'=>$cost,'actual_micro_usd'=>null,
     'minimum_api_only_cents'=>$cost?AIVisiory\Finance\TargetMarginPolicy::demoAtTarget($cost,7000)['minimum_price_cents_for_target']:null,
     'calls'=>$items,'existing_inputs'=>$inputs,'approved'=>false];
   $total+=$cost;
  }
  if(array_diff(array_merge(array_keys($dfs),$ai,array_keys($reuse)),$keys))throw new DomainException('INVALID_SCENARIO');
  echo json_encode(['scope'=>'ONE_PAGE_ESTIMATE_ONLY','rates_as_of'=>$rates['as_of'],'currency'=>'USD','billable'=>false,
   'assumptions'=>'Imported Google data. Reuse one SERP. No retries, optional features, infrastructure, monthly minimums or payment fees.',
   'estimated_micro_usd'=>$total,'actual_micro_usd'=>null,'services'=>$rows],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
  exit;
 }
 if($argc===2&&$argv[1]==='--csv'){
  fputcsv(STDOUT,['Провайдер','Операция или модель','Статья расходов','USD за единицу','Дата тарифа','Источник'],',','"','');
  $labels=['task_micro_usd'=>'Задача','row_micro_usd'=>'Строка результата','additional_ten_micro_usd'=>'Ещё 10 результатов',
    'input_per_million_micro_usd'=>'1 млн входных токенов','output_per_million_micro_usd'=>'1 млн выходных токенов',
    'cached_per_million_micro_usd'=>'1 млн токенов из кеша','cache_write_5m_per_million_micro_usd'=>'1 млн токенов записи на 5 мин',
    'cache_write_1h_per_million_micro_usd'=>'1 млн токенов записи на 1 час','request_micro_usd'=>'Запрос'];
  foreach(['openai','groq','anthropic','dataforseo','google'] as $provider)foreach($rates[$provider] as $key=>$rate){
   foreach($labels as $field=>$label){
    if(!array_key_exists($field,$rate)||($field==='row_micro_usd'&&!$rate[$field]))continue;
    $value=$rate[$field]===null?'':number_format($rate[$field]/1000000,6,'.','');
    fputcsv(STDOUT,[$provider,$key,$label,$value,$rates['as_of'],$rate['source']??''],',','"','');
   }
  }
  fputcsv(STDOUT,['paypal','capture','Комиссия по факту платежа','','',$rates['paypal']['source']],',','"','');
  exit;
 }
 if($argc!==3)throw new InvalidArgumentException('PROVIDER_AND_OPERATION_REQUIRED');
 $raw=stream_get_contents(STDIN,4194305);
 if(strlen($raw)>4194304)throw new DomainException('INPUT_TOO_LARGE');
 [$kind,$cost]=receiptCost($rates,$argv[1],$argv[2],json_decode($raw,true,64,JSON_THROW_ON_ERROR));
 echo json_encode(['kind'=>$kind,'micro_usd'=>$cost,'reference_date'=>$rates['as_of'],'billable'=>false],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,"COST_REVIEW_REQUIRED\n");exit(2);}
