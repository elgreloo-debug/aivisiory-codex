<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Operations/WebTemporaryStorageHealth.php';
$sample=AIVisiory\Operations\WebTemporaryStorageHealth::inspect();
echo json_encode($sample,JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($sample['requires_attention']?1:0);
