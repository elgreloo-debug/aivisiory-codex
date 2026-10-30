<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Services/JobSupervisor.php';
if($argc<4||$argc>5||!ctype_digit($argv[1])||!ctype_digit($argv[2])||($argc===5&&!ctype_digit($argv[4]))||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$argv[3])){fwrite(STDERR,"Usage: php scripts/supervise_offline_job.php USER PROJECT JOB [DEADLINE_SECONDS]\n");exit(2);}
try{$out=\AIVisiory\Services\JobSupervisor::run(\AIVisiory\Infrastructure\Db::connect(),(int)$argv[1],(int)$argv[2],$argv[3],$argc===5?(int)$argv[4]:60);echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;exit($out['status']==='SUCCEEDED'?0:1);}catch(Throwable $e){fwrite(STDERR,"SUPERVISOR_FAILED\n");exit(1);}
