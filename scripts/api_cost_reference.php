<?php
declare(strict_types=1);
// Private offline worksheet only. Never creates a quote or stores provider bodies.
if(PHP_SAPI!=='cli')exit(77);
function positiveUnits(mixed $value):int{
 if(!is_int($value)||$value<0||$value>100000000)throw new DomainException('INVALID_USAGE');
 return $value;
}
function receiptCost(array $rates,string $provider,string $key,array $body):array{
 if($provider==='claude')$provider='anthropic';
 $rate=$rates[$provider][$key]??null;
 if($provider==='paypal'&&$key==='capture'){
  $fee=$body['seller_receivable_breakdown']['paypal_fee']??[];
  if(($body['status']??null)!=='COMPLETED'||($fee['currency_code']??null)!=='USD'||!is_string($fee['value']??null)||
      !preg_match('/^(0|[1-9][0-9]{0,8})\.([0-9]{2})$/D',$fee['value'],$m))throw new DomainException('REVIEW_PAYMENT');
  return ['PAYMENT_FEE',((int)$m[1]*100+(int)$m[2])*10000];
 }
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
 return ['TOKEN_ESTIMATE',intdiv($sum+999999,1000000)];
}
try{
 $rates=json_decode(file_get_contents(__DIR__.'/../config/api_rate_reference.json'),true,32,JSON_THROW_ON_ERROR);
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
