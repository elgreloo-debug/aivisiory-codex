<?php
declare(strict_types=1);
// Explicit operator-only diagnostic. Customer quote/confirmation/billing must be implemented before exposing dispatch in UI.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/NetworkAnalysis/NetworkReportStore.php';
if(getenv('AIVISIORY_OPERATOR_NETWORK_ANALYSIS')!=='YES'){fwrite(STDERR,"BLOCKED: explicit operator configuration is required; this is not a customer paid operation.\n");exit(2);}
$options=getopt('',['tenant:','user:','project:','url-id:','request-key:','lang:','confirm-network']);
if(!array_key_exists('confirm-network',$options)){fwrite(STDERR,"BLOCKED: --confirm-network is required.\n");exit(2);}
try{
 $ids=[];foreach(['tenant','user','project','url-id'] as $k){$v=filter_var($options[$k]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$v)throw new InvalidArgumentException('INVALID_IDS');$ids[]=$v;}
 $key=$options['request-key']??'';if(!is_string($key))throw new InvalidArgumentException('INVALID_KEY');
 $db=\AIVisiory\Infrastructure\Db::connect();$r=\AIVisiory\NetworkAnalysis\NetworkReportStore::run($db,...[...$ids,$key,$options['lang']??'en']);echo json_encode($r,JSON_THROW_ON_ERROR).PHP_EOL;exit($r['state']==='COMPLETE'?0:2);
}catch(Throwable $e){fwrite(STDERR,"FAILED: network analysis unavailable; check scope, database, configuration and limits.\n");exit(1);}
