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

function disposableMysql(string $dir, &$server, bool $upgradeGoogle=false): void {
    if (!extension_loaded('pdo_mysql')) throw new RuntimeException('pdo_mysql required');
    if (disk_free_space($dir) < 3 * 1024 ** 3) throw new RuntimeException('Need 3 GiB free');
    $socket = "$dir/mysql.sock";
    if (strlen($socket) > 100 || str_contains($socket,';')) throw new RuntimeException('Choose a shorter TMPDIR without semicolons');
    $base = realpath(getenv('LOCAL_MYSQL_BASE') ?: '/usr');
    if (!$base) throw new RuntimeException('Set LOCAL_MYSQL_BASE to a MySQL installation');
    $exe = getenv('LOCAL_MYSQLD') ?: "$base/sbin/mysqld";
    $options = [$exe,'--no-defaults',"--basedir=$base","--datadir=$dir/data",
        '--skip-networking','--mysqlx=OFF','--secure-file-priv=NULL','--skip-log-bin',
        "--socket=$socket","--pid-file=$dir/mysql.pid","--log-error=$dir/mysql.log",
        '--innodb-buffer-pool-size=128M'];
    if (is_dir("$base/share/mysql-8.0/english")) $options[]="--lc-messages-dir=$base/share/mysql-8.0";
    launchLocal([...$options,'--initialize-insecure'], "$dir/init.log");
    $server = launchLocal($options, "$dir/init.log", true);
    $dsn = "mysql:unix_socket=$socket";
    for ($i=0; $i<150 && proc_get_status($server)['running']; $i++) {
        try {
            $pdo = new PDO($dsn,'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            break;
        } catch (PDOException) { usleep(200000); }
    }
    if (!isset($pdo)) throw new RuntimeException("MySQL did not start. See $dir/mysql.log");
    $version = $pdo->query('SELECT VERSION()')->fetchColumn();
    if (!str_starts_with($version,'8.')) throw new RuntimeException('MySQL 8 required');
    echo "LOCAL disposable MySQL $version\n";
    $pdo->exec('CREATE DATABASE aivisiory_integration_test CHARACTER SET utf8mb4');
    putenv('AIVISIORY_ENV=test');
    putenv('AIVISIORY_DISPOSABLE_DB=YES');
    putenv("AIVISIORY_DSN=$dsn;dbname=aivisiory_integration_test;charset=utf8mb4");
    putenv('AIVISIORY_DB_USER=root');
    putenv('AIVISIORY_DB_PASSWORD=');
    launchLocal(['php','scripts/migrate.php','--apply',...($upgradeGoogle?['--to=059']:[])], "$dir/migrate.log");
}
