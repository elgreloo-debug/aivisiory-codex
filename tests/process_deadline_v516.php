<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/ProcessDeadline.php';
use AIVisiory\Services\ProcessDeadline;
$r=ProcessDeadline::run([PHP_BINARY,'-r','echo "ok";'],2);if(!$r['stop_confirmed']||$r['timed_out']||$r['stdout']!=='ok')throw new RuntimeException('normal child');
$r=ProcessDeadline::run([PHP_BINARY,'-r','while(true)usleep(100000);'],1);if(!$r['stop_confirmed']||!$r['timed_out'])throw new RuntimeException('kill not confirmed');
$r=ProcessDeadline::run([PHP_BINARY,'-r','echo strlen(stream_get_contents(STDIN));'],2,str_repeat('x',200000));if($r['stdout']!=='200000'||$r['timed_out'])throw new RuntimeException('nonblocking input');
echo "PASS normal child, real deadline, confirmed stop, bounded input streaming\n";
