<?php
namespace AIVisiory\Platform {
 function curl_init($url){return (object)['url'=>$url,'options'=>[]];}
 function curl_setopt_array($ch,$options){$ch->options=$options;return true;}
 function curl_getinfo($ch,$opt){return (int)getenv('FIXTURE_HTTP');}
 function curl_errno($ch){return (int)getenv('FIXTURE_ERRNO');}
 function curl_close($ch){}
 function curl_exec($ch){
  if(curl_errno($ch)!==0)return false;
  $o=$ch->options;
  $headers=$o[CURLOPT_HTTPHEADER]??[];
  if(($o[CURLOPT_FOLLOWLOCATION]??true)!==false)throw new \Exception('Redirect');
  switch($ch->url){
   case 'https://api.groq.com/openai/v1/models':
    if(!in_array('Authorization: Bearer gsk_'.str_repeat('z',30),$headers,true)||isset($o[CURLOPT_POSTFIELDS]))throw new \Exception('Bad Groq');
    $body='{"data":[{"id":"fixture"}]}';break;
   case 'https://api.dataforseo.com/v3/appendix/user_data':
    if($o[CURLOPT_USERPWD]!=='fixture@example.org:fixture-private'||isset($o[CURLOPT_POSTFIELDS]))throw new \Exception('Bad DataForSEO');
    $body='{"tasks_error":0,"cost":0,"status_code":20000,"tasks":[{"status_code":20000,"cost":0,"result":[{"login":"fixture@example.org"}]}]}';break;
   case 'https://api-m.sandbox.paypal.com/v1/oauth2/token':
    if($o[CURLOPT_POSTFIELDS]!=='grant_type=client_credentials'||!in_array('Authorization: Basic '.base64_encode('sandbox-id:fixture-private'),$headers,true))throw new \Exception('Bad PayPal');
    $body='{"token_type":"Bearer","access_token":"fixture-private","expires_in":3600}';break;
   default:throw new \Exception('Unexpected URL');
  }
  if(getenv('MALFORMED'))$body='{"data":[]}';
  if(isset($o[CURLOPT_WRITEFUNCTION])){$o[CURLOPT_WRITEFUNCTION]($ch,$body);return true;}
  return $body;
 }
}
namespace AIVisiory\Finance {
 function curl_init($url){return \AIVisiory\Platform\curl_init($url);}
 function curl_exec($ch){return \AIVisiory\Platform\curl_exec($ch);}
 function curl_setopt_array($ch,$opts){return \AIVisiory\Platform\curl_setopt_array($ch,$opts);}
 function curl_getinfo($ch,$opt){return \AIVisiory\Platform\curl_getinfo($ch,$opt);}
}
