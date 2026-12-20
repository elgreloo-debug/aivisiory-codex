"""Exercise account closure and a later legal hold across isolated MySQL instances."""
import json
import subprocess
import tempfile
from pathlib import Path
from disposable_pitr import DB, server, check, client, sql, php


def verify(root):
    with server(root/'source', 104) as src:
        sql(src, 'CREATE DATABASE '+DB+' CHARACTER SET utf8mb4')
        php(src, 'scripts/migrate.php', '--apply')
        user, owner, project, tenant, private, own = json.loads(php(src, '-r', r"""
            require 'tests/support/LargeDatasetFixture.php';
            $f=new LargeDatasetFixture();

            require_once 'src/LocalAnalysis/LocalReportStore.php';
            use AIVisiory\LocalAnalysis\LocalReportStore;
            $p=$f->projects[0];
            $url='https://large.example/a';
            $f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
                ->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
            $id=(int)$f->db->lastInsertId();
            $reports=[];
            foreach ([$f->other,$f->user] as $u) {
                $html='<html><body><main>Fixture for independent personal report and recovery checks.</main></body></html>';
                $reports[]=LocalReportStore::save($f->db,$f->tenant,$u,$p,$id,$html,bin2hex(random_bytes(16)))['report_id'];
            }
            echo json_encode([$f->other,$f->user,$p,$f->tenant,...$reports]);
        """))
        sql(src,f"INSERT INTO {DB}.ai_registry_admin_permissions(user_id,is_active,can_propose,can_review) VALUES({user},1,1,1),({owner},1,1,1)")
        base = subprocess.check_output(client(src, 'mysqldump') +
            ['--single-transaction','--hex-blob','--set-gtid-purged=OFF','--databases',DB])
        log, start = sql(src, 'SHOW MASTER STATUS').split()[:2]
        event = int(php(src, '-r', r"""
            require 'src/Db.php';
            require 'src/DataLifecycle/AccountErasure.php';
            use AIVisiory\DataLifecycle\AccountErasure;
            putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
            $db=AIVisiory\Infrastructure\Db::connect();
            $u=(int)$argv[1];
            $pass=bin2hex(random_bytes(24));
            $db->prepare("UPDATE users SET password_hash=? WHERE id=?")
               ->execute([AIVisiory\Auth\Auth::passwordHash($pass),$u]);
            $p=AccountErasure::preview($db,$u);
            $closed=AccountErasure::close($db,$u,$p['confirmation_email'],$pass,$p['sha256'],bin2hex(random_bytes(16)));
            $db->exec("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role)
                VALUES('hold@example.invalid','test','test','operator')");
            $actor=['platform_admin_id'=>(int)$db->lastInsertId(),'platform_role'=>'operator',
                'platform_2fa'=>true,'platform_authenticated_at'=>time()];
            AIVisiory\DataLifecycle\LegalHold::set($db,$actor,'PROJECT',(int)$argv[2],'LEGAL_REQUEST');
            if (!in_array('PRIVATE_PROJECT_REPORTS',$closed['retained_categories'],true))
                throw new RuntimeException('retained reports not disclosed');
            echo $closed['audit_event_id'];
        """,str(user),str(project)))
        last, stop = sql(src,'SHOW MASTER STATUS').split()[:2]
        check(last==log and int(stop)>int(start),'checkpoint not captured')
        sql(src,'FLUSH BINARY LOGS')
        journal=(root/'source'/log).read_bytes()
    with server(root/'replacement',105) as dest:
        subprocess.run(client(dest),input=base,check=True)
        query=f'SELECT COUNT(*) FROM {DB}.project_memberships WHERE user_id={user} AND revoked_at IS NULL'
        check(sql(dest,query)=='2','snapshot lacks pre-closure access')
        rights=f'SELECT CONCAT(is_active,can_propose,can_review) FROM {DB}.ai_registry_admin_permissions WHERE user_id='
        check(sql(dest,rights+str(user))=='111','missing pre-closure registry access')
        archive=root/log
        archive.write_bytes(journal)
        replay=subprocess.check_output(['mysqlbinlog','--no-defaults','--verify-binlog-checksum',
            '--start-position='+start,'--stop-position='+stop,str(archive)])
        subprocess.run(client(dest),input=replay,check=True)
        check(sql(dest,rights+str(user))=='000','restored stale registry access')
        check(sql(dest,rights+str(owner))=='111','owner registry access changed')
        check(sql(dest,query)=='0','restored stale access')
        check(sql(dest,query.replace(f'user_id={user}',f'user_id={owner}'))=='2','owner lost access')
        check(sql(dest,f"""SELECT COUNT(*) FROM {DB}.users WHERE id={user} AND password_hash IS NULL
            AND deleted_at IS NOT NULL AND email LIKE '%@account.invalid'""")=='1','account reactivated')
        check(sql(dest,f"""SELECT COUNT(*) FROM {DB}.data_deletion_events WHERE id={event}
            AND scope='ACCOUNT' AND subject_id={user} AND action='ACCOUNT_CLOSED'""")=='1','missing audit')
        check(sql(dest,f"""SELECT COUNT(*) FROM {DB}.data_legal_holds WHERE subject_id={project}
            AND scope='PROJECT' AND released_at IS NULL""")=='1','missing hold')
        check(json.loads(php(dest,'scripts/retention_review.php'))['active_holds']==1,'review drift')
        check(sql(dest,f"SELECT user_id FROM {DB}.local_page_reports WHERE id={private}")==str(user),
              'missing or reassigned private report')
        php(dest,'-r',r"""
            require 'src/Db.php';
            require_once 'src/LocalAnalysis/LocalReportStore.php';
            use AIVisiory\LocalAnalysis\LocalReportStore;
            $db=AIVisiory\Infrastructure\Db::connect();
            [, $t,$p,$owner,$user,$private,$own]=array_map('intval',$argv);
            if ((int)LocalReportStore::get($db,$t,$owner,$p,$own)['id']!==$own)
                throw new RuntimeException('owner report lost');
            foreach ([$owner=>'LOCAL_REPORT_NOT_FOUND',$user=>'FORBIDDEN'] as $reader=>$expected) {
                try { LocalReportStore::get($db,$t,$reader,$p,$private); }
                catch (RuntimeException $e) { if ($e->getMessage()===$expected) continue; throw $e; }
                throw new RuntimeException('private report exposed after restore');
            }
        """,*map(str,[tenant,project,owner,user,private,own]))
        print('PASS personal report isolation after recovery')
        print('PASS restored closure, two revoked memberships, owner, audit, project hold and review')


if __name__=='__main__':
    with tempfile.TemporaryDirectory(prefix='closure-',dir='/tmp') as tmp:
        verify(Path(tmp))
