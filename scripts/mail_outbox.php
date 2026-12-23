<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use AIVisiory\Account\{MailOutbox,PhpMailWorker};
use AIVisiory\Infrastructure\Db;
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Account/PhpMailWorker.php';
try {
    if($argc===3&&$argv[1]==='--export-local'){
        $result=['locally_exported'=>MailOutbox::exportLocal(Db::connect(),$argv[2]),'smtp_sent'=>0];
    }elseif($argc===2&&$argv[1]==='--check'){
        PhpMailWorker::check();
        $result=['php_mail_configured'=>true,'mail_called'=>false];
    }elseif($argc===2&&$argv[1]==='--send'){
        PhpMailWorker::check();
        $result=PhpMailWorker::run(Db::connect());
    }else{
        fwrite(STDERR,"Usage: php scripts/mail_outbox.php --check | --send | --export-local /absolute/private/directory\n");
        exit(2);
    }
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
    if(!empty($result['failed'])||!empty($result['retry'])||!empty($result['uncertain']))exit(1);
}catch(Throwable $e){
    $reason=in_array($e->getMessage(),['PHP_MAIL_DISABLED','MAIL_FROM_REQUIRED','LOCAL_MAILER_REQUIRED',
        'PRIVATE_MAIL_SINK_REQUIRED','MAIL_KEY_REQUIRED','MAIL_HTTPS_REQUIRED','INVALID_MAIL_PAYLOAD','MAIL_RESULT_UNKNOWN'],true)
        ?$e->getMessage():'MAIL_QUEUE_UNAVAILABLE';
    fwrite(STDERR,$reason."\n");exit(1);
}
