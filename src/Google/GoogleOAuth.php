<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__.'/../Integration/ExternalIntegrationPolicy.php';
require_once __DIR__.'/../Http/BoundedResponse.php';

/** Transport for Google account sign-in only. */
final class GoogleOAuth {
 public const USERINFO='https://openidconnect.googleapis.com/v1/userinfo';
 public static function bearer(array $response):string {
  $token=$response['access_token']??null;
  if(!is_string($token)||strlen($token)>8192||!preg_match('~^[A-Za-z0-9._+/\x7E-]+=*$~D',$token)
   ||!is_string($response['token_type']??null)||strcasecmp($response['token_type'],'Bearer')!==0
   ||array_key_exists('error',$response)||!is_int($response['expires_in']??null)||$response['expires_in']<1)
   throw new \RuntimeException('GOOGLE_LOGIN_TOKEN_INVALID');
  return $token;
 }
 public static function base64url(string $bytes):string{return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');}
 public static function request(string $url,?array $form=null,?string $token=null):array {
  \AIVisiory\Integration\ExternalIntegrationPolicy::assertApproved('google_signin');
  if(!($url==='https://oauth2.googleapis.com/token' && ($form['grant_type']??null)==='authorization_code' && $token===null)
     && !($url===self::USERINFO && $form===null && $token!==null))
      throw new \RuntimeException('GOOGLE_ENDPOINT_INVALID');
  $headers=['Accept: application/json'];if($token!==null)$headers[]='Authorization: Bearer '.$token;
  if($form!==null)$headers[]='Content-Type: application/x-www-form-urlencoded';
  if(!function_exists('curl_init'))throw new \RuntimeException('PHP_CURL_REQUIRED');
  $c=curl_init($url);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
  if($form!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($form,'','&',PHP_QUERY_RFC3986));}
  $response=\AIVisiory\Http\BoundedResponse::execute($c);$raw=$response['ok']?$response['body']:false;$status=$response['http_status'];curl_close($c);
  if(!is_string($raw)||strlen($raw)>2097152||$status<200||$status>=300)throw new \RuntimeException('GOOGLE_API_UNAVAILABLE');
  $data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);if(!is_array($data))throw new \RuntimeException('GOOGLE_RESPONSE_INVALID');return $data;
 }
}
