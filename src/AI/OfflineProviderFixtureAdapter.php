<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/ProviderResponseNormalizer.php';
require_once dirname(__DIR__).'/Platform/OfflineProviderTransport.php';

/** Connects only allowlisted DEMO response fixtures to the existing AI schema validator. */
final class OfflineProviderFixtureAdapter {
 public static function normalize(array $prepared,string $provider,string $case='success',?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  if(!in_array($provider,['groq','claude','anthropic'],true))throw new \InvalidArgumentException('UNKNOWN_AI_PROVIDER');
  if(!in_array($case,['success','error'],true))throw new \InvalidArgumentException('UNKNOWN_FIXTURE_CASE');
  $canonical=$provider==='groq'?'groq':'anthropic';
  $operation=$canonical==='groq'?($case==='error'?'groq.chat_completions.error':'groq.chat_completions'):($case==='error'?'anthropic.messages.error':'anthropic.messages');
  $transport??=new \AIVisiory\Platform\OfflineProviderTransport();
  $response=$transport->request($operation);
  if($response['http_status']<200||$response['http_status']>=300){
   $error=$response['body']['error']??[];
   return ['status'=>'DEMO_ERROR','provider'=>$provider,'http_status'=>$response['http_status'],'provider_error'=>['type'=>is_string($error['type']??null)?substr($error['type'],0,100):'provider_error','message'=>'Synthetic provider error fixture'],'provider_called'=>false,'network_called'=>false,'billing_eligible'=>false,'source'=>'OFFLINE_FIXTURE'];
  }
  $result=ProviderResponseNormalizer::normalize($prepared,$provider,json_encode($response['body'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
  $result['http_status']=$response['http_status'];
  $result['network_called']=false;
  $result['fixture_only']=true;
  $result['billing_eligible']=false;
  $result['customer_charge_usd']=null;
  return $result;
 }
}
