<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqInvoiceReconciler.php';
if(PHP_SAPI!=='cli')exit(1);
try{
 if($argc!==3)throw new InvalidArgumentException('USAGE_TWO_CANONICAL_JSON_FILES');$documents=[];
 foreach(array_slice($argv,1) as $path){if(!is_file($path)||is_link($path)||filesize($path)>4194304)throw new InvalidArgumentException('UNSAFE_RECONCILIATION_FILE');$raw=file_get_contents($path);$d=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!is_array($d))throw new InvalidArgumentException('INVALID_RECONCILIATION_JSON');$documents[]=$d;}
 $result=AIVisiory\AI\GroqInvoiceReconciler::compare(...$documents);echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";exit($result['status']==='MATCHED_UNVERIFIED_INPUTS'?0:2);
}catch(Throwable $e){fwrite(STDERR,"RECONCILIATION_INPUT_REJECTED\n");exit(1);}
