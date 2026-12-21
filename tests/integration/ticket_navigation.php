<?php
declare(strict_types=1);
use AIVisiory\Infrastructure\Db;
use AIVisiory\Platform\{ArchivePage,OperationsReadModel};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!str_contains((string)getenv('AIVISIORY_DSN'),';dbname=aivisiory_integration_test;'))exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Platform/OperationsReadModel.php';

function checkCursor(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
}
function followCursor(ArchivePage $from,string $rel,bool $ticket):ArchivePage {
    $html=$from->controls('ru');
    checkCursor((bool)preg_match('~rel="'.$rel.'" href="([^"]+)"~',$html,$match),'missing '.$rel);
    parse_str(substr(html_entity_decode($match[1]),1),$values);
    return new ArchivePage($values,$ticket);
}
$f=new LargeDatasetFixture();
$db=$f->db;
$writer=Db::connect();
$tag='nav'.bin2hex(random_bytes(8));
$admin=0;
try{
    $db->beginTransaction();
    $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused','auditor')")->execute([$tag.'@example.invalid']);
    $admin=(int)$db->lastInsertId();
    $event=$db->prepare("INSERT INTO platform_admin_audit(admin_id,event,occurred_at) VALUES(?,?,'2026-01-01')");
    $ticket=$db->prepare("INSERT INTO support_tickets(tenant_id,user_id,subject,status,updated_at) VALUES(?,?,?,'open','2026-01-01')");
    $ids=[];
    for($i=1;$i<=209;$i++){
        $event->execute([$admin,$tag.'-'.$i]);
        $ticket->execute([$f->tenant,$f->user,$tag.'-'.$i]);
        $ids[$i]=(int)$db->lastInsertId();
    }
    $db->commit();
    foreach([false,true] as $isTicket){
        $read=static function(ArchivePage $filter)use($db,$isTicket){
            $rows=$isTicket?ArchivePage::tickets($db,$filter):OperationsReadModel::load($db,'audit',$filter)[0]['rows'];
            return array_column($rows,$isTicket?'subject':'event');
        };
        $first=new ArchivePage(['q'=>$tag,'order'=>$isTicket?'stable':'desc'],$isTicket);
        $expected=array_map(static fn($i)=>$tag.'-'.$i,range(209,1));
        checkCursor($read($first)===array_slice($expected,0,100),'first');
        $next=followCursor($first,'next',$isTicket);
        $writer->beginTransaction();
        if($isTicket){
            // Seen item moves behind the boundary, unseen item moves in front of it.
            $writer->prepare("UPDATE support_tickets SET status='resolved',updated_at='2025-01-01' WHERE id=?")->execute([$ids[209]]);
            $writer->prepare("UPDATE support_tickets SET updated_at='2027-01-01' WHERE id=?")->execute([$ids[109]]);
            $writer->prepare('DELETE FROM support_tickets WHERE id=?')->execute([$ids[110]]);
        }else{
            $writer->prepare('DELETE FROM platform_admin_audit WHERE admin_id=? AND event=?')->execute([$admin,$tag.'-110']);
        }
        checkCursor($read($next)===array_slice($expected,100,100),'uncommitted');
        $writer->commit();
        $middle=$read($next);
        checkCursor($middle===array_slice($expected,100,100),'second page changed');
        checkCursor($read(followCursor($next,'prev',$isTicket))===array_slice($expected,0,99),'reverse includes missing boundary');
        $last=followCursor($next,'next',$isTicket);
        checkCursor($read($last)===array_slice($expected,200),'last page changed');
        checkCursor(!str_contains($last->controls('en'),'rel="next"'),'false continuation');
    }
    foreach(['en','uk','ru'] as $lang){
        checkCursor(str_contains($first->controls($lang),'value="stable" selected'),'missing stable order');
        checkCursor(!str_contains((new ArchivePage([]))->controls($lang),'value="stable"'),'unrelated section');
    }
    try{new ArchivePage(['order'=>'stable']);throw new LogicException('stable mode accepted outside support');}
    catch(InvalidArgumentException){}
    foreach(['["0"]','["bad"]','["9223372036854775808"]','["1","2"]'] as $bad){
        try{
            ArchivePage::tickets($db,new ArchivePage(['order'=>'stable','next'=>$bad],true));
            throw new LogicException('invalid boundary accepted');
        }catch(InvalidArgumentException){}
    }
    echo "PASS 209 tickets and 209 audit rows, two sessions, status, time, deletion, forward and reverse links\n";
}finally{
    foreach([$writer,$db] as $conn)if($conn->inTransaction())$conn->rollBack();
    if($admin){
        $db->prepare('DELETE FROM platform_admin_audit WHERE admin_id=?')->execute([$admin]);
        $db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$admin]);
    }
    $db->prepare('DELETE FROM support_tickets WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
