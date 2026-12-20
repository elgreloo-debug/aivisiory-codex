"""Run from repo root on Linux with matching MySQL 8.0 server/client tools and PHP on PATH."""
import argparse
import json
import os
import subprocess as sp
import tempfile
import time
from contextlib import contextmanager
from pathlib import Path

DB = 'aivisiory_integration_test'


def check(condition, reason):
    if not condition:
        raise RuntimeError(reason)


@contextmanager
def server(path, number):
    path.mkdir(mode=0o700)
    sock = str(path / 'test.sock')
    args = ['mysqld', '--no-defaults', '--datadir=' + str(path), '--skip-networking',
            '--mysqlx=OFF', '--secure-file-priv=NULL', '--socket=' + sock,
            '--pid-file=' + str(path / 'pid'), '--log-error=' + str(path / 'startup.log'),
            '--innodb-buffer-pool-size=64M', '--server-id=' + str(number), '--log-bin=events']
    if os.getenv('LOCAL_MYSQL_BASE'):
        args.append('--basedir=' + os.environ['LOCAL_MYSQL_BASE'])
    sp.run(args + ['--initialize-insecure'], check=True, timeout=90)
    proc = sp.Popen(args)
    try:
        for _ in range(300):
            if proc.poll() is not None:
                raise RuntimeError('temporary MySQL startup failed')
            if Path(sock).is_socket() and sp.run(client(sock) + ['-e', 'SELECT 1'],
                    stdout=sp.DEVNULL, stderr=sp.DEVNULL).returncode == 0:
                break
            time.sleep(.1)
        else:
            raise RuntimeError('socket unavailable')
        yield sock
    finally:
        if proc.poll() is None:
            proc.terminate()
            proc.wait(timeout=60)


def client(sock, tool='mysql'):
    return [tool, '--no-defaults', '--protocol=socket', '--socket=' + sock, '-uroot']


def sql(sock, statement):
    return sp.check_output(client(sock) + ['-BN', '-e', statement], text=True).strip()


def environment(sock):
    env = {k: v for k, v in os.environ.items() if not k.startswith('AIVISIORY_')}
    env.update(AIVISIORY_ENV='test', AIVISIORY_DISPOSABLE_DB='YES',
               AIVISIORY_DSN=f'mysql:unix_socket={sock};dbname={DB};charset=utf8mb4',
               AIVISIORY_DB_USER='root', AIVISIORY_DB_PASSWORD='')
    return env


def php(sock, *args):
    return sp.check_output(['php', *args], env=environment(sock), text=True).strip()


def run(root):
    source = root / 'source'
    with server(source, 101) as orig:
        sql(orig, 'CREATE DATABASE ' + DB + ' CHARACTER SET utf8mb4')
        php(orig, 'scripts/migrate.php', '--apply')
        ids = php(orig, '-r', """
            require 'tests/support/LargeDatasetFixture.php';
            $f=new LargeDatasetFixture();
            require_once 'src/ServiceWorkbench/BatchImport.php';
            $meta=['start'=>'2026-10-01','end'=>'2026-10-31'];
            foreach($f->projects as $index=>$id){
                $args=[$f->db,$f->tenant,$f->user,$id];
                $session=AIVisiory\\ServiceWorkbench\\BatchImport::create(...[...$args,'gsc',$meta,bin2hex(random_bytes(16))]);
                $page=$index?'https://second.example/':'https://large.example/';
                $row=['date'=>'2026-10-20','query'=>'demo','url'=>$page,'device'=>'mobile','country'=>'ukr',
                    'clicks'=>1,'impressions'=>10,'position'=>3];
                AIVisiory\\ServiceWorkbench\\BatchImport::append(...[...$args,$session['id'],0,['rows'=>[$row]]]);
            }
            $f->db->exec("UPDATE service_import_sessions SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 HOUR,
                created_at=UTC_TIMESTAMP()-INTERVAL 31 DAY");
            echo json_encode([$f->tenant,$f->user,$f->other,...$f->projects]);
        """)
        tenant, owner, reader, project, second = json.loads(ids)
        dump = sp.check_output(client(orig, 'mysqldump') +
            ['--single-transaction', '--hex-blob', '--set-gtid-purged=OFF', '--databases', DB])
        # No concurrent writers. Use transaction boundaries, not second-resolution timestamps.
        log, start = sql(orig, 'SHOW MASTER STATUS').split()[:2]
        php(orig, '-r', """
            require 'src/Db.php';
            require 'src/DataLifecycle/LegalHold.php';
            $db=AIVisiory\\Infrastructure\\Db::connect();
            $db->exec("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role)
                VALUES('hold@example.invalid','test','test','operator')");
            $actor=['platform_admin_id'=>(int)$db->lastInsertId(),'platform_role'=>'operator',
                'platform_2fa'=>true,'platform_authenticated_at'=>time()];
            AIVisiory\\DataLifecycle\\LegalHold::set($db,$actor,'PROJECT',(int)$argv[1],'LEGAL_REQUEST');
        """, str(project))
        sql(orig, f"""USE {DB}; START TRANSACTION;
            UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP()
              WHERE tenant_id={tenant} AND project_id={project} AND user_id={reader};
            UPDATE projects SET hostname='checkpoint.example' WHERE id={project}; COMMIT;""")
        end_log, stop = sql(orig, 'SHOW MASTER STATUS').split()[:2]
        check(log == end_log and int(start) < int(stop), 'invalid log positions')
        sql(orig, f"UPDATE {DB}.projects SET hostname='too-late.example' WHERE id={project}")
        sql(orig, 'FLUSH BINARY LOGS')
        journal = (source / log).read_bytes()
        check(len(journal) > int(stop), 'missing negative control')
        identity = sql(orig, 'SELECT @@server_uuid')
    # No original server is available during recovery.
    with server(root / 'replacement', 102) as replica:
        check(identity != sql(replica, 'SELECT @@server_uuid'), 'server reused')
        started = time.monotonic()
        sp.run(client(replica), input=dump, check=True)
        query = f'SELECT hostname FROM {DB}.projects WHERE id={project}'
        check(sql(replica, query) == 'large.example', 'base snapshot differs')
        archive = root / 'journal.bin'
        archive.write_bytes(journal)
        replay = sp.check_output(['mysqlbinlog', '--no-defaults', '--verify-binlog-checksum',
             '--start-position='+start, '--stop-position='+stop, str(archive)])
        sp.run(client(replica), input=replay, check=True)
        check(sql(replica, query) == 'checkpoint.example', 'checkpoint lost or exceeded')
        result = php(replica, '-r', """
            require 'src/Db.php';require 'src/Security.php';require 'src/DataLifecycle/LegalHold.php';
            [$t,$u,$r,$p,$q]=json_decode($argv[1],true);
            $db=AIVisiory\\Infrastructure\\Db::connect();
            $can=fn($user,$project)=>AIVisiory\\Security\\Security::projectAccess($db,$t,$user,$project);
            $held=fn($id)=>(bool)AIVisiory\\DataLifecycle\\LegalHold::activeForProject($db,$t,$id);
            echo json_encode([$can($u,$p),$can($r,$p),$can($r,$q),$held($p),$held($q)]);
        """, ids)
        check(json.loads(result) == [True, False, True, True, False], 'ACL or retention mismatch')
        elapsed = time.monotonic()-started
        # These retention commands act on the recovered disposable schema only.
        def preview():
            return json.loads(php(replica, '-r', r'''
                require 'src/Db.php';require_once 'src/ServiceWorkbench/BatchImport.php';
                echo json_encode(AIVisiory\ServiceWorkbench\BatchImport::retentionPreview(
                    AIVisiory\Infrastructure\Db::connect(),30));
            '''))
        def count(table):
            return int(sql(replica, f'SELECT COUNT(*) FROM {DB}.{table}'))
        check(preview()['expirable'] == 1 and count('service_import_chunks') == 2, 'dry run or hold')
        for expected in [1, 0]:
            check(json.loads(php(replica, 'scripts/expire_batch_imports.php', '1'))['expired'] == expected,
                  'expiry not idempotent')
        check(preview()['purgeable'] == 1, 'metadata policy')
        for expected in [1, 0]:
            check(json.loads(php(replica, 'scripts/purge_import_metadata.php', '30', '1'))['purged'] == expected,
                  'metadata purge not idempotent')
        check(count('service_import_chunks') == 1 and
              sql(replica, f'SELECT project_id FROM {DB}.service_import_sessions') == str(project),
              'held import lost')
        check(sql(replica, f"SELECT subject_id FROM {DB}.data_deletion_events WHERE action='IMPORT_EXPIRED'")
              == str(second), 'audit subject or duplicate')
        print(json.dumps(dict(status='PASS', scope='isolated local MySQL checkpoint',
             recovery_seconds=round(elapsed, 3), retention_replay=True, snapshot_bytes=len(dump),
             start=int(start), stop=int(stop), source_offline=True, network=False)))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--account', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='pitr-', dir='/tmp') as directory:
        run(Path(directory))

        if args.account:
            with server(Path(directory) / 'account', 103) as sock:
                sql(sock, 'CREATE DATABASE ' + DB + ' CHARACTER SET utf8mb4')
                php(sock, 'scripts/migrate.php', '--apply')
                env = environment(sock)
                env['AIVISIORY_AUDIT_DIR'] = directory
                sp.run(['python3', 'tests/integration/account_http_v269.py'], env=env, check=True, timeout=120)
                # Use an empty private staging area. Never use application upload paths.
                stage = Path(directory) / 'imports'
                stage.mkdir(mode=0o700)
                env.update(AIVISIORY_RAW_SOURCE_DIR=str(stage), AIVISIORY_PILOT_LIMITS='YES',
                           AIVISIORY_LARGE_DATASET_ENABLED='YES')
                for case in ('review_inventory', 'import_equivalence'):
                    sp.run(['php', 'tests/integration/' + case + '.php'], env=env, check=True, timeout=120)
