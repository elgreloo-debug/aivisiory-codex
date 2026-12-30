<?php
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||!preg_match('/^[a-f0-9]{18}@example[.]invalid$/D',$argv[1]??''))exit(77);
require 'scripts/assert_disposable_mysql_v228.php';
require 'src/Account/MailOutbox.php';
$q=$db->prepare("SELECT o.payload_ciphertext FROM account_mail_outbox o JOIN users u ON u.id=o.user_id WHERE u.email=?");
$q->execute([$argv[1]]);
$m=AIVisiory\Account\MailOutbox::decode($q->fetchColumn());
echo trim(substr($m['text'],strrpos($m['text'],"\n")+1));
