<?php
declare(strict_types=1);
namespace AIVisiory\Platform;

/** Reads a fixed allowlist of synthetic fixtures. This class has no HTTP client. */
final class OfflineProviderTransport {
 private const FIXTURES=[
  'groq.chat_completions'=>'groq_chat_completion.json',
  'groq.chat_completions.error'=>'groq_error.json',
  'anthropic.messages'=>'anthropic_message.json',
  'anthropic.messages.error'=>'anthropic_error.json',
  'dataforseo.google_ads_search_volume_live'=>'dataforseo_search_volume.json',
  'dataforseo.keyword_ideas_live'=>'dataforseo_keyword_ideas.json',
  'dataforseo.google_organic_serp_live'=>'dataforseo_serp.json',
  'dataforseo.backlinks_summary_live'=>'dataforseo_backlinks.json',
  'dataforseo.ai_mentions_target_metrics_live'=>'dataforseo_ai_mentions.json',
  'dataforseo.error'=>'dataforseo_error.json',
  'google.token_exchange'=>'google_token_exchange.json',
  'google.token_refresh'=>'google_token_refresh.json',
  'google.userinfo'=>'google_userinfo.json',
  'google.gsc_list_sites'=>'google_gsc_sites.json',
  'google.ga4_account_summaries'=>'google_ga4_account_summaries.json',
  'google.gsc_search_analytics'=>'google_gsc_rows.json',
  'google.gsc_query_analytics'=>'google_gsc_query_rows.json',
  'google.ga4_run_report'=>'google_ga4_rows.json',
  'google.pagespeed_run'=>'pagespeed_success.json',
  'paypal.create_order'=>'paypal_order_mock.json',
  'paypal.oauth_token'=>'paypal_token_mock.json',
  'paypal.capture_order'=>'paypal_capture_mock.json',
  'paypal.refund_capture'=>'paypal_refund_mock.json',
  'paypal.verify_webhook'=>'paypal_webhook_mock.json',
 ];
 private string $fixtureRoot;
 public function __construct(?string $fixtureRoot=null) {
  $root=$fixtureRoot??dirname(__DIR__,2).'/verification/v478/provider_fixtures';
  $resolved=realpath($root);
  if($resolved===false||!is_dir($resolved))throw new \RuntimeException('OFFLINE_FIXTURE_ROOT_MISSING');
  $this->fixtureRoot=$resolved;
 }
 public function request(string $operation):array {
  $file=self::FIXTURES[$operation]??throw new \InvalidArgumentException('OFFLINE_OPERATION_NOT_ALLOWLISTED');
  $path=realpath($this->fixtureRoot.'/'.$file);
  if($path===false||!str_starts_with($path,$this->fixtureRoot.DIRECTORY_SEPARATOR)||!is_file($path))throw new \RuntimeException('OFFLINE_FIXTURE_MISSING');
  $raw=file_get_contents($path);
  if(!is_string($raw)||strlen($raw)>2_097_152)throw new \RuntimeException('OFFLINE_FIXTURE_UNAVAILABLE');
  try{$body=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \RuntimeException('OFFLINE_FIXTURE_INVALID',0,$e);}
  if(!is_array($body)||array_is_list($body)||!is_array($body['_fixture']??null)||($body['_fixture']['status']??null)!=='DEMO'||($body['_fixture']['live']??null)!==false)throw new \RuntimeException('OFFLINE_FIXTURE_NOT_MARKED_DEMO');
  $status=$body['_fixture']['http_status']??200;
  if(!is_int($status)||$status<100||$status>599)throw new \RuntimeException('OFFLINE_FIXTURE_INVALID_HTTP_STATUS');
  return ['operation'=>$operation,'http_status'=>$status,'headers'=>[],'body'=>$body,'fixture'=>true,'network_called'=>false,'billing_eligible'=>false];
 }
 public static function operations():array {return array_keys(self::FIXTURES);}
}
