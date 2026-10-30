<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/ServiceWorkbench/BatchImport.php';
try{$limit=$argv[1]??'10';if($argc>2||!preg_match('/^[1-9][0-9]{0,2}$/D',$limit))throw new InvalidArgumentException('INVALID_LIMIT');$result=\AIVisiory\ServiceWorkbench\BatchImport::expire(\AIVisiory\Infrastructure\Db::connect(),(int)$limit);echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;}catch(Throwable $e){fwrite(STDERR,"IMPORT_EXPIRY_FAILED\n");exit(1);}
