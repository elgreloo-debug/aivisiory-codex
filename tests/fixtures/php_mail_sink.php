<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$dir=realpath((string)getenv('PHP_MAIL_CAPTURE_DIR'));
if(!$dir||!is_dir($dir)||(fileperms($dir)&0077)||getenv('PHP_MAIL_REJECT')==='YES')exit(75);
$data=stream_get_contents(STDIN,65536);
if(!$data||!preg_match('/^To: [^\r\n]+@example\.invalid\r?$/mi',$data))exit(65);
umask(0077);
if(file_put_contents($dir.'/'.hrtime(true).'.eml',$data)!==strlen($data))exit(75);
