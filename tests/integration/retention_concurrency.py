"""Race actual maintenance commands on a private MySQL socket with synthetic imports."""
import json
import subprocess as sp
import tempfile
import time
from contextlib import ExitStack
from pathlib import Path

from disposable_pitr import DB, server, check, client, sql, php, environment


def race(sock, jobs, directory):
    env = environment(sock)
    env['AIVISIORY_REVIEW_DIR'] = str(directory)
    with ExitStack() as stack:
        # Block cleanup workers until all of them actually request a shared lock.
        gate = stack.enter_context(sp.Popen(client(sock) + ['-BN', '--unbuffered', DB],
                                           stdin=sp.PIPE, stdout=sp.PIPE, text=True))
        gate.stdin.write('START TRANSACTION; SELECT id FROM data_lifecycle_mutex WHERE id=1 FOR UPDATE;\n')
        gate.stdin.flush()
        check(gate.stdout.readline().strip() == '1', 'mutex unavailable')
        workers = []
        try:
            for job in jobs:
                workers.append(stack.enter_context(sp.Popen(['php', *job], env=env, stdout=sp.PIPE)))
            deadline = time.monotonic() + 15
            while int(sql(sock, "SELECT COUNT(*) FROM information_schema.innodb_trx WHERE trx_state='LOCK WAIT'")) < len(jobs):
                check(all(p.poll() is None for p in workers), 'worker exited before lock')
                check(time.monotonic() < deadline, 'workers did not overlap')
                time.sleep(.15)
            for _ in range(3):
                workers.append(stack.enter_context(sp.Popen(
                    ['php', 'scripts/retention_review.php', '--record'], env=env, stdout=sp.PIPE)))
        finally:
            gate.communicate('COMMIT;\n', timeout=10)
        results = []
        for worker in workers:
            out, _ = worker.communicate(timeout=45)
            check(worker.returncode == 0, 'maintenance failed')
            results.append(json.loads(out))
        for receipt in results[len(jobs):]:
            check(receipt['deletion_authorized'] is False, 'review authorized deletion')
        return results[:len(jobs)], results[len(jobs):]


def verify(root):
    with server(root/'source', 128) as sock:
        sql(sock, 'CREATE DATABASE '+DB+' CHARACTER SET utf8mb4')
        php(sock, 'scripts/migrate.php', '--apply')
        expected = json.loads(php(sock, '-r', r"""
            require 'tests/support/LargeDatasetFixture.php';
            require_once 'src/ServiceWorkbench/BatchImport.php';
            require_once 'src/DataLifecycle/LegalHold.php';
            use AIVisiory\ServiceWorkbench\BatchImport as B;
            use AIVisiory\DataLifecycle\LegalHold;
            $db=AIVisiory\Infrastructure\Db::connect();
            $db->exec("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role)
                VALUES('test@example.invalid','unused','unused','operator')");
            $actor=['platform_admin_id'=>(int)$db->lastInsertId(),'platform_role'=>'operator',
                    'platform_2fa'=>true,'platform_authenticated_at'=>time()];
            $meta=['start'=>'2026-10-01','end'=>'2026-10-31'];
            $row=['date'=>'2026-10-20','query'=>'retention','url'=>'https://example.invalid/',
                  'device'=>'mobile','country'=>'ukr','clicks'=>1,'impressions'=>10,'position'=>3];
            $age=$eligible=[];
            for ($i=0;$i<8;$i++) {
                $f=new LargeDatasetFixture();
                foreach ($f->projects as $j=>$p) {
                    $s=B::create($db,$f->tenant,$f->user,$p,'gsc',$meta,bin2hex(random_bytes(16)));
                    B::append($db,$f->tenant,$f->user,$p,$s['id'],0,['rows'=>[$row]]);
                    if ($i===0 && $j===1) continue;
                    $age[]=$s['id'];
                    if ($i>=2) $eligible[]=[$s['id'],$f->tenant,$p];
                }
                if ($i===0) LegalHold::set($db,$actor,'PROJECT',$f->projects[0],'LEGAL_REQUEST');
                if ($i===1) LegalHold::set($db,$actor,'ACCOUNT',$f->other,'LEGAL_REQUEST');
            }
            foreach ($age as $id) $db->prepare('UPDATE service_import_sessions
                SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 HOUR,created_at=UTC_TIMESTAMP()-INTERVAL 31 DAY
                WHERE id=?')->execute([$id]);
            echo json_encode($eligible,JSON_THROW_ON_ERROR);
        """))
        def query(statement):
            return sql(sock, 'USE '+DB+'; '+statement)

        def snapshot():
            return [sp.check_output(client(sock) + ['-BN', '--binary-as-hex', DB, '-e',
                    f"SELECT * FROM {table} ORDER BY {key}"], text=True).strip()
                    for table, key in (('service_import_sessions', 'id'), ('service_import_chunks', 'session_id'),
                                       ('service_import_row_keys', 'session_id'))]

        def preview():
            return json.loads(php(sock, '-r', r"""
                require 'src/Db.php';
                require 'src/ServiceWorkbench/BatchImport.php';
                echo json_encode(AIVisiory\ServiceWorkbench\BatchImport::retentionPreview(
                    AIVisiory\Infrastructure\Db::connect()));
            """))

        def scheduled_preview(stage, expirable, purgeable):
            folder = root/stage
            folder.mkdir(mode=0o700)
            alerts = folder/'alerts'
            alerts.mkdir(mode=0o700)
            config, state = folder/'config.json', folder/'state.json'
            config.touch(mode=0o600)
            config.write_text(json.dumps({
                'version': 1, 'state_file': str(state), 'alert_directory': str(alerts),
                'import_retention_days': 30,
                'tasks': [{'id': 'import_retention', 'interval_seconds': 3600, 'enabled': True}]
            }))
            env = environment(sock)
            env['AIVISIORY_OPERATIONS_SCHEDULE_ENABLED'] = 'YES'
            command = ['php', 'scripts/operations_schedule.php', '--once', '--config='+str(config)]
            original = snapshot()
            sp.check_output(command, env=env)
            recorded = state.read_bytes()
            task = json.loads(recorded)['tasks']['import_retention']
            check(task['state'] == 'SUCCEEDED' and task['result'] == {
                'mode': 'PREVIEW', 'expirable': expirable, 'purgeable': purgeable,
                'retention_days': 30, 'deletes_data': False
            }, 'unexpected schedule preview')
            sp.check_output(command, env=env)
            check(recorded == state.read_bytes() and original == snapshot(), 'schedule mutated inputs')

        def audit(action):
            actual = query(f"""SELECT result_json->>'$.session_id',tenant_id,subject_id
                FROM data_deletion_events WHERE scope='PROJECT' AND action='{action}'""")
            check(sorted(actual.splitlines()) == sorted('\t'.join(map(str, row)) for row in expected),
                  'missing, duplicate or cross-tenant event '+action)

        check(len(expected) == preview()['expirable'] == 12, 'expiry preview')
        keep = [sorted(line for line in rows.splitlines() if line.split('\t')[0] not in
                       {row[0] for row in expected}) for rows in snapshot()]
        check(all(len(rows) == 4 for rows in keep), 'protected fixtures')
        scheduled_preview('before', 12, 0)
        before = snapshot()
        base = sp.check_output(client(sock, 'mysqldump') + [
            '--single-transaction', '--hex-blob', '--set-gtid-purged=OFF', '--databases', DB])
        log, start = sql(sock, 'SHOW MASTER STATUS').split()[:2]
        directory = root/'reviews'
        directory.mkdir(mode=0o700)
        expiry = ['scripts/expire_batch_imports.php', '4']
        purge = ['scripts/purge_import_metadata.php', '30', '4']
        receipts = []
        for job, field, action in [(expiry, 'expired', 'IMPORT_EXPIRED'),
                                   (purge, 'purged', 'IMPORT_METADATA_PURGED')]:
            results, batch = race(sock, [job]*4, directory)
            receipts.extend(batch)
            check(sorted(r[field] for r in results) == [0, 4, 4, 4], 'batch limit '+field)
            audit(action)
            if job == expiry:
                scheduled_preview('after-expiry', 0, 12)
                check(preview()['purgeable'] == 12, 'purge preview')
        replay, batch = race(sock, [expiry, purge], directory)
        receipts.extend(batch)
        check(replay[0]['expired'] == replay[1]['purged'] == 0, 'repeat cleanup')
        audit('IMPORT_EXPIRED')
        audit('IMPORT_METADATA_PURGED')
        check([sorted(rows.splitlines()) for rows in snapshot()] == keep, 'protected inputs changed')
        dates = {r['as_of_utc'][:10] for r in receipts}
        for date in dates:
            group = [r for r in receipts if r['as_of_utc'][:10] == date]
            check(sum(r['created'] for r in group) == 1 and len({r['sha256'] for r in group}) == 1,
                  'duplicate daily receipt')
            check((directory/f'review-{date}.json').stat().st_mode & 0o777 == 0o600, 'receipt permissions')
        check(len(list(directory.iterdir())) == len(dates), 'extra receipt files')
        last, stop = sql(sock, 'SHOW MASTER STATUS').split()[:2]
        check(last == log and int(stop) > int(start), 'missing cleanup log')
        sql(sock, 'FLUSH BINARY LOGS')
        archive = root/'journal.bin'
        archive.write_bytes((root/'source'/log).read_bytes())

    # Local helpers above follow the active socket, never the original database.
    with server(root/'replacement', 129) as sock:
        sp.run(client(sock), input=base, check=True)
        check(snapshot() == before and preview()['expirable'] == 12, 'invalid starting backup')
        journal = sp.check_output(['mysqlbinlog', '--no-defaults', '--verify-binlog-checksum',
                                   '--start-position='+start, '--stop-position='+stop, str(archive)])
        sp.run(client(sock), input=journal, check=True)
        check([sorted(rows.splitlines()) for rows in snapshot()] == keep, 'invalid restored imports')
        check(query('SELECT COUNT(*) FROM data_legal_holds WHERE released_at IS NULL') == '2', 'hold lost')
        scheduled_preview('restored', 0, 0)
        for job, field in [(expiry, 'expired'), (purge, 'purged')]:
            check(json.loads(php(sock, *job))[field] == 0, 'cleanup repeated after restore')
        audit('IMPORT_EXPIRED')
        audit('IMPORT_METADATA_PURGED')
        check([sorted(rows.splitlines()) for rows in snapshot()] == keep, 'restored inputs changed')
        print('PASS 8 tenants, 12 expired + purged, 4 preserved, 24 audit events, 9 reviews, mixed retry, PITR, 3 schedule previews')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='retention-', dir='/tmp') as tmp:
        verify(Path(tmp))
