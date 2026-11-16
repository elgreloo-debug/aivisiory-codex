<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$path=getenv('AIVISIORY_BROWSER_FIXTURE_PATH')?:'';
if(!preg_match('~^/tmp/aivisiory-browser-upload-[a-z0-9-]+\.json$~D',$path)||is_link($path))exit(2);
$s=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);session_id($s['session']);session_start();stream_set_blocking(STDIN,false);echo "LOCKED\n";flush();
try{$until=hrtime(true)+15000000000;while(hrtime(true)<$until){if(fgets(STDIN)!==false||feof(STDIN))break;usleep(10000);}}finally{session_abort();}
