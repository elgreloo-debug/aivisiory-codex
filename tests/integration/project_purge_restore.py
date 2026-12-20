"""Rehearse explicit project erasure with a hold, a daily review and offline MySQL replay."""
import json
import subprocess
import tempfile
from pathlib import Path
from disposable_pitr import DB, server, check, client, sql, php, environment


def review(sock, directory, expected, holds):
    data=json.loads(php(sock,'scripts/retention_review.php'))
    reports=data['categories']['reports']
    check(not data['deletion_authorized'] and reports['days']==180,'review must not authorize deletion')
    check(reports['at_or_over_threshold']['service_runs']==expected,'unexpected old reports')
    check(data['active_holds']==holds,'unexpected active holds')
    directory.mkdir(mode=0o700)
    env=environment(sock)
    env['AIVISIORY_REVIEW_DIR']=str(directory)
    def record():
        return json.loads(subprocess.check_output(['php','scripts/retention_review.php','--record'],env=env))
    first,second=record(),record()
    if first['as_of_utc'][:10]!=second['as_of_utc'][:10]:
        first,second=second,record()
    check(first['created'] and not second['created'] and first['sha256']==second['sha256'],'review replay')
    check(not first['deletion_authorized'] and not second['deletion_authorized'],'automatic deletion')


def verify(root):
    with server(root/'source',128) as src:
        sql(src,'CREATE DATABASE '+DB+' CHARACTER SET utf8mb4')
        php(src,'scripts/migrate.php','--apply')
        tenant,user,project,keep,admin,hold=json.loads(php(src,'-r',r"""
            require 'tests/support/LargeDatasetFixture.php';
            require_once 'src/ServiceWorkbench/Store.php';
            require_once 'src/DataLifecycle/ProjectErasure.php';
            use AIVisiory\DataLifecycle\{LegalHold,ProjectErasure};
            $f=new LargeDatasetFixture();
            $db=$f->db;
            [$p,$other]=$f->projects;
            $d=json_decode(file_get_contents('tests/fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR);
            foreach ($f->projects as $project) foreach (['gsc','ga4'] as $service) {
                AIVisiory\ServiceWorkbench\Store::save($db,$f->tenant,$f->user,$project,$service,
                    $d[$service]['baseline'],bin2hex(random_bytes(16)));
            }
            $db->prepare('UPDATE service_runs SET created_at=UTC_TIMESTAMP()-INTERVAL 181 DAY WHERE tenant_id=?')
               ->execute([$f->tenant]);
            $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$p]);
            $db->exec("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role)
                VALUES('review@example.invalid','unused','unused','operator')");
            $admin=(int)$db->lastInsertId();
            $actor=['platform_admin_id'=>$admin,'platform_role'=>'operator','platform_2fa'=>true,'platform_authenticated_at'=>time()];
            $hold=LegalHold::set($db,$actor,'PROJECT',$p,'LEGAL_REQUEST');
            $plan=ProjectErasure::preview($db,$f->tenant,$f->user,$p);
            if ($plan['blocked']!==['LEGAL_HOLD']) throw new RuntimeException('Missing hold');
            try {
                ProjectErasure::purge($db,$f->tenant,$f->user,$p,'large.example',$plan['sha256'],bin2hex(random_bytes(16)));
                throw new RuntimeException('Held project purged');
            } catch (DomainException $e) { if ($e->getMessage()!=='DELETION_BLOCKED') throw $e; }
            echo json_encode([$f->tenant,$f->user,$p,$other,$admin,$hold]);
        """))
        review(src,root/'before',4,1)
        snapshot=f'SELECT id,user_id,SHA2(CAST(report_json AS CHAR),256) FROM {DB}.service_runs WHERE project_id={keep} ORDER BY id'
        neighbor=sql(src,snapshot)
        check(len(neighbor.splitlines())==2,'missing comparison source')
        base=subprocess.check_output(client(src,'mysqldump')+
            ['--single-transaction','--hex-blob','--set-gtid-purged=OFF','--databases',DB])
        log,start=sql(src,'SHOW MASTER STATUS').split()[:2]
        key,digest,event=json.loads(php(src,'-r',r"""
            require 'src/Db.php';
            require 'src/DataLifecycle/ProjectErasure.php';
            use AIVisiory\DataLifecycle\{ProjectErasure,LegalHold};
            [, $t,$u,$p,$admin,$hold]=array_map('intval',$argv);
            $db=AIVisiory\Infrastructure\Db::connect();
            $actor=['platform_admin_id'=>$admin,'platform_role'=>'operator','platform_2fa'=>true,'platform_authenticated_at'=>time()];
            $old=ProjectErasure::preview($db,$t,$u,$p);
            LegalHold::release($db,$actor,$hold);
            $key=bin2hex(random_bytes(16));
            try {
                ProjectErasure::purge($db,$t,$u,$p,'large.example',$old['sha256'],$key);
                throw new RuntimeException('Old approval accepted');
            } catch (DomainException $e) { if ($e->getMessage()!=='DELETION_PLAN_CHANGED') throw $e; }
            $plan=ProjectErasure::preview($db,$t,$u,$p);
            if ($plan['blocked'] || $plan['delete_counts']['service_runs']!==2) throw new RuntimeException('Invalid plan');
            $r=ProjectErasure::purge($db,$t,$u,$p,'large.example',$plan['sha256'],$key);
            echo json_encode([$key,$plan['sha256'],$r['audit_event_id']]);
        """,*map(str,[tenant,user,project,admin,hold])))
        last,stop=sql(src,'SHOW MASTER STATUS').split()[:2]
        check(log==last and int(stop)>int(start),'missing log interval')
        sql(src,'FLUSH BINARY LOGS')
        archive=root/'journal.bin'
        archive.write_bytes((root/'source'/log).read_bytes())
    with server(root/'replacement',129) as dest:
        subprocess.run(client(dest),input=base,check=True)
        count=f'SELECT COUNT(*) FROM {DB}.service_runs WHERE project_id='
        check(sql(dest,count+str(project))=='2','wrong base copy')
        review(dest,root/'restored-before',4,1)
        replay=subprocess.check_output(['mysqlbinlog','--no-defaults','--verify-binlog-checksum',
            '--start-position='+start,'--stop-position='+stop,str(archive)])
        subprocess.run(client(dest),input=replay,check=True)
        review(dest,root/'restored-after',2,0)
        php(dest,'-r',r"""
            require 'src/Db.php';
            require 'src/DataLifecycle/ProjectErasure.php';
            $db=AIVisiory\Infrastructure\Db::connect();
            $r=AIVisiory\DataLifecycle\ProjectErasure::purge($db,(int)$argv[1],(int)$argv[2],(int)$argv[3],
                'large.example',$argv[4],$argv[5]);
            if (!$r['replayed'] || $r['audit_event_id']!==(int)$argv[6] || $r['deleted_counts']['service_runs']!==2)
                throw new RuntimeException('Incorrect replay');
        """,*map(str,[tenant,user,project,digest,key,event]))
        check(sql(dest,snapshot)==neighbor,'other project reports lost, reassigned or changed')
        check(sql(dest,f'SELECT COUNT(*) FROM {DB}.project_memberships WHERE project_id={project}')=='0',
              'purged project memberships returned')
        check(sql(dest,f'SELECT COUNT(*) FROM {DB}.project_memberships WHERE project_id={keep} AND revoked_at IS NULL')=='2',
              'neighbor memberships changed')
        check(sql(dest,f'''SELECT COUNT(*) FROM {DB}.data_legal_holds WHERE id={hold} AND released_at IS NOT NULL
            AND released_by_admin_id={admin}''')=='1','release evidence missing')
        check(sql(dest,count+str(project))=='0','purged reports returned')
        check(sql(dest,f'SELECT COUNT(*) FROM {DB}.projects WHERE id={project}')=='0','project restored incorrectly')
        check(sql(dest,f"""SELECT COUNT(*) FROM {DB}.data_deletion_events WHERE scope='PROJECT'
            AND subject_id={project} AND action='PROJECT_PURGED'""")=='1','duplicate purge event')
        print('PASS 180-day review, hold, stale approval, confirmed purge and idempotent replay after recovery')


if __name__=='__main__':
    with tempfile.TemporaryDirectory(prefix='purge-',dir='/tmp') as tmp:
        verify(Path(tmp))
