<?php
declare(strict_types=1);
use AIVisiory\Account\{MailOutbox,AccountText};
if(PHP_SAPI!=='cli'||!isset($f,$db)||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_ENV')!=='test')exit(77);
require_once __DIR__.'/../../src/Account/MailOutbox.php';
require_once __DIR__.'/../backlink_chain.php';
putenv('AIVISIORY_PUBLIC_URL=https://mail.example.invalid/aivisiory');
putenv('AIVISIORY_MAIL_ENCRYPTION_KEY='.bin2hex(random_bytes(32)));
$mail=[];
$db->beginTransaction();
try {
    $q=$db->prepare('SELECT payload_ciphertext FROM account_mail_outbox WHERE id=? AND user_id=?');
    foreach(['ru','en','ua'] as $lang)foreach(['verify'=>'verify-email','reset'=>'reset-password'] as $kind=>$route){
        $token=bin2hex(random_bytes(32));
        MailOutbox::queue($db,$f->user,'qa@example.invalid',$kind,$token,$lang);
        $q->execute([$db->lastInsertId(),$f->user]);
        $message=MailOutbox::decode($q->fetchColumn());
        $labels=AccountText::get($lang);
        $locale=AccountText::locale($lang);
        $url="https://mail.example.invalid/aivisiory/$route?token=$token&lang=$locale";
        if($message['subject']!==$labels["mail_{$kind}_subject"]||$message['text']!==$labels["mail_{$kind}_text"]."\n\n".$url)
            throw new RuntimeException("Invalid $lang $kind message");
        $mail[]=['lang'=>$lang,'kind'=>$kind,'subject'=>$message['subject'],'text'=>str_replace($token,str_repeat('0',64),$message['text'])];
    }
} finally {
    $db->rollBack();
    putenv('AIVISIORY_MAIL_ENCRYPTION_KEY');
    putenv('AIVISIORY_PUBLIC_URL');
}
putenv('MAIL_CASES='.json_encode($mail,JSON_THROW_ON_ERROR));
putenv('LINK_CASE='.json_encode(linkChain(0),JSON_THROW_ON_ERROR));
passthru('node tests/integration/local_journey.cjs',$exit);
if($exit!==0)throw new RuntimeException('Local journey failed');
