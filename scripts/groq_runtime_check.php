<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqRuntimeSecret.php';
if(PHP_SAPI!=='cli')exit(1);
$status=AIVisiory\AI\GroqRuntimeSecret::status();echo json_encode($status,JSON_THROW_ON_ERROR)."\n";
exit($status['status']==='CONFIGURED_FORMAT_VALID'?0:2);
