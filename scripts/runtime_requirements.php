<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$runtime=['php8'=>PHP_VERSION_ID>=80100];
foreach(['pdo','pdo_mysql','dom','mbstring','curl','openssl','json','zlib','zip','xmlreader'] as $ext){
 $runtime['extension_'.$ext]=extension_loaded($ext);
}
return $runtime;
