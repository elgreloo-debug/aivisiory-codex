<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqJobService.php';
final class GroqJobRuntime {
 public static function service(\PDO $db):GroqJobService {
  $secret=getenv('AIVISIORY_RATE_SECRET');if(!is_string($secret)||strlen($secret)<32)throw new \RuntimeException('GROQ_CONSENT_SECRET_REQUIRED');
  $client=getenv('AIVISIORY_GROQ_CLIENT_PRICES_FILE')?:__DIR__.'/../../.local/groq/client-prices.json';$provider=getenv('AIVISIORY_GROQ_PROVIDER_PRICES_FILE')?:__DIR__.'/../../.local/groq/provider-prices.json';
  return new GroqJobService($db,$client,$provider,hash_hmac('sha256','groq-quote-consent-v1',$secret,true),getenv('AIVISIORY_GROQ_TEST_MODE')==='YES');
 }
 public static function visible():bool{return getenv('AIVISIORY_GROQ_TEST_MODE')==='YES'||getenv('AIVISIORY_GROQ_PRODUCTION_DISPATCH')==='ENABLED'&&getenv('AIVISIORY_GROQ_CUSTOMER_BILLING')==='ENABLED';}
}
