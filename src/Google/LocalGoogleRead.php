<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Integration\ExternalIntegrationPolicy;
require_once __DIR__.'/../Integration/ExternalIntegrationPolicy.php';

/** Narrow opt-in for an isolated PHP test server. No Google sign-in or ads. */
final class LocalGoogleRead
{
    public static function enabled():bool
    {
        if(PHP_SAPI!=='cli-server'||getenv('AIVISIORY_ENV')!=='test'
            ||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!function_exists('curl_init'))return false;
        $preview=getenv('AIVISIORY_TEST_PREVIEW_HOST');
        if($preview!==false){
            if(getenv('AIVISIORY_PREVIEW_GOOGLE_READ')!=='YES'
                || !preg_match('~^[a-f0-9]{32}--3000--preview\.chatgpt\.site$~D',$preview)
                || ($_SERVER['HTTP_HOST']??'')!==$preview || ($_SERVER['HTTPS']??'')!=='on'
                || (int)($_SERVER['SERVER_PORT']??0)!==3000)return false;
            $key=base64_decode(getenv('AIVISIORY_TOKEN_ENCRYPTION_KEY')?:'',true);
            if(!is_string($key)||strlen($key)!==32)return false;
            try{[,,$uri]=GoogleOAuth::config();}catch(\RuntimeException){return false;}
            return $uri==='https://'.$preview.'/aivisiory/oauth/google/callback';
        }
        if(getenv('AIVISIORY_LOCAL_GOOGLE_READ')!=='YES'
            ||!in_array($_SERVER['REMOTE_ADDR']??null,['127.0.0.1','::1'],true)
            ||!in_array($_SERVER['SERVER_NAME']??null,['localhost','127.0.0.1','::1'],true)
            ||isset($_SERVER['HTTP_X_FORWARDED_FOR'])||isset($_SERVER['HTTP_FORWARDED']))return false;
        $host='localhost:'.($_SERVER['SERVER_PORT']??'');
        if(($_SERVER['HTTP_HOST']??null)!==$host||!function_exists('curl_init'))return false;
        $key=base64_decode(getenv('AIVISIORY_TOKEN_ENCRYPTION_KEY')?:'',true);
        if(!is_string($key)||strlen($key)!==32)return false;
        try{[,,$uri]=GoogleOAuth::config();}catch(\RuntimeException){return false;}
        return $uri==='http://'.$host.'/aivisiory/oauth/google/callback';
    }

    public static function assertEnabled():void
    {
        if(!self::enabled())ExternalIntegrationPolicy::assertApproved('google');
    }

    public static function checkEndpoint(string $url,?array $form,bool $report=false):void
    {
        if(!self::enabled()){
            ExternalIntegrationPolicy::assertApproved('google');
            return;
        }
        if($report){
            if(preg_match('~^https://analyticsdata\.googleapis\.com/v1beta/properties/[1-9][0-9]*:runReport$~D',$url)
                ||preg_match('~^https://searchconsole\.googleapis\.com/webmasters/v3/sites/[a-zA-Z0-9._%\-]+/searchAnalytics/query$~D',$url))return;
        }elseif($form===null){
            if(in_array($url,['https://openidconnect.googleapis.com/v1/userinfo','https://www.googleapis.com/webmasters/v3/sites'],true)
                ||preg_match('~^https://analyticsadmin\.googleapis\.com/v1beta/accountSummaries\?pageSize=200(?:&pageToken=[A-Za-z0-9._%\-]+)?$~D',$url))return;
        }elseif($url==='https://oauth2.googleapis.com/token'){
            if(($form['grant_type']??null)==='refresh_token')return;
            if(($form['grant_type']??null)==='authorization_code'&&($form['redirect_uri']??null)===GoogleOAuth::config()[2])return;
        }
        throw new \RuntimeException('GOOGLE_ENDPOINT_INVALID');
    }
}
