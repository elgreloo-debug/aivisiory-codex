<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
/** Static offline protocol constraints. No credential access or network calls. */
final class ProviderProtocolContracts {
 /** Offline API operation registry. It describes contracts; it never sends requests. */
 public const OPERATIONS = [
  'groq.chat_completions'=>['provider'=>'groq','method'=>'POST','host'=>'api.groq.com','path'=>'/openai/v1/chat/completions','auth'=>'Bearer API key','request_required'=>['model','messages'],'response_required'=>['id','choices','usage'],'usage'=>['prompt_tokens','completion_tokens','total_tokens'],'retry'=>'No automatic retry for metered generation; honor 429 only after explicit cost policy','docs'=>'https://console.groq.com/docs/api-reference'],
  'anthropic.messages'=>['provider'=>'anthropic','method'=>'POST','host'=>'api.anthropic.com','path'=>'/v1/messages','auth'=>'x-api-key + anthropic-version','request_required'=>['model','max_tokens','messages'],'response_required'=>['id','type','role','content','usage'],'usage'=>['input_tokens','output_tokens'],'retry'=>'No automatic retry for metered generation; honor retry-after only after explicit cost policy','docs'=>'https://docs.anthropic.com/en/api/messages'],
  'dataforseo.google_ads_search_volume_live'=>['provider'=>'dataforseo','method'=>'POST','host'=>'api.dataforseo.com','path'=>'/v3/keywords_data/google_ads/search_volume/live','auth'=>'HTTP Basic','request_required'=>['keywords'],'response_required'=>['status_code','tasks'],'billing'=>'Paid per request; pricing varies by account; up to 1000 keywords/request','retry'=>'Never blindly retry a paid request; reconcile unknown outcomes','docs'=>'https://docs.dataforseo.com/v3/keywords_data-google_ads-search_volume-live/'],
  'dataforseo.keyword_ideas_live'=>['provider'=>'dataforseo','method'=>'POST','host'=>'api.dataforseo.com','path'=>'/v3/dataforseo_labs/google/keyword_ideas/live','auth'=>'HTTP Basic','request_required'=>['keywords'],'response_required'=>['status_code','tasks'],'billing'=>'Paid per request; up to 200 seed keywords; actual account price must be quoted','retry'=>'Never blindly retry a paid request; reconcile unknown outcomes','docs'=>'https://docs.dataforseo.com/v3/dataforseo_labs/google/keyword_ideas/live/'],
  'dataforseo.google_organic_serp_live'=>['provider'=>'dataforseo','method'=>'POST','host'=>'api.dataforseo.com','path'=>'/v3/serp/google/organic/live/advanced','auth'=>'HTTP Basic','request_required'=>['keyword','location_name or location_code'],'response_required'=>['status_code','tasks'],'billing'=>'Paid live task; quote depth/location before reservation','retry'=>'Never blindly retry a paid request; reconcile unknown outcomes','docs'=>'https://docs.dataforseo.com/v3/serp/google/organic/live/advanced/'],
  'dataforseo.backlinks_summary_live'=>['provider'=>'dataforseo','method'=>'POST','host'=>'api.dataforseo.com','path'=>'/v3/backlinks/summary/live','auth'=>'HTTP Basic','request_required'=>['target'],'response_required'=>['status_code','tasks'],'billing'=>'Paid live request; quote current account price before reservation','retry'=>'Never blindly retry a paid request; reconcile unknown outcomes','docs'=>'https://docs.dataforseo.com/v3/backlinks-summary-live/'],
  'dataforseo.ai_mentions_target_metrics_live'=>['provider'=>'dataforseo','method'=>'POST','host'=>'api.dataforseo.com','path'=>'/v3/ai_optimization/llm_mentions/target_metrics/live','auth'=>'HTTP Basic','request_required'=>['target'],'response_required'=>['status_code','tasks'],'billing'=>'Paid live request; can run up to 120 seconds; quote and reserve before execution','retry'=>'Never blindly retry a paid request; reconcile unknown outcomes','notes'=>'Aggregated vendor dataset by platform/location/language; does not answer arbitrary prompts','docs'=>'https://docs.dataforseo.com/v3/ai_optimization/llm_mentions/target_metrics/live/'],
  'google.pagespeed_run'=>['provider'=>'pagespeed','method'=>'GET','host'=>'www.googleapis.com','path'=>'/pagespeedonline/v5/runPagespeed','auth'=>'Google API key optional by API; managed service should use configured project quota','request_required'=>['url'],'response_required'=>['lighthouseResult'],'notes'=>'Strategy/category are query parameters; never synthesize metrics on quota or provider failure','docs'=>'https://developers.google.com/speed/docs/insights/v5/reference/pagespeedapi/runpagespeed'],
  'paypal.oauth_token'=>['provider'=>'paypal','method'=>'POST','host'=>'api-m.sandbox.paypal.com','path'=>'/v1/oauth2/token','auth'=>'HTTP Basic client credentials','request_required'=>['grant_type'],'response_required'=>['access_token','token_type','expires_in'],'status'=>'contract_only_disabled','docs'=>'https://developer.paypal.com/api/rest/authentication/'],
  'paypal.create_order'=>['provider'=>'paypal','method'=>'POST','host'=>'api-m.sandbox.paypal.com','path'=>'/v2/checkout/orders','auth'=>'OAuth Bearer','request_required'=>['intent','purchase_units'],'idempotency_header'=>'PayPal-Request-Id','status'=>'contract_only_disabled','docs'=>'https://developer.paypal.com/docs/api/orders/v2/'],
  'paypal.capture_order'=>['provider'=>'paypal','method'=>'POST','host'=>'api-m.sandbox.paypal.com','path'=>'/v2/checkout/orders/{id}/capture','auth'=>'OAuth Bearer','request_required'=>[],'idempotency_header'=>'PayPal-Request-Id','status'=>'contract_only_disabled','docs'=>'https://developer.paypal.com/docs/api/orders/v2/'],
  'paypal.refund_capture'=>['provider'=>'paypal','method'=>'POST','host'=>'api-m.sandbox.paypal.com','path'=>'/v2/payments/captures/{capture_id}/refund','auth'=>'OAuth Bearer','request_required'=>[],'idempotency_header'=>'PayPal-Request-Id','status'=>'contract_only_disabled','docs'=>'https://developer.paypal.com/docs/api/payments/v2/'],
  'paypal.verify_webhook'=>['provider'=>'paypal','method'=>'POST','host'=>'api-m.sandbox.paypal.com','path'=>'/v1/notifications/verify-webhook-signature','auth'=>'OAuth Bearer','request_required'=>['auth_algo','cert_url','transmission_id','transmission_sig','transmission_time','webhook_id','webhook_event'],'status'=>'contract_only_disabled','docs'=>'https://developer.paypal.com/api/rest/webhooks/'],
 ];
 public const CONTRACTS = [
  'groq'=>['auth'=>'bearer','method'=>'POST','host'=>'api.groq.com','path'=>'/openai/v1/chat/completions','request'=>['model','messages'],'response'=>['choices','usage'],'retryable'=>[429,500,502,503,504],'credential'=>'api_key'],
  'anthropic'=>['auth'=>'x-api-key + anthropic-version','method'=>'POST','host'=>'api.anthropic.com','path'=>'/v1/messages','request'=>['model','messages','max_tokens'],'response'=>['content','usage'],'retryable'=>[429,500,502,503,504,529],'credential'=>'api_key'],
  'dataforseo'=>['auth'=>'basic','method'=>'POST','host'=>'api.dataforseo.com','path'=>'/v3/{endpoint}','request'=>['task_array'],'response'=>['status_code','tasks'],'retryable'=>[429,500,502,503,504],'credential'=>'login+password'],
  'pagespeed'=>['auth'=>'api_key_optional','method'=>'GET','host'=>'www.googleapis.com','path'=>'/pagespeedonline/v5/runPagespeed','request'=>['url'],'response'=>['lighthouseResult'],'retryable'=>[429,500,502,503,504],'credential'=>'optional_api_key'],
  'paypal'=>['auth'=>'oauth2 client_credentials','method'=>'POST','host'=>'api-m.sandbox.paypal.com','path'=>'/v1/oauth2/token','request'=>['grant_type'],'response'=>['access_token'],'retryable'=>[429,500,502,503,504],'credential'=>'client_id+client_secret'],
 ];
 public static function get(string $id):array {return self::CONTRACTS[$id]??throw new \InvalidArgumentException('UNKNOWN_PROTOCOL');}
 public static function operation(string $id):array {return self::OPERATIONS[$id]??throw new \InvalidArgumentException('UNKNOWN_OPERATION');}
 public static function validateRequest(string $id,array $body):void {
  $c=self::get($id);
  foreach($c['request'] as $field)if(!array_key_exists($field,$body))throw new \InvalidArgumentException('MISSING_REQUEST_FIELD:'.$field);
 }
 // Offline imports accept Google report envelopes, including empty datasets.
 // These formats do not enable a server-side operation or credential lookup.
 public static function responseContract(string $id):array {
  if(in_array($id,['google_gsc','google_ga4'],true))
   return ['response'=>[],'retryable'=>[429,500,502,503,504]];
  return self::get($id);
 }
 public static function validateResponse(string $id,array $body):void {
  $c=self::responseContract($id);
  foreach($c['response'] as $field)if(!array_key_exists($field,$body))throw new \InvalidArgumentException('MISSING_RESPONSE_FIELD:'.$field);
 }
 public static function retryDecision(string $id,int $status,bool $isReadOnly,bool $hasIdempotencyKey):bool {
  $c=self::responseContract($id);
  // Paid LLM generations and DataForSEO requests may charge even when the caller
  // sees a timeout/5xx. Do not repeat them blindly; reconcile first. An
  // idempotency key is not proof that a provider honors it for this operation.
  $safeReadOnlyProviders=['google_gsc','google_ga4','pagespeed'];
  return $isReadOnly && in_array($id,$safeReadOnlyProviders,true) && in_array($status,$c['retryable'],true);
 }
}
