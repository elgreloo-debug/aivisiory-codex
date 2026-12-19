<?php
declare(strict_types=1);
// Offline Linux runner. Never dispatch Actions, read repository secrets or publish a CI result.
if (PHP_SAPI !== 'cli') exit(77);
chdir(dirname(__DIR__));
umask(0077);
$profile = $argv[1] ?? '';
$batch=in_array($profile,['batch10-firefox','batch10-webkit','batch10-chromium'],true);
if ($batch) {
    $target=realpath($argv[2]??'.');
    if (!$target || !chdir($target) || !is_file('tests/support/Batch10.php')) {
        fwrite(STDERR,"Expected a trusted batch10 worktree\n");
        exit(64);
    }
}
$extended=preg_match("/^(google|coverage|journey|iphone)-(chromium|webkit|firefox)$/D",$profile,$parts);
if ($extended && $parts[1]==='iphone' && $parts[2]!=='webkit') exit(64);
if (!$batch && !$extended && !in_array($profile, ['pilot-store','wallet','rules','pdf','services','drafts','canonical','google','native','native-http','history','recovery','ui','chromium','firefox','webkit','report'], true)) {
    fwrite(STDERR, "Usage: php scripts/local_ci.php pilot-store|wallet|rules|pdf|services|drafts|canonical|google|native|native-http|history|recovery|ui|chromium|firefox|webkit|report|google-ENGINE|coverage-ENGINE|journey-ENGINE|iphone-webkit|batch10-ENGINE WORKTREE\n");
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

function browserLocal(string $engine, string $dir, &$web, bool $batch=false, string $suite=""): void {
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
    putenv($batch?'BATCH10=1':'BATCH10');
    putenv('LOCAL_SUITE');
    if ($suite==='google') {
        putenv("GOOGLE_TEST_ENGINE=$engine");
        putenv("GOOGLE_TEST_ONLY=YES");
        $out="$dir/google-$engine.log";
        launchLocal(['timeout','180s',...$php,'tests/integration/google_dashboard_fixture.php'],$out);
        $lines=file($out,FILE_IGNORE_NEW_LINES);
        foreach ([$out,"$dir/http.log"] as $file) {
            if (preg_match("/Warning:|Fatal error:|Notice:|Deprecated:/i",file_get_contents($file)))
                throw new RuntimeException("Google browser diagnostics in $file");
        }
        foreach (['en','ru','ua'] as $locale) foreach ([360,1280] as $width)
            if (!in_array("GOOGLE $engine $locale $width PASS",$lines,true)) throw new RuntimeException("Incomplete Google browser run in $out");
        return;
    }
    if ($suite!=='') {
        putenv("LOCAL_SUITE=$suite");
        $out="$dir/$suite.log";
        launchLocal(['timeout','900s',...$php,'tests/integration/locale_fixture.php'],$out);
        $lines=file($out,FILE_IGNORE_NEW_LINES);
        if (!preg_grep("/^BROWSER $engine /",$lines)) throw new RuntimeException("Wrong engine in $out");
        foreach (['en','ru','ua'] as $lang) {
            if (in_array($suite,['journey','iphone'],true)) {
                foreach (['verify','reset'] as $type) foreach ([320,1024] as $width)
                    if (!in_array("MAIL $lang $type $width PASS",$lines,true)) throw new RuntimeException("Missing mail check in $out");
                foreach (['backlinks','decline_detection'] as $service)
                    if (!in_array("JOURNEY $lang $service PASS",$lines,true)) throw new RuntimeException("Missing journey in $out");
            } else {
                if (!in_array('VIOLATIONS 0',$lines,true) || !preg_grep("/^FEEDBACK $lang .* PASS$/D",$lines))
                    throw new RuntimeException("Incomplete coverage in $out");
                foreach ([360,1280] as $width) {
                    $states=preg_grep("/^AUDIT .+ $lang $width [0-9]+ 0$/D",$lines);
                    if (count(array_unique($states))<46) throw new RuntimeException("Missing $lang $width states in $out");
                }
            }
        }
        return;
    }
    foreach (($batch?['pair33'=>24]:['six33'=>9,'pair33'=>48]) as $test=>$expected) {
        $out="$dir/$test.log";
        launchLocal(['timeout','900s',...$php,"tests/integration/$test.php"],$out);
        $prefix=$test==='six33'?'SIX':'PAIR';
        $rows=file($out,FILE_IGNORE_NEW_LINES);
        $passes=preg_grep("/^$prefix (en|ru|ua) .+ PASS$/D",$rows);
        if ($batch) {
            require_once getcwd().'/tests/support/Batch10.php';
            foreach (['en','ru','ua'] as $lang) foreach (batchCases() as $name=>$data) {
                $ids=implode(',',batchIds()[explode('/',$name)[0]]);
                if (!in_array("PAIR $lang $name $ids PASS",$passes,true)) throw new RuntimeException("Missing $lang $name");
            }
        }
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
            foreach (['pdf_visible_words','pdf_technical_values','pdf_review_packet'] as $check)
                launchLocal(['php',"tests/$check.php","$dir/$mode",...$args],$log);
        }
    } else {
        disposableMysql($dir,$server,$profile==='google');
        if ($profile==='pilot-store') {
            require_once 'tests/support/P2ServiceFixture_20261109.php';
            $manifest=json_decode(file_get_contents('config/service_input_modes_20261106.json'),true,64,JSON_THROW_ON_ERROR);
            $expected=P2ServiceFixture::selectedModes($manifest,null);
            putenv('AIVISIORY_P2_MODES');
            launchLocal(['php',"-d","sys_temp_dir=$dir","tests/service_p2_store_20261109.php","--local"],$log);
            $files=glob("$dir/p2-*/store.json");
            if(count($files)!==1)throw new RuntimeException('Missing pilot storage result');
            $report=json_decode(file_get_contents($files[0]),true,64,JSON_THROW_ON_ERROR);
            if ($report['status']!=='PASS'||$report['failures']!==[]||$report['selected_modes']!==$expected||
                count($report['modes'])!==count($expected)||preg_match('/Warning:|Notice:|Fatal error:/',file_get_contents($log)))
                throw new RuntimeException('Incomplete pilot storage tests');
        } elseif ($profile==='wallet') {
            foreach (["wallet_integrity_v144","wallet_integrity_hardening_v145","wallet_audit_strict_v260","wallet_ledger_order","wallet_reservation_v137","wallet_settlement_v140"] as $test)
                launchLocal(["php","tests/$test.php"],$log);
            foreach (['DSN','DB_USER','DB_PASSWORD'] as $key) {
                $alias=['DSN'=>'DSN','DB_USER'=>'USER','DB_PASSWORD'=>'PASSWORD'][$key];
                putenv("AIV_TEST_MYSQL_$alias=".getenv("AIVISIORY_$key"));
            }
            foreach (['wallet_refund_snapshot','wallet_mysql_v142','wallet_reconciliation_mysql_v143','wallet_topup_v453'] as $test)
                launchLocal(['php','-d','zend.exception_ignore_args=1',"tests/integration/$test.php"],$log);
            putenv("AIVISIORY_ENABLE_MOCK_WORKFLOW=YES");
            putenv("AIVISIORY_RATE_SECRET=".bin2hex(random_bytes(32)));
            launchLocal(["php","-d","sys_temp_dir=$dir","tests/integration/mock_operator_v517.php","--local-proof"],$log);
            if (!str_contains(file_get_contents($log),'PASS refund snapshot') || preg_match('/Warning:|Notice:|Fatal error:/',file_get_contents($log)))
                throw new RuntimeException('Incomplete wallet checks');
        } elseif ($profile==='google') {
            launchLocal(["php","-d","session.save_path=$dir","scripts/google_checks.php"],$log);
            if (!str_contains(file_get_contents($log),"PASS Google checks "))
                throw new RuntimeException("Incomplete Google integration output");
        } elseif (in_array($profile,['native','native-http','canonical'],true)) {
            putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
            putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
            if ($profile!=='canonical') {
                putenv('AIVISIORY_PILOT_LIMITS=YES');
                launchLocal(["php","-d","session.save_path=$dir","tests/integration/import_json_precision_20261123.php","--provider-controls"],$log);
            }
            if ($profile==='native') {
                putenv('AIVISIORY_PILOT_LIMITS=YES');
                launchLocal(["php","tests/raw_source_header_20261115.php"],$log);
                launchLocal(["php","-d","session.save_path=$dir","tests/integration/import_json_precision_20261123.php","--source-syntax-controls"],$log);
                launchLocal(['php','tests/integration/native_cli_replay.php'],$log);
                launchLocal(["php","tests/integration/server_file_preflight_20261115.php"],$log);
            }
            putenv('AIVISIORY_PILOT_LIMITS=NO');
            if ($profile!=='native-http') launchLocal(['php','-d','memory_limit=128M','tests/integration/import_scale.php',$profile],$log);
        } elseif ($profile==='history') {
            foreach (['dataset_comparison_20261105','comparison_source_context_20261110','comparison_calendar_20261122',
                'report_comparison_v514','report_comparison_reason_text_v522','comparison_display_labels_20261115',
                'decline_comparison_semantics_20261117','decline_content_comparison_20261115',
                'integration/dataset_comparison_20261105','history_matrix'] as $test) {
                launchLocal(['php','-d','zend.assertions=1','-d','assert.exception=1',"tests/$test.php"],$log);
            }
        } elseif ($profile==='recovery') {
            putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
            foreach (['backlink_recovery','decline_recovery','decline_comparison_20261113'] as $test)
                launchLocal(['php','-d','zend.assertions=1','-d','assert.exception=1',"tests/integration/$test.php"],$log);
        } elseif ($profile==='drafts') {
            foreach (['blog_package_20261112','blog_related_contract_20261112','blog_seo_import_20261112'] as $test)
                launchLocal(['php','-d','zend.assertions=1','-d','assert.exception=1',"tests/integration/$test.php"],$log);
            foreach (['seed_18_drafts','topic_drafts'] as $source) foreach (['inserted','updated'] as $action) {
                $result="$dir/$source-$action.json";
                launchLocal(['php','scripts/seed_blog_drafts.php','--file',"content/blog/$source.json"],$result);
                if ((json_decode(explode(";",file_get_contents($result),2)[0],true,32,JSON_THROW_ON_ERROR)[$action]??0)!==18)
                    throw new RuntimeException("Unexpected import $action");
            }
            $web=launchLocal(['php','-S','127.0.0.1:8123','-t','public','public/router.php'],"$dir/http.log",true);
            usleep(300000);
            if (!proc_get_status($web)['running']) throw new RuntimeException('Local HTTP unavailable');
            launchLocal(['php','tests/blog_workbook.php'],$log);
            launchLocal(['php','scripts/blog_readiness.php','--http','--strict'],"$dir/blog.json");
        } elseif ($profile==='services') {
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
        } elseif ($extended) browserLocal($parts[2],$dir,$web,false,$parts[1]);
        else browserLocal($batch?substr($profile,8):$profile,$dir,$web,$batch);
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
