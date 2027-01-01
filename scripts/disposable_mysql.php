<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(77);
function launchLocal(array $cmd, string $log, bool $background = false) {
    echo '+ ', implode(' ', $cmd), PHP_EOL;
    $process = proc_open($cmd, [['file','/dev/null','r'],['file',$log,'a'],['redirect',1]], $pipes);
    if (!$process) throw new RuntimeException('Cannot start process');
    if ($background) return $process;
    $status = proc_close($process);
    if ($status !== 0) throw new RuntimeException("Exit $status, see $log");
}

function stopLocal($process): void {
    if (!is_resource($process)) return;
    if (proc_get_status($process)['running']) proc_terminate($process);
    proc_close($process);
}

function checkDisposableMysqlSocket(string $dir): void {
    // Fail before allocating a database if the executor cannot listen on a
    // private UNIX socket. Never fall back to another host or production DB.
    $probe = "$dir/sock.probe";
    if (file_exists($probe) || is_link($probe)) throw new RuntimeException('MySQL socket probe already exists');
    $listener = @stream_socket_server("unix://$probe", $errno, $error);
    if (!$listener) throw new RuntimeException("Local UNIX socket unavailable ($errno): $error; use an isolated environment with UNIX socket support");
    fclose($listener);
    if (!unlink($probe)) throw new RuntimeException('Cannot clean up MySQL socket probe');
}

function disposableMysql(string $dir, &$server, ?string $restoreSchema=null, ?string $throughMigration=null, bool $emptyForRelease=false): void {
    if ($emptyForRelease && ($restoreSchema!==null || $throughMigration!==null || getenv('LOCAL_MYSQL_TRANSPORT')!=='loopback'))
        throw new InvalidArgumentException('Release rehearsal requires a fresh loopback schema');
    if ($throughMigration!==null && !preg_match('/^[0-9]{3}$/D',$throughMigration)) throw new InvalidArgumentException('Invalid fixture schema version');
    if ($restoreSchema!==null && (!preg_match('/^aivisiory_restore_[0-9a-f]{12}$/D',$restoreSchema)
        || getenv('LOCAL_MYSQL_TRANSPORT')!=='loopback')) throw new InvalidArgumentException('Isolated loopback restore required');
    if (!extension_loaded('pdo_mysql')) throw new RuntimeException('pdo_mysql required');
    if (disk_free_space($dir) < 3 * 1024 ** 3) throw new RuntimeException('Need 3 GiB free');
    $transport = getenv('LOCAL_MYSQL_TRANSPORT');
    if ($transport === false) $transport = 'unix';
    if (!in_array($transport, ['unix','loopback'], true)) throw new RuntimeException('Unsupported local MySQL transport');
    $loopback = $transport === 'loopback';
    $user = 'root';
    $password = '';
    if ($loopback) {
        // Explicit opt-in only. Never accept a caller-provided host, port or DSN.
        $listener = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if (!$listener) throw new RuntimeException('Local TCP unavailable');
        $address = stream_socket_get_name($listener, false);
        fclose($listener);
        if (!$address || !preg_match('/^127[.]0[.]0[.]1:([1-9][0-9]{0,4})$/D', $address, $match))
            throw new RuntimeException('Invalid local TCP address');
        $port = (int)$match[1];
        $network = ['--bind-address=127.0.0.1', "--port=$port", '--socket=', '--skip-name-resolve'];
        $dsn = "mysql:host=127.0.0.1;port=$port";
        $user = 'aiv_test';
        $password = bin2hex(random_bytes(32));
    } else {
        $socket = "$dir/mysql.sock";
        if (strlen($socket) > 100 || str_contains($socket,';')) throw new RuntimeException('Choose a shorter TMPDIR without semicolons');
        checkDisposableMysqlSocket($dir);
        $network = ['--skip-networking', "--socket=$socket"];
        $dsn = "mysql:unix_socket=$socket";
    }
    $base = realpath(getenv('LOCAL_MYSQL_BASE') ?: '/usr');
    if (!$base) throw new RuntimeException('Set LOCAL_MYSQL_BASE to a MySQL installation');
    $exe = getenv('LOCAL_MYSQLD') ?: "$base/sbin/mysqld";
    $options = [$exe,'--no-defaults',"--basedir=$base","--datadir=$dir/data",
        ...$network,'--mysqlx=OFF','--secure-file-priv=NULL','--skip-log-bin',
        "--pid-file=$dir/mysql.pid","--log-error=$dir/mysql.log",
        '--innodb-buffer-pool-size=128M'];
    foreach (['mysql-8.4','mysql-8.0'] as $share) {
        if (is_dir("$base/share/$share/english")) {
            $options[]="--lc-messages-dir=$base/share/$share";
            if (is_dir("$base/share/$share/charsets")) $options[]="--character-sets-dir=$base/share/$share/charsets";
            break;
        }
    }
    launchLocal([...$options,'--initialize-insecure'], "$dir/init.log");
    if ($loopback) {
        // MySQL runs the private init file before accepting client connections.
        $init = "$dir/init.sql";
        $sql = "ALTER USER 'root'@'localhost' ACCOUNT LOCK;\n"
            ."CREATE DATABASE aivisiory_integration_test CHARACTER SET utf8mb4;\n"
            ."CREATE USER 'aiv_test'@'127.0.0.1' IDENTIFIED BY '$password';\n"
            ."GRANT SELECT ON performance_schema.status_by_thread TO 'aiv_test'@'127.0.0.1';\n"
            ."GRANT SELECT ON performance_schema.threads TO 'aiv_test'@'127.0.0.1';\n"
            ."GRANT SELECT ON performance_schema.data_lock_waits TO 'aiv_test'@'127.0.0.1';\n"
            ."GRANT ALL ON `aivisiory\\_integration\\_test`.* TO 'aiv_test'@'127.0.0.1';\n";
        if ($restoreSchema!==null) {
            // MySQL interprets underscores as wildcards in database grants.
            $exact=str_replace('_','\\_',$restoreSchema);
            $sql.="GRANT ALL ON `$exact`.* TO 'aiv_test'@'127.0.0.1';\n";
        }
        if (file_put_contents($init, $sql) !== strlen($sql)) throw new RuntimeException('Cannot initialize test user');
        $options[] = "--init-file=$init";
    }
    try {
        $server = launchLocal($options, "$dir/init.log", true);
        for ($i=0; $i<150 && proc_get_status($server)['running']; $i++) {
            try {
                $pdo = new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
                break;
            } catch (PDOException) { usleep(200000); }
        }
    } finally {
        if (isset($init) && is_file($init)) unlink($init);
    }
    if (!isset($pdo)) throw new RuntimeException("MySQL did not start. See $dir/mysql.log");
    $version = $pdo->query('SELECT VERSION()')->fetchColumn();
    if (!str_starts_with($version,'8.')) throw new RuntimeException('MySQL 8 required');
    echo "LOCAL disposable MySQL $version\n";
    if ($loopback) {
        $expected = realpath("$dir/data");
        $settings = $pdo->query('SELECT @@datadir, @@port, @@bind_address, CURRENT_USER()')->fetch(PDO::FETCH_NUM);
        if (!$expected || !$settings || realpath($settings[0]) !== $expected || (int)$settings[1] !== $port
            || $settings[2] !== '127.0.0.1' || $settings[3] !== 'aiv_test@127.0.0.1')
            throw new RuntimeException('Unexpected local MySQL instance');
    } else {
        $pdo->exec('CREATE DATABASE aivisiory_integration_test CHARACTER SET utf8mb4');
    }
    putenv('AIVISIORY_ENV=test');
    putenv('AIVISIORY_DISPOSABLE_DB=YES');
    putenv("AIVISIORY_DSN=$dsn;dbname=aivisiory_integration_test;charset=utf8mb4");
    putenv("AIVISIORY_DB_USER=$user");
    putenv("AIVISIORY_DB_PASSWORD=$password");
    // Only the packaged migrator should initialise a fresh release schema.
    if ($emptyForRelease) return;
    $apply=['php','scripts/migrate.php','--apply'];
    if ($throughMigration!==null) $apply[]="--to=$throughMigration";
    launchLocal($apply, "$dir/migrate.log");
}

// Called only for this process's successful local_ci run, after proc_close.
function retireLocalMysqlData(string $dir): void {
    $data="$dir/data";
    $base=realpath(sys_get_temp_dir());
    if (!$base || !preg_match('/^aiv-ci-[a-f0-9]{12}$/D',basename($dir))
        || is_link($dir) || realpath($dir)!==$base.'/'.basename($dir)
        || is_link($data) || realpath($data)!==realpath($dir).'/data'
        || !is_dir($data) || file_exists("$dir/mysql.pid") || is_link("$dir/mysql.pid")
        || !is_file("$data/auto.cnf") || !is_dir("$data/mysql")
        || !str_contains((string)file_get_contents("$dir/mysql.log"),'[MY-010910]')) {
        throw new RuntimeException('Cannot confirm stopped disposable MySQL directory');
    }
    $entries=new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($data,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $entry) {
        $path=$entry->getPathname();
        if ($entry->isLink() || $entry->isFile()) $ok=unlink($path);
        elseif ($entry->isDir()) $ok=rmdir($path);
        else $ok=false;
        if (!$ok) throw new RuntimeException('Cannot retire disposable MySQL files');
    }
    if (!rmdir($data)) throw new RuntimeException('Cannot retire disposable MySQL directory');
}
