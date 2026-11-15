<?php
declare(strict_types=1);
$n=0;
function bcRun(array $args):array{$spec=[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];$env=getenv();$env['AIVISIORY_BACKUP_KEY']='';$env['AIVISIORY_DSN']='invalid:no-connection';$p=proc_open(array_merge([PHP_BINARY],$args),$spec,$pipes,dirname(__DIR__),$env);if(!is_resource($p))throw new RuntimeException('child failed');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return [proc_close($p),$out,$err];}
foreach(['0','366','2junk','2.5','02',"2\n"] as $bad){[$code,$out,$err]=bcRun(['scripts/stream_backup.php','rotate','/never-create-backup-dir',$bad]);if($code!==1||trim($err)!=='INVALID_BACKUP_ROTATION'||$out!=='')throw new RuntimeException('stream did not reject before key/DB');$n++;[$code,$out,$err]=bcRun(['scripts/backup_schedule.php','rotate','/never-create-backup-dir',$bad]);if($code!==1||trim($err)!=='BACKUP_SCHEDULE_FAILED'||$out!=='')throw new RuntimeException('legacy malformed accepted');$n++;}
[$code,$out,$err]=bcRun(['scripts/stream_backup.php','rotate','/never-create-backup-dir','365']);if($code!==1||trim($err)!=='BACKUP_KEY_REQUIRED')throw new RuntimeException('valid count wrong path');$n++;
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual CLI children,invalid keep rejected before secret/DB;no export/rotate performed']).PHP_EOL;
