"""Run from repo root on Linux with matching MySQL 8.0 server/client tools and PHP on PATH."""
import argparse
import json
import os
import subprocess as sp
import tempfile
import time
from contextlib import contextmanager
from pathlib import Path
from html.parser import HTMLParser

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
    env.pop('DATAFORSEO_CREDENTIALS_FILE', None)
    env.pop('DATAFORSEO_APPROVED_SHA256', None)
    env.update(AIVISIORY_ENV='test', AIVISIORY_DISPOSABLE_DB='YES',
               AIVISIORY_DSN=f'mysql:unix_socket={sock};dbname={DB};charset=utf8mb4',
               AIVISIORY_DB_USER='root', AIVISIORY_DB_PASSWORD='')
    return env


def php(sock, *args):
    return sp.check_output(['php', *args], env=environment(sock), text=True).strip()


def probe_workspace(sock, root, tenant, user, project, expected):
    # Only synthetic sessions, in a private path wiped together with the two databases.
    session_path = root / 'sessions'
    session_path.mkdir(mode=0o700, exist_ok=True)
    page = php(sock, '-d', 'session.save_path=' + str(session_path), '-r', r"""
        require 'src/Db.php';
        $db=AIVisiory\Infrastructure\Db::connect();
        $q=$db->prepare('SELECT credentials_version FROM users WHERE id=?');
        $q->execute([$argv[2]]);
        session_start();
        $_SESSION=['authenticated_at'=>time(),'last_seen_at'=>time(),'tenant_id'=>(int)$argv[1],
            'user_id'=>(int)$argv[2],'credentials_version'=>(int)$q->fetchColumn()];
        $_COOKIE[session_name()]=session_id();
        session_write_close();
        $_SERVER['REQUEST_METHOD']='GET';
        $_GET=['project_id'=>$argv[3],'research'=>'46','lang'=>'en'];
        register_shutdown_function(static function(){echo ' HTTP:'.(http_response_code()?:200);});
        require 'public/analysis_workspace.php';
    """, str(tenant), str(user), str(project))
    class Workspace(HTMLParser):
        def __init__(self):
            super().__init__()
            self.mains = []
            self.projects = []
            self.inside = False
            self.context = False
            self.domain = False
            self.host = ''

        def handle_starttag(self, tag, attrs):
            fields = dict(attrs)
            if tag == 'main':
                self.mains.append(fields.get('id'))
                self.inside = True
            if tag == 'header' and fields.get('id') == 'report-context':
                self.projects.append(fields.get('data-project'))
                self.context = self.inside
            if tag == 'b' and self.context:
                self.domain = True

        def handle_data(self, data):
            if self.domain:
                self.host += data

        def handle_endtag(self, tag):
            if tag == 'b':
                self.domain = False
            if tag == 'header':
                self.context = False
            if tag == 'main':
                self.inside = False

    view = Workspace()
    view.feed(page)
    view.close()
    if expected is None:
        check(page.endswith('HTTP:403') and not view.mains and not view.projects, 'revoked workspace access')
    else:
        check(page.endswith('HTTP:200'), 'workspace response')
        check(view.mains == ['research-main'], 'workspace landmark')
        check(view.projects == [str(project)] and view.host == expected, 'workspace project and host')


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
        probe_workspace(orig, root, tenant, owner, project, 'large.example')
        digests = f'SELECT session_id,sequence_no,HEX(payload_sha256) FROM {DB}.service_import_chunks ORDER BY session_id,sequence_no'
        payloads = (f'SELECT id, HEX(metadata_sha256), chain_sha256, row_count, byte_count, '
                    f'SHA2(CAST(metadata_json AS CHAR),256), SHA2(CAST(aggregate_json AS CHAR),256) '
                    f'FROM {DB}.service_import_sessions ORDER BY id')
        original_payloads = sql(orig, payloads)
        check(len(original_payloads.splitlines()) == 2 and 'NULL' not in original_payloads,
              'fixture payloads incomplete')
        original_chunks = sql(orig, digests)
        check(len(original_chunks.splitlines()) == 2, 'missing import chunks')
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
        sql(orig, 'FLUSH BINARY LOGS')
        sql(orig, f"""USE {DB}; START TRANSACTION;
            UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP()
              WHERE tenant_id={tenant} AND project_id={project} AND user_id={reader};
            UPDATE projects SET hostname='checkpoint.example' WHERE id={project}; COMMIT;""")
        end_log, stop = sql(orig, 'SHOW MASTER STATUS').split()[:2]
        checkpoint = time.monotonic()
        check(log != end_log and int(start)>4 and int(stop)>4, 'expected rotated log')
        check(int(end_log.rsplit('.', 1)[1]) == int(log.rsplit('.', 1)[1])+1, 'missing journal segment')
        sql(orig, f"UPDATE {DB}.projects SET hostname='too-late.example' WHERE id={project}")
        sql(orig, 'FLUSH BINARY LOGS')
        journals = []
        for name in (log, end_log):
            archive = root / name
            archive.write_bytes((source / name).read_bytes())
            journals.append(str(archive))
        check(archive.stat().st_size > int(stop), 'missing negative control')
        identity = sql(orig, 'SELECT @@server_uuid')
        started = time.monotonic()
    # No original server is available during recovery.
    with server(root / 'replacement', 102) as replica:
        check(identity != sql(replica, 'SELECT @@server_uuid'), 'server reused')
        sp.run(client(replica), input=dump, check=True)
        query = f'SELECT hostname FROM {DB}.projects WHERE id={project}'
        check(sql(replica, query) == 'large.example', 'base snapshot differs')
        replay = sp.check_output(['mysqlbinlog', '--no-defaults', '--verify-binlog-checksum',
             '--start-position='+start, '--stop-position='+stop, *journals])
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
        check(sql(replica, digests) == original_chunks, 'import digest mismatch')
        check(sql(replica, payloads) == original_payloads, 'import data mismatch')
        probe_workspace(replica, root, tenant, owner, project, 'checkpoint.example')
        probe_workspace(replica, root, tenant, reader, project, None)
        probe_workspace(replica, root, tenant, reader, second, 'second.example')
        elapsed = time.monotonic()-started
        check(elapsed < 4*3600, 'local RTO exceeded')
        check(started-checkpoint < 24*3600, 'local checkpoint age exceeded')
        sql(replica, f"USE {DB}; UPDATE projects SET hostname='writable.example' WHERE id={second}")
        probe_workspace(replica, root, tenant, reader, second, 'writable.example')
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
        check(sql(replica, payloads) in original_payloads.splitlines(), 'held payload changed')
        print(json.dumps(dict(status='PASS', scope='isolated local MySQL checkpoint',
             workspace_switched=True, import_digests=2, import_payloads=2, journal_segments=2, writable=True,
             checkpoint_age_seconds=round(started-checkpoint,3), recovery_seconds=round(elapsed, 3), retention_replay=True, snapshot_bytes=len(dump),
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
                for case in ('provider_activation', 'service_render_matrix', 'integration/google_signup_wallet',
                             'integration/groq_job_core_20261111', 'integration/groq_pilot_queue_20261113'):
                    sp.run(['php', 'tests/' + case + '.php'], env=env, check=True, timeout=120)
                # Use an empty private staging area. Never use application upload paths.
                stage = Path(directory) / 'imports'
                stage.mkdir(mode=0o700)
                env.update(AIVISIORY_RAW_SOURCE_DIR=str(stage), AIVISIORY_PILOT_LIMITS='YES',
                           AIVISIORY_LARGE_DATASET_ENABLED='YES')
                for case in ('review_inventory', 'import_equivalence'):
                    sp.run(['php', 'tests/integration/' + case + '.php'], env=env, check=True, timeout=120)
