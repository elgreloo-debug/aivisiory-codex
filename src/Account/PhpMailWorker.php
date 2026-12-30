<?php
declare(strict_types=1);
namespace AIVisiory\Account;
require_once __DIR__.'/MailOutbox.php';

final class PhpMailWorker
{
    private static function address(string $address):bool
    {
        return !preg_match('/[\x00-\x20\x7f,;<>]/',$address) && filter_var($address,FILTER_VALIDATE_EMAIL)!==false;
    }

    public static function check():void
    {
        if(PHP_SAPI!=='cli'||getenv('AIVISIORY_MAIL_TRANSPORT')!=='php'||!function_exists('mail')
            ||PHP_OS_FAMILY==='Windows'||!function_exists('mb_encode_mimeheader'))
            throw new \RuntimeException('PHP_MAIL_DISABLED');
        MailOutbox::assertConfigured();
        if(!self::address((string)getenv('AIVISIORY_MAIL_FROM')))throw new \RuntimeException('MAIL_FROM_REQUIRED');
        $command=trim((string)ini_get('sendmail_path'));
        if(getenv('AIVISIORY_ENV')==='test'){
            $sink=dirname(__DIR__,2).'/tests/fixtures/php_mail_sink.php';
            if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!is_file($sink)
                ||$command!==PHP_BINARY.' '.$sink||!preg_match('~^[a-zA-Z0-9_./+ -]+$~D',$command))
                throw new \RuntimeException('PRIVATE_MAIL_SINK_REQUIRED');
        }elseif(getenv('AIVISIORY_ENV')!=='production'||getenv('AIVISIORY_DISPOSABLE_DB')==='YES'
            ||getenv('AIVISIORY_ALLOW_LOCAL_MAIL')==='YES'
            ||!preg_match('~^(/[A-Za-z0-9_./+-]+)(?:\s|$)~D',$command,$match)||!is_file($match[1])||!is_executable($match[1])){
            throw new \RuntimeException('LOCAL_MAILER_REQUIRED');
        }
    }

    private static function current(\PDO $db,int $user,array $message):bool
    {
        $to=$message['to']??'';
        $subject=$message['subject']??'';
        $text=$message['text']??'';
        if(!is_string($to)||!self::address($to)||!is_string($subject)||$subject===''
            ||preg_match('/[\x00-\x1f\x7f]/',$subject)||!is_string($text)
            ||!preg_match('~\n\n'.preg_quote(MailOutbox::baseUrl(),'~').'/(verify-email|reset-password)\?token=([a-f0-9]{64})&lang=(en|ru|uk)$~D',$text,$matches))
            throw new \RuntimeException('INVALID_MAIL_PAYLOAD');
        $purpose=$matches[1]==='verify-email'?'verify':'reset';
        $q=$db->prepare('SELECT 1 FROM account_tokens t JOIN users u ON u.id=t.user_id
            WHERE t.user_id=? AND u.email=? AND t.purpose=? AND t.token_hash=?
            AND t.consumed_at IS NULL AND t.expires_at>UTC_TIMESTAMP()
            AND EXISTS(SELECT 1 FROM tenant_memberships m WHERE m.user_id=u.id AND m.revoked_at IS NULL)');
        $q->execute([$user,$to,$purpose,hash('sha256',$matches[2],true)]);
        return (bool)$q->fetchColumn();
    }

    private static function send(array $message):bool
    {
        $subject=mb_encode_mimeheader($message['subject'],'UTF-8','B',"\r\n",9);
        $body=chunk_split(base64_encode(str_replace("\n","\r\n",$message['text'])),76,"\r\n");
        return @mail($message['to'],$subject,$body,[
            'From'=>'AIVisiory <'.getenv('AIVISIORY_MAIL_FROM').'>',
            'MIME-Version'=>'1.0',
            'Content-Type'=>'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding'=>'base64',
        ]);
    }

    public static function run(\PDO $db,int $limit=20):array
    {
        self::check();
        if($db->inTransaction())throw new \LogicException('TRANSACTION_ALREADY_OPEN');
        $stats=['accepted'=>0,'obsolete'=>0,'retry'=>0,'failed'=>0];
        for($i=0;$i<min(100,$limit);$i++){
            $db->beginTransaction();
            try{
                $row=$db->query('SELECT id,user_id,payload_ciphertext,mail_attempts FROM account_mail_outbox
                    WHERE mail_state=0 AND local_exported_at IS NULL AND (mail_next_at IS NULL OR mail_next_at<=UTC_TIMESTAMP())
                    ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED')->fetch(\PDO::FETCH_ASSOC);
                if(!$row){$db->commit();break;}
                $id=(int)$row['id'];
                try{
                    $message=MailOutbox::decode($row['payload_ciphertext']);
                    $current=self::current($db,(int)$row['user_id'],$message);
                }catch(\RuntimeException $error){
                    if($error->getMessage()!=='INVALID_MAIL_PAYLOAD')throw $error;
                    // A wrong/rotating key or malformed message must not starve later resets.
                    // Keep ciphertext recoverable. No send was attempted. Report a nonzero worker exit.
                    $db->prepare('UPDATE account_mail_outbox SET mail_next_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE)
                        WHERE id=? AND mail_state=0')->execute([$id]);
                    $db->commit();
                    $stats['retry']++;
                    continue;
                }
                if(!$current){
                    $db->prepare('UPDATE account_mail_outbox SET mail_state=3 WHERE id=?')->execute([$id]);
                    $db->commit();
                    $stats['obsolete']++;
                    continue;
                }
                // Commit the claim before touching the local mailer. No automatic replay after a crash.
                $db->prepare('UPDATE account_mail_outbox SET mail_state=1,mail_claimed_at=UTC_TIMESTAMP(),
                    mail_attempts=mail_attempts+1,mail_next_at=NULL WHERE id=?')->execute([$id]);
                $db->commit();
            }catch(\Throwable $e){
                if($db->inTransaction())$db->rollBack();
                throw $e;
            }
            $ok=self::send($message);
            $retry=!$ok&&(int)$row['mail_attempts']<2;
            $q=$db->prepare('UPDATE account_mail_outbox SET mail_state=?,
                mail_next_at=IF(?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE),NULL),
                mail_accepted_at=IF(?,UTC_TIMESTAMP(),NULL) WHERE id=? AND mail_state=1');
            $q->execute([$ok?2:($retry?0:4),(int)$retry,(int)$ok,$id]);
            if($q->rowCount()!==1)throw new \RuntimeException('MAIL_RESULT_UNKNOWN');
            $stats[$ok?'accepted':($retry?'retry':'failed')]++;
        }
        $stats['uncertain']=(int)$db->query('SELECT COUNT(*) FROM account_mail_outbox WHERE mail_state=1
            AND mail_claimed_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)')->fetchColumn();
        return $stats;
    }
}
