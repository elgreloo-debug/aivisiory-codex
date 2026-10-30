<?php
declare(strict_types=1);
$source=file_get_contents(__DIR__.'/../public/page_check_history.php');
if(!is_string($source)||str_contains($source,"'error'=>" . '$e->getMessage()')||str_contains($source,"'HISTORY_UNAVAILABLE':" . '$e->getMessage()'))throw new RuntimeException('Raw error disclosure detected');
foreach (['UNAUTHENTICATED','FORBIDDEN','HISTORY_UNAVAILABLE'] as $code){if(!str_contains($source,"'".$code."'"))throw new RuntimeException('Missing safe response '.$code);}
echo "PASS: history error response disclosure contract\n";
