<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
switch($argv[1]??''){
 case 'memory':echo ini_get('memory_limit');break;
 case 'allocate':ini_set('display_errors','stderr');$value=str_repeat('x',300*1024*1024);echo strlen($value);break;
 case 'flood':$chunk=str_repeat('x',131072);while(true){fwrite(STDOUT,$chunk);fwrite(STDERR,$chunk);}break;
 default:exit(2);
}
