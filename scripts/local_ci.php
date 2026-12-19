<?php
declare(strict_types=1);
// Offline Linux runner. Never dispatch Actions, read repository secrets or publish a CI result.
if (PHP_SAPI !== 'cli') exit(77);
chdir(dirname(__DIR__));
umask(0077);
$profile = $argv[1] ?? '';
if (!in_array($profile, ['rules','pdf','services','ui','chromium','firefox','webkit','batch10','report'], true)) {
    fwrite(STDERR, "Usage: php scripts/local_ci.php rules|pdf|services|ui|chromium|firefox|webkit|batch10|report\n");
    exit(64);
}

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

function runLocalTests(array $tests, string $log): void {
    foreach ($tests as $test) {
        if (!preg_match('~^(?:-d memory_limit=128M )?(?:tests/(?:integration/)?|verification/resilience-20261218/)[a-zA-Z0-9_-]+\.php(?: --mysql)?$~D', $test))
            throw new RuntimeException("Unexpected test path $test");
        launchLocal(['php', ...explode(' ', $test)], $log);
    }
}

function disposableMysql(string $dir, &$server): void {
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
    launchLocal(['php','scripts/migrate.php','--apply'], "$dir/migrate.log");
}

function browserLocal(string $engine, string $dir, &$web): void {
    $address='127.0.0.1:8123';
    putenv("DASHBOARD_ADDRESS=$address");
    putenv("UI_ENGINE=$engine");
    mkdir("$dir/sessions",0700);
    $php=['php','-d',"session.save_path=$dir/sessions"];
    $web=launchLocal([...$php,'-S',$address,'-t','public','scripts/dev_router.php'],"$dir/http.log",true);
    for ($i=0; $i<50; $i++) {
        usleep(100000);
        if (!proc_get_status($web)['running']) throw new RuntimeException('Local server exited. Check port 8123');
        $s=@stream_socket_client("tcp://$address",$errno,$error,0.2);
        if ($s) { fclose($s); break; }
    }
    if (!$s || !proc_get_status($web)['running']) throw new RuntimeException('Local server unavailable');
    $batch=$engine==='batch10';
    if ($batch) {
        $engine='chromium';
        putenv('UI_ENGINE=chromium');
        putenv('BATCH10=1');
    } else putenv('BATCH10');
    foreach (($batch?['pair33'=>24]:['six33'=>9,'pair33'=>48]) as $test=>$expected) {
        $out="$dir/$test.log";
        launchLocal(['timeout','900s',...$php,"tests/integration/$test.php"],$out);
        $prefix=$test==='six33'?'SIX':'PAIR';
        $rows=file($out,FILE_IGNORE_NEW_LINES);
        $passes=preg_grep("/^$prefix (en|ru|ua) .+ PASS$/D",$rows);
        if (count(array_unique($passes))!==$expected || !preg_grep("/^BROWSER $engine /",$rows))
            throw new RuntimeException("Incomplete browser results in $out");
    }
}

$server=$web=null;
$dir=rtrim(sys_get_temp_dir(),'/').'/aiv-ci-'.bin2hex(random_bytes(6));
if (!mkdir($dir,0700)) exit(1);
$log="$dir/tests.log";
echo "LOCAL $profile PHP ",PHP_VERSION," logs $dir\n";
$status=1;
try {
    foreach (array_keys(getenv()) as $name) {
        if (str_starts_with($name,'AIVISIORY_') || in_array($name,['GITHUB_TOKEN','GH_TOKEN'],true)) putenv($name);
    }
    launchLocal(['git','rev-parse','HEAD'],"$dir/revision");
    if ($profile==='report') {
        launchLocal(['php','scripts/verify_launch_report.php'],$log);
    } elseif ($profile==='rules') {
        $yaml=file_get_contents('.github/workflows/service-rules.yml');
        if (!preg_match("~<<'SUITES'\\R(.*?)\\R +SUITES\\s*$~sD",$yaml,$m)) throw new RuntimeException('Check suite list');
        $names=preg_split('/\s+/',trim($m[1]),-1,PREG_SPLIT_NO_EMPTY);
        if (!$names) throw new RuntimeException('No suites');
        foreach ($names as $name) {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/D',$name)) throw new RuntimeException('Invalid suite');
            launchLocal(['php','-d','zend.assertions=1','-d','assert.exception=1','-d','memory_limit=256M',"tests/$name.php"],$log);
        }
    } elseif ($profile==='pdf') {
        launchLocal(['php','tests/pdf_tail32.php'],$log);
        foreach (['catalog'=>'pdf_catalog_order','extra'=>'pdf_other_modes'] as $mode=>$test) {
            mkdir("$dir/$mode",0700);
            launchLocal(['php',"tests/$test.php","$dir/$mode"],$log);
            $args=$mode==='catalog'?[]:['--extra'];
            foreach (['pdf_visible_words','pdf_review_packet'] as $check)
                launchLocal(['php',"tests/$check.php","$dir/$mode",...$args],$log);
        }
    } else {
        if ($profile==='batch10') {
            require_once __DIR__.'/batch10_evidence.php';
            $revision=batchRevision();
            runLocalTests(['tests/batch10.php'],$log);
        }
        disposableMysql($dir,$server);
        if ($profile==='services') {
            $yaml=file_get_contents('.github/workflows/services32.yml');
            $marker="          php tests/service_cases32.php";
            if (!str_contains($yaml,$marker)) throw new RuntimeException('Check services workflow');
            $lines=explode("\n",trim(substr($yaml,strpos($yaml,$marker))));
            runLocalTests(array_map(static function($line){
                $line=trim($line);
                if (!str_starts_with($line,'php ')) throw new RuntimeException('Unexpected workflow step');
                return substr($line,4);
            },$lines),$log);
        } elseif ($profile==='ui') {
            runLocalTests(['tests/six33.php','tests/pair33.php','tests/resources33.php','tests/focus33.php',
                'tests/signals33.php','tests/formsgeo33.php','tests/access33.php'],$log);
            $proof='verification/local-dates-'.bin2hex(random_bytes(6));
            putenv("AIVISIORY_MODIFIED_DATE_OUT=$proof");
            try { runLocalTests(['tests/modified_date_factor_20261110.php'],$log); }
            finally {
                putenv('AIVISIORY_MODIFIED_DATE_OUT');
                if (is_dir($proof) && !rename($proof,"$dir/dates")) throw new RuntimeException("Check $proof");
            }
            runLocalTests(['tests/snapshot_batch.php --mysql','tests/decline_display_precision_20261117.php',
                'tests/decline_content_daily_oracles.php','tests/locale_inventory.php',
                'tests/diagnostic_report_v272.php','tests/service_calculations32.php'],$log);
        } else browserLocal($profile,$dir,$web);
        if ($profile==='batch10') batchDraft($dir,$revision);
    }
    $status=0;
} catch (Throwable $e) {
    fwrite(STDERR,"FAIL LOCAL $profile ".$e->getMessage()."\n");
} finally {
    stopLocal($web);
    stopLocal($server);
}
if (!$status) echo "PASS LOCAL $profile ",trim(file_get_contents("$dir/revision")),"\n";
exit($status);
