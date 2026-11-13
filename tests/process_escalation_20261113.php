<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/ProcessDeadline.php';
if(!is_executable('/usr/bin/python3'))exit(77); // Development probe; no product Python dependency.
$started=microtime(true);$r=AIVisiory\Services\ProcessDeadline::run(['/usr/bin/python3','-c','import signal,time;signal.signal(signal.SIGTERM,signal.SIG_IGN);print("READY",flush=True);time.sleep(30)'],1);
if(trim($r['stdout'])!=='READY')throw new RuntimeException('IGNORE_HANDLER_NOT_INSTALLED');
if(!$r['timed_out']||!$r['stop_confirmed'])throw new RuntimeException('ESCALATED_STOP_NOT_CONFIRMED');
$seconds=microtime(true)-$started;if($seconds<1.9||$seconds>6)throw new RuntimeException('ESCALATION_BOUND');
echo json_encode(['status'=>'PASS','checks'=>3,'seconds'=>$seconds,'scope'=>'Actual child ignores SIGTERM; SIGKILL escalation and direct-child exit observed; no process-group guarantee']).PHP_EOL;
