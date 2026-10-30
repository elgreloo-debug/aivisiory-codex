<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/ServiceWorkbench/BatchImport.php';
try{$days=$argv[1]??'30';$limit=$argv[2]??'100';if($argc>3||!preg_match('/^[1-9][0-9]{0,3}$/D',$days)||!preg_match('/^[1-9][0-9]{0,3}$/D',$limit))throw new InvalidArgumentException('INVALID_ARGUMENT');$result=\AIVisiory\ServiceWorkbench\BatchImport::purgeTerminalMetadata(\AIVisiory\Infrastructure\Db::connect(),(int)$days,(int)$limit);echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;}catch(Throwable $e){fwrite(STDERR,"IMPORT_RETENTION_PURGE_FAILED\n");exit(1);}
