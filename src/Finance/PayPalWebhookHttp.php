<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
use AIVisiory\Infrastructure\Db;
require_once __DIR__.'/../Db.php';

final class PayPalWebhookHttp
{
    public static function serve(string $flag,\Closure $handle):void
    {
        ini_set('display_errors','0');
        ini_set('zend.exception_ignore_args','1');
        header('Cache-Control: no-store');
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);exit;}
        if(getenv($flag)!=='YES'){http_response_code(404);exit;}
        if(!preg_match('~^application/json(?:\s*;|$)~i',$_SERVER['CONTENT_TYPE']??'')){http_response_code(415);exit;}
        $headers=[];
        foreach(['AUTH_ALGO','CERT_URL','TRANSMISSION_ID','TRANSMISSION_SIG','TRANSMISSION_TIME'] as $key){
            $value=$_SERVER['HTTP_PAYPAL_'.$key]??'';
            if(trim($value)===''||strlen($value)>4096){http_response_code(400);exit;}
            $headers['paypal-'.strtolower(str_replace('_','-',$key))]=$value;
        }
        $body=file_get_contents('php://input',false,null,0,262145);
        if($body===false||strlen($body)>262144){http_response_code(413);exit;}
        try{
            $state=$handle(Db::connect(),$headers,$body);
            http_response_code($state==='REVIEW'?503:204);
        }catch(\JsonException|\InvalidArgumentException $error){
            http_response_code(400);
        }catch(\Throwable $error){
            http_response_code($error->getMessage()==='PAYPAL_EVENT_REJECTED'?403:503);
        }
    }
}
