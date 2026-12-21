"""Ensure synthetic free text stays in its own records during closure and purge."""
import tempfile
from pathlib import Path
import subprocess as sp
from disposable_pitr import DB, server, check, sql, php, environment


def verify(root):
    with server(root/'source', 130) as sock:
        sql(sock, 'CREATE DATABASE '+DB+' CHARACTER SET utf8mb4')
        php(sock, 'scripts/migrate.php', '--apply')
        proc = sp.run(["php", "-d", "display_errors=stderr", "-r", r"""
            putenv("AIVISIORY_RATE_SECRET=".bin2hex(random_bytes(32)));
            require 'tests/support/LargeDatasetFixture.php';
            require_once 'src/DataLifecycle/AccountErasure.php';
            require_once 'src/DataLifecycle/ProjectErasure.php';
            use AIVisiory\DataLifecycle\{AccountErasure,ProjectErasure};
            use AIVisiory\Auth\Auth;
            $f=new LargeDatasetFixture();
            $other=new LargeDatasetFixture();
            $db=$f->db;
            $u=$f->other;
            $t=$f->tenant;
            [$p,$neighbor]=$f->projects;
            $tag='sample-'.bin2hex(random_bytes(8));
            $password=bin2hex(random_bytes(20));
            function writeRow($query,...$args) {
                global $db;
                $db->prepare($query)->execute($args);
                return (int)$db->lastInsertId();
            }
            writeRow('UPDATE users SET password_hash=? WHERE id=?',Auth::passwordHash($password),$u);
            $a=writeRow("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role)
                VALUES('local@example.invalid','test','test','operator')");
            $w=writeRow("INSERT INTO wallet_accounts(user_id,currency) VALUES(?,'USD')",$u);
            $op=writeRow("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,state)
                VALUES(?,'keyword_research',?,'{}',125,'CANCELLED')",$w,$tag);
            $provider=writeRow("INSERT INTO provider_catalog(provider_key,display_name,unit_name)
                VALUES('sample','Demo','units')");
            $markers=[];
            function mark($key) {
                global $markers,$tag;
                return $markers[$key]=$tag.'-'.count($markers).'-текст';
            }
            writeRow("INSERT INTO ai_registry_proposals(author_id,reason,base_sha256,proposed_sha256,proposal_json)
                VALUES(?,?,?,?,'{}')",$u,mark('ai_registry_proposals.reason'),str_repeat('1',64),str_repeat('2',64));
            writeRow("INSERT INTO operator_wallet_actions(admin_id,operation_id,request_key,action,reason,result_json)
                VALUES(?,?,?,'review',?,'{}')",$a,$op,$tag,mark('operator_wallet_actions.reason'));
            writeRow("INSERT INTO platform_admin_audit(admin_id,event) VALUES(?,?)",$a,mark('platform_admin_audit.event'));
            writeRow("INSERT INTO platform_provider_diagnostics(provider,status,error_code,detail,checked_by)
                VALUES('sample','not_tested','TEST',?,?)",mark('platform_provider_diagnostics.detail'),$a);
            writeRow("INSERT INTO provider_usage_daily(provider_id,usage_day,source_label)
                VALUES(?,UTC_DATE(),?)",$provider,mark('provider_usage_daily.source_label'));
            writeRow("INSERT INTO service_price_versions(service_key,estimated_provider_cost,customer_price,source_reference,effective_at)
                VALUES('sample',0,0,?,UTC_TIMESTAMP())",mark('service_price_versions.source_reference'));
            $ticket=writeRow('INSERT INTO support_tickets(tenant_id,user_id,subject) VALUES(?,?,?)',
                $t,$u,mark('support_tickets.subject'));
            writeRow("INSERT INTO support_ticket_messages(ticket_id,tenant_id,customer_user_id,author_type,body)
                VALUES(?,?,?,'customer',?)",$ticket,$t,$u,mark('support_ticket_messages.body'));
            writeRow("INSERT INTO wallet_reconciliation_audit(wallet_id,operation_id,reviewer,evidence,charged_cents)
                VALUES(?,?,'demo',?,0)",$w,$op,mark('wallet_reconciliation_audit.evidence'));
            $text='seo_page_text_snapshots.visible_text';
            foreach ($f->projects as $i=>$project) {
                $url=$i?'https://second.example/':'https://large.example/';
                $id=writeRow('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)',
                    $t,$project,$url,hash('sha256',$url,true));
                writeRow('INSERT INTO seo_page_text_snapshots(tenant_id,project_id,url_id,visible_text) VALUES(?,?,?,?)',
                    $t,$project,$id,$i?$tag.'-neighbor':mark($text));
            }
            $copy='https://large.example/';
            $foreign=$other->projects[0];
            $id=writeRow('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)',
                $other->tenant,$foreign,$copy,hash('sha256',$copy,true));
            writeRow('INSERT INTO seo_page_text_snapshots(tenant_id,project_id,url_id,visible_text) VALUES(?,?,?,?)',
                $other->tenant,$foreign,$id,$tag.'-other-tenant');
            $catalog=json_decode(file_get_contents('config/retention_payload_fields.json'),true,16,JSON_THROW_ON_ERROR);
            $keys=array_keys(array_filter($catalog,fn($spec)=>$spec[1]==='free_text'));
            if (array_diff($keys,array_keys($markers)) || array_diff(array_keys($markers),$keys))
                throw new RuntimeException('Free text coverage changed');
            function snapshot() {
                global $db,$markers;
                $result=[];
                foreach ($markers as $key=>$value) {
                    [$table,$field]=explode('.',$key);
                    $q=$db->prepare("SELECT * FROM $table WHERE $field=?");
                    $q->execute([$value]);
                    $result[$key]=$q->fetchAll(PDO::FETCH_ASSOC);
                }
                return $result;
            }
            function noLeak(...$values) {
                global $tag,$db;
                $values[]=$db->query('SELECT result_json FROM data_deletion_events')->fetchAll(PDO::FETCH_COLUMN);
                if (str_contains(json_encode($values,JSON_THROW_ON_ERROR),$tag))
                    throw new RuntimeException('Text copied to plan or audit');
            }
            $initial=snapshot();
            foreach ($initial as $key=>$rows) if (count($rows)!==1) throw new RuntimeException('Missing '.$key);
            $plan=AccountErasure::preview($db,$u);
            function triggerCheck($table,$event,$preview,$apply) {
                global $db;
                $before=snapshot();
                $db->exec("CREATE TRIGGER sample_trigger AFTER $event ON $table FOR EACH ROW SET @sample=1");
                try {
                    if (!in_array('SCHEMA_NOT_REVIEWED',$preview()['blocked'],true))
                        throw new RuntimeException('Unreviewed trigger accepted on '.$table);
                    try {
                        $apply();
                        throw new RuntimeException('Stale confirmation accepted');
                    } catch (DomainException $e) {
                        if ($e->getMessage()!=='DELETION_PLAN_CHANGED') throw $e;
                    }
                    if (snapshot()!==$before || $db->query('SELECT @sample')->fetchColumn()!==null)
                        throw new RuntimeException('Unexpected writes under trigger');
                } finally {
                    $db->exec('DROP TRIGGER sample_trigger');
                }
            }
            $account=fn()=>AccountErasure::preview($db,$u);
            $close=fn()=>AccountErasure::close($db,$u,$plan['confirmation_email'],$password,$plan['sha256'],bin2hex(random_bytes(16)));
            triggerCheck('users','UPDATE',$account,$close);
            triggerCheck('user_preferences','DELETE',$account,$close);
            triggerCheck('data_deletion_events','INSERT',$account,$close);
            $closed=$close();
            noLeak($plan,$closed);
            if (!$closed['closed'] || $initial!==snapshot()) throw new RuntimeException('Shared or protected record changed');
            writeRow('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?',$p);
            $plan=ProjectErasure::preview($db,$t,$f->user,$p);
            $projectPlan=fn()=>ProjectErasure::preview($db,$t,$f->user,$p);
            $purge=fn()=>ProjectErasure::purge($db,$t,$f->user,$p,'large.example',$plan['sha256'],bin2hex(random_bytes(16)));
            triggerCheck('seo_page_text_snapshots','DELETE',$projectPlan,$purge);
            triggerCheck('data_deletion_events','INSERT',$projectPlan,$purge);
            $purged=$purge();
            noLeak($plan,$purged);
            $initial[$text]=[];
            if ($initial!==snapshot()) throw new RuntimeException('Incorrect free text purge');
            $q=$db->prepare('SELECT visible_text FROM seo_page_text_snapshots WHERE tenant_id=? AND project_id=?');
            $q->execute([$t,$neighbor]);
            if ($q->fetchAll(PDO::FETCH_COLUMN)!==[$tag.'-neighbor']) throw new RuntimeException('Neighbor lost');
            $q->execute([$other->tenant,$foreign]);
            if ($q->fetchAll(PDO::FETCH_COLUMN)!==[$tag.'-other-tenant']) throw new RuntimeException('Same URL lost');
            echo 'PASS '.count($keys).' free text fields, closure, purge, neighbor, same URL across tenants, event isolation, 5 trigger guards';
        """], env=environment(sock), stdout=sp.PIPE, text=True)
        check(proc.returncode == 0, "free text fixture failed")
        result = proc.stdout
        check(result.startswith('PASS '), 'missing closure result')
        print(result)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='free-text-', dir='/tmp') as tmp:
        verify(Path(tmp))
