<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Account/MailOutbox.php';
if($argc!==3||$argv[1]!=='--export-local'){fwrite(STDERR,"Usage: php scripts/mail_outbox.php --export-local /absolute/private/directory\nNo SMTP delivery is performed.\n");exit(2);}
try {
 $count=\AIVisiory\Account\MailOutbox::exportLocal(\AIVisiory\Infrastructure\Db::connect(),$argv[2]);
 echo json_encode(['locally_exported'=>$count,'smtp_sent'=>0],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,"Local mail export unavailable (".get_class($e).").\n");exit(1);}
