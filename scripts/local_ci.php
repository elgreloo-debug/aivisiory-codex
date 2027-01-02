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
$extended=preg_match("/^(coverage|journey|iphone)-(chromium|webkit|firefox)$/D",$profile,$parts);
$catalogUi=preg_match('/^catalog-(language|saved|desktop)-(chromium|firefox|webkit)$/D',$profile,$catalogParts);
$comparisonHistory=preg_match('/^comparison-history-(chromium|firefox|webkit)$/D',$profile,$comparisonEngine);
$resumeUi=preg_match('/^(?:report-resume|report-clipboard|set-import)-(chromium|firefox|webkit)$/D',$profile,$resumeEngine);
$workspaceUi=preg_match('/^workspace-ui-(chromium|firefox|webkit)$/D',$profile,$workspaceEngine);
$keywordUi=preg_match('/^keyword-ui-(chromium|firefox|webkit)$/D',$profile,$keywordEngine);
$projectContext=preg_match('/^project-context-(chromium|firefox|webkit)$/D',$profile,$contextEngine);
$cabinetAccess=preg_match('/^cabinet-access-(chromium|firefox|webkit)$/D',$profile,$cabinetEngine);
$researchEvidence=preg_match('/^research-evidence-(chromium|firefox|webkit)$/D',$profile,$evidenceEngine);
$researchNavigation=preg_match('/^research-navigation-(chromium|firefox|webkit)$/D',$profile,$navigationEngine);
$researchForms=preg_match('/^research-forms-(chromium|firefox|webkit)$/D',$profile,$researchEngine);
$cabinetChecks=preg_match('/^cabinet-checks-(chromium|firefox|webkit)$/D',$profile,$checksEngine);
$uploadRecovery=preg_match('/^upload-recovery-(chromium|firefox|webkit)$/D',$profile,$uploadEngine);
$shopSources=preg_match('/^shop-sources-(chromium|firefox|webkit)$/D',$profile,$shopEngine);
$reportPages=preg_match('/^report-pages-(chromium|firefox|webkit|iphone)$/D',$profile,$reportParts);
if ($extended && $parts[1]==='iphone' && $parts[2]!=='webkit') exit(64);
if (!$resumeUi && !$workspaceUi && !$keywordUi && !$projectContext && !$catalogUi && !$comparisonHistory && !$batch && !$extended && !$reportPages && !$cabinetAccess && !$researchEvidence && !$researchNavigation && !$researchForms && !$shopSources && !$uploadRecovery && !$cabinetChecks && !in_array($profile, ['catalog-replay','catalog-access','client-package','client-launch','page-switch','source-journey','google-import','google-reports','answer-sample','client-dashboard','client-restore','client-journey','cabinet-gallery','page-url','p0-offline','browser-history','pilot-store','client-wallet','wallet','rules','pdf','services','drafts','canonical','native','native-http','history','recovery','ui','chromium','firefox','webkit','report','service-pages','research-db','report-grid','opportunity-grid','monitor-grid','schedule-grid','search-tabs','ga-grid','source-grid','inventory-grid','action-grid','link-grid','mention-grid','imported-grid','inbox-grid','picker-grid','overlap-grid','page-decline','progress-grid','operator-grid','live-grid','site-browser','research-browser'], true)) {
    fwrite(STDERR, "Usage: php scripts/local_ci.php set-import-ENGINE|report-resume-ENGINE|report-clipboard-ENGINE|workspace-ui-ENGINE|keyword-ui-ENGINE|project-context-ENGINE|catalog-replay|catalog-access|catalog-desktop-ENGINE|catalog-language-ENGINE|catalog-saved-ENGINE|comparison-history-{chromium,firefox,webkit}|cabinet-checks-{chromium,firefox,webkit}|upload-recovery-{chromium,firefox,webkit}|client-package|client-launch|page-switch|source-journey|google-import|google-reports|answer-sample|client-dashboard|client-restore|client-journey|cabinet-access-ENGINE|research-evidence-ENGINE|research-navigation-ENGINE|research-forms-ENGINE|shop-sources-ENGINE|cabinet-gallery|page-url|p0-offline|browser-history|pilot-store|client-wallet|wallet|rules|pdf|services|drafts|canonical|native|native-http|history|recovery|ui|chromium|firefox|webkit|report|coverage-ENGINE|journey-ENGINE|iphone-webkit|service-pages|research-db|report-grid|opportunity-grid|monitor-grid|schedule-grid|search-tabs|ga-grid|source-grid|inventory-grid|action-grid|link-grid|mention-grid|imported-grid|inbox-grid|picker-grid|overlap-grid|page-decline|progress-grid|operator-grid|live-grid|site-browser|research-browser|report-pages-ENGINE|batch10-ENGINE WORKTREE\n");
    exit(64);
}

require_once __DIR__.'/disposable_mysql.php';

function runLocalTests(array $tests, string $log): void {
    foreach ($tests as $test) {
        if (!preg_match('~^(?:-d memory_limit=128M )?(?:tests/(?:integration/)?|verification/resilience-20261218/)[a-zA-Z0-9_-]+\.php(?: --mysql)?$~D', $test))
            throw new RuntimeException("Unexpected test path $test");
        launchLocal(['php', ...explode(' ', $test)], $log);
    }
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

// PHP subprocesses used by browser fixtures must share the private session path.
function localResearchWeb(string $dir, int $port, &$web, bool $router, bool $rawUpload=false):void {
    $sessions="$dir/sessions";
    if(!is_dir($sessions)&&!mkdir($sessions,0700))throw new RuntimeException('Cannot create session directory');
    $address="127.0.0.1:$port";
    $probe=@stream_socket_server("tcp://$address",$errno,$error);
    if(!$probe)throw new RuntimeException("Local port $port is already in use or unavailable");
    fclose($probe);
    $php=[PHP_BINARY,'-d',"session.save_path=$sessions"];
    if ($rawUpload) array_push($php,"-d","post_max_size=17M");
    putenv("PUBLIC_TEST_PORT=$port");
    putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
    $web=launchLocal([...$php,'-S',$address,'-t','public',...($router?['scripts/dev_router.php']:[])],"$dir/http.log",true);
    $ready=false;
    for($i=0;$i<50&&proc_get_status($web)['running'];$i++){
        usleep(100000);
        $socket=@stream_socket_client("tcp://$address",$errno,$error,0.2);
        if($socket){fclose($socket);$ready=true;break;}
    }
    if(!$ready||!proc_get_status($web)['running'])throw new RuntimeException("Local HTTP unavailable on $port");
    // PHP_BIN is one executable path in Python's subprocess.Popen, not a shell command.
    $wrapper="$dir/php-with-test-sessions";
    $script="#!/bin/sh\nexec ".escapeshellarg(PHP_BINARY)." -d ".escapeshellarg("session.save_path=$sessions").' "$@"'."\n";
    if(file_put_contents($wrapper,$script)!==strlen($script)||!chmod($wrapper,0700))
        throw new RuntimeException('Cannot create PHP test wrapper');
    putenv("PHP_BIN=$wrapper");
}
function localResearchBrowser(string $dir,string $engine,bool $mobile=false):void {
    if($engine==='chromium'&&(!getenv('CHROME_BIN')||!is_executable(getenv('CHROME_BIN'))))
        throw new RuntimeException('Set CHROME_BIN to a local Chromium executable');
    if(!getenv('AXE_SCRIPT')||!is_file(getenv('AXE_SCRIPT')))throw new RuntimeException('Set AXE_SCRIPT to local axe.min.js');
    putenv("UI_ENGINE=$engine");
    putenv('REPORT_MOBILE='.($mobile?'1':'0'));
    // Do not acquire dependencies or use a system/web driver outside the local test environment.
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
    } elseif ($profile==='p0-offline') {
        // Run independent P0 checks even when disposable MySQL cannot start.
        if (!mkdir("$dir/sessions",0700)) throw new RuntimeException('Cannot create private session directory');
        $names=['safe_url_dns_ranges_20261229','security_v27','test_security_regression_v383',
            'safe_fetch_proxy_guard_v167','autonomous_csrf_session_v264','local_contract_security_v236',
            'local_security_v233','local_security_v242','test_autonomous_security_finance_v438',
            'test_offline_security_recommendations_v445','test_project_link_security_v397',
            'webroot_security_v56','auth_contract','seo_queue_access_v85','import_stream_boundaries',
            'access_control_mock_v263'];
        foreach ($names as $name) {
            launchLocal([PHP_BINARY,'-d','zend.assertions=1','-d','assert.exception=1',
                '-d','memory_limit=128M','-d',"session.save_path=$dir/sessions","tests/$name.php"],$log);
        }
        if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated):/',file_get_contents($log)))
            throw new RuntimeException("PHP diagnostics in $log");
        echo "P0 offline checks: ".count($names)." suites; static/mock evidence only where applicable\n";
    } elseif (in_array($profile,['client-launch','page-switch','source-journey','google-import','google-reports','client-dashboard'],true)) {
        putenv('LOCAL_MYSQL_TRANSPORT=loopback');
        disposableMysql($dir,$server);
        foreach (['DSN'=>'DSN','USER'=>'DB_USER','PASSWORD'=>'DB_PASSWORD'] as $alias=>$key)
            putenv("AIV_TEST_MYSQL_$alias=".getenv("AIVISIORY_$key"));
        putenv("AIVISIORY_AUDIT_DIR=$dir/account");
        putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
        putenv('AIVISIORY_MAIL_ENCRYPTION_KEY='.bin2hex(random_bytes(32)));
        if(getenv('CHROME_BIN'))putenv('CHROMIUM_PATH='.getenv('CHROME_BIN'));
        mkdir("$dir/sessions",0700);
        mkdir("$dir/ini",0700);
        if (strpbrk($dir, "\r\n\"$;:")!==false)throw new RuntimeException('Unsafe session directory');
        file_put_contents("$dir/ini/sessions.ini","session.save_path=\"$dir/sessions\"\n");
        putenv('PHP_INI_SCAN_DIR='.(getenv('PHP_INI_SCAN_DIR') ?: '').":$dir/ini");
        if ($profile==='google-reports') {
            launchLocal([PHP_BINARY,'tests/google_edit_window.php'],$log);
            // No provider credentials. Every non-local route is intercepted in the browser fixture.
            putenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID=123-ci.apps.googleusercontent.com');
            $socket=stream_socket_server('tcp://127.0.0.1:0');
            if (!$socket) throw new RuntimeException('Cannot allocate report port');
            $port=(int)explode(':',stream_socket_get_name($socket,false))[1];
            fclose($socket);
            putenv("REPORT_TEST_PORT=$port");
            putenv("REPORT_TEST_SESSIONS=$dir/sessions");
            localResearchWeb($dir,$port,$web,true);
            launchLocal(['node','tests/browser_google_project_reports.cjs'],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log")))
                throw new RuntimeException('PHP diagnostics during Google reports verification');
        } elseif (in_array($profile,['google-import','page-switch','source-journey'],true)) {
            if ($profile==='page-switch') {
                runLocalTests(['tests/keyword_text_file.php','tests/keyword_workbook.php','tests/keyword_import.php',
                    'tests/page_keywords.php','tests/integration/page_keywords.php'],$log);
            }
            if ($profile==='google-import') launchLocal([PHP_BINARY,'tests/linking_pages.php'],$log);
            if ($profile==='google-import') launchLocal([PHP_BINARY,'tests/standard_google_export.php'],$log);
            if ($profile==='google-import') launchLocal([PHP_BINARY,'tests/integration/standard_export_history.php'],$log);
            if ($profile==='source-journey') launchLocal([PHP_BINARY,'tests/fix_history.php'],$log);
            launchLocal(['python3','-B','tests/client_browser.py','--'.$profile],$log);
        } elseif ($profile==='client-dashboard') {
            foreach (['project_lifecycle_v523','dashboard_latest','project_report_scope','google_project_reports','client_services_fixture','client_dashboard_fixture'] as $test)
                launchLocal([PHP_BINARY,"tests/integration/$test.php"],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents($log)))
                throw new RuntimeException('PHP diagnostics during dashboard verification');
        } else {
            launchLocal([PHP_BINARY,'scripts/launch_gate_v116.php','--client-local'],$log);
        }
    } elseif ($profile==='client-package') {
        putenv('LOCAL_MYSQL_TRANSPORT=loopback');
        disposableMysql($dir,$server,emptyForRelease:true);
        if (!mkdir("$dir/release",0700)) throw new RuntimeException('Cannot create release directory');
        $revision=trim(file_get_contents("$dir/revision"));
        launchLocal(['bash','scripts/rehearse_client_release.sh',$revision,"$dir/release"],$log);
    } elseif ($profile==='client-restore') {
        putenv('LOCAL_MYSQL_TRANSPORT=loopback');
        $schema='aivisiory_restore_'.bin2hex(random_bytes(6));
        disposableMysql($dir,$server,$schema);
        launchLocal(['php','tests/integration/backup_local.php'],$log);
        putenv('AIVISIORY_STREAM_RESTORE_DRILL=YES');
        launchLocal(['php','tests/integration/p05_stream_restore.php',$schema],"$dir/restore.json");
        $receipt=json_decode(file_get_contents("$dir/restore.json"),true,32,JSON_THROW_ON_ERROR);
        if (($receipt['status']??null)!=='PASS'||$receipt['report_bytes']<=4194304)
            throw new RuntimeException('Missing recovery evidence');
        echo count($receipt['checks'])." restore checks, ".$receipt['report_bytes']." bytes verified\n";
    } elseif ($profile==='service-pages') {
        launchLocal(['php','tests/cabinet_design_contract.php'],$log);
        launchLocal(['python3','-B','tests/service_page_copy_static_20261228.py'],$log);
        launchLocal(['node','tests/service_page_copy_ui_20261228.cjs'],$log);
        launchLocal(['node','tests/service_brief_semantics_20261228.cjs'],$log);
        runLocalTests(['tests/service_page_copy_20261228.php','tests/service_render_matrix.php'],$log);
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
        // These integration tests require a private, temporary loopback DSN.
        if ($researchEvidence || $resumeUi || $workspaceUi || $keywordUi || $projectContext || $cabinetAccess || $researchNavigation || $researchForms || $shopSources || $uploadRecovery || $cabinetChecks || in_array($profile,['page-url','picker-grid'],true)) putenv('LOCAL_MYSQL_TRANSPORT=loopback');
        disposableMysql($dir,$server,null,$profile==='picker-grid'?'077':null);
        if ($researchEvidence) {
            $engine=$evidenceEngine[1];
            localResearchBrowser($dir,$engine);
            putenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID=123-ci.apps.googleusercontent.com');
            $port=['chromium'=>8196,'firefox'=>8197,'webkit'=>8198][$engine];
            foreach (['NO','YES'] as $mode) {
                putenv("AIVISIORY_LARGE_DATASET_ENABLED=$mode");
                localResearchWeb($dir,$port,$web,true);
                launchLocal(['timeout','900s','python3','-B','tests/integration/customer_routes.py'],$log);
                stopLocal($web);
                $web=null;
            }
            localResearchWeb($dir,$port,$web,true);
            launchLocal(['timeout','420s','python3','-B','tests/integration/project_switch.py'],$log);
            launchLocal(['timeout','300s','node','tests/browser_project_audit.cjs'],$log);
            if ($engine==='chromium') {
                launchLocal(['timeout','600s','python3','-B','tests/integration/catalog_revocation.py'],$log);
                launchLocal(['timeout','600s','python3','-B','tests/integration/research_csv.py'],$log);
            }
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log").file_get_contents($log)))
                throw new RuntimeException('PHP diagnostics during research evidence checks');
        } elseif ($researchNavigation) {
            localResearchBrowser($dir,$navigationEngine[1]);
            localResearchWeb($dir,8195,$web,true);
            launchLocal(['timeout','600s','python3','-B','tests/integration/research_navigation.py'],$log);
            launchLocal([PHP_BINARY,'tests/integration/research_history.php'],$log);
            launchLocal(['timeout','180s','python3','-B','tests/integration/research_import_retry.py'],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log").file_get_contents($log)))
                throw new RuntimeException('PHP diagnostics during research navigation checks');
        } elseif ($researchForms) {
            localResearchBrowser($dir,$researchEngine[1]);
            localResearchWeb($dir,8194,$web,true);
            launchLocal(['timeout','120s','python3','-B','tests/integration/check_file_controls.py'],$log);
            launchLocal(['timeout','180s','node','tests/browser_project_audit.cjs'],$log);
            launchLocal(['timeout','180s','node','tests/browser_discovery.cjs'],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log").file_get_contents($log)))
                throw new RuntimeException('PHP diagnostics during research form checks');
        } elseif ($cabinetChecks) {
            putenv('UI_ENGINE='.$checksEngine[1]);
            putenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID=123-ci.apps.googleusercontent.com');
            putenv('AIVISIORY_SERP_REPORTS=1');
            localResearchWeb($dir,8193,$web,true);
            runLocalTests(['tests/cabinet_outcomes.php','tests/service_page_copy_20261228.php',
                'tests/catalog_locale_integrity.php','tests/content_error_translations_20261115.php'],$log);
            foreach(['cabinet_mutation','cabinet_language','service_branch_focus','service_spacing','grid_focus'] as $test)
                launchLocal(['timeout','360s','python3','-B',"tests/integration/$test.py"],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log").file_get_contents($log)))
                throw new RuntimeException('PHP diagnostics during cabinet checks');
        } elseif ($uploadRecovery) {
            putenv('UI_ENGINE='.$uploadEngine[1]);
            launchLocal([PHP_BINARY,'-d',"session.save_path=$dir",'tests/integration/raw_import_http_20261217.php'],$log);
            putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
            putenv('AIVISIORY_PILOT_LIMITS=YES');
            if (!mkdir("$dir/stage",0700)) throw new RuntimeException('Private staging unavailable');
            putenv("AIVISIORY_RAW_SOURCE_DIR=$dir/stage");
            putenv('AIVISIORY_PUBLIC_URL=http://127.0.0.1:8193/aivisiory');
            localResearchWeb($dir,8193,$web,true,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/upload_recovery.py'],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log").file_get_contents($log)))
                throw new RuntimeException('PHP diagnostics during upload recovery');
        } elseif ($shopSources) {
            localResearchBrowser($dir,$shopEngine[1]);
            localResearchWeb($dir,8184,$web,true);
            launchLocal([PHP_BINARY,'tests/store_exports_local.php'],$log);
            launchLocal([PHP_BINARY,'tests/integration/client_store_evidence.php'],$log);
            launchLocal(['timeout','240s','python3','-B','tests/integration/shop_sources.py'],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log").file_get_contents($log)))
                throw new RuntimeException('PHP diagnostics during store import');
        } elseif ($resumeUi) {
            $engine=$resumeEngine[1];
            putenv('UI_ENGINE='.$engine);
            if ($engine==='chromium' && !getenv('CHROME_BIN')) putenv('CHROME_BIN=/usr/bin/chromium');
            localResearchWeb($dir,['chromium'=>8181,'firefox'=>8182,'webkit'=>8183][$engine],$web,true);
            if (str_starts_with($profile,'set-import-')) {
                launchLocal(['timeout','120s','python3','-B','tests/integration/set_import.py'],$log);
                launchLocal(['timeout','120s','python3','-B','tests/integration/set_switch.py'],$log);
            } elseif (str_starts_with($profile,'report-clipboard-')) {
                launchLocal(['timeout','90s','python3','-B','tests/integration/report_clipboard.py'],$log);
            } else {
                launchLocal(['timeout','60s','python3','-B','tests/integration/incomplete_network.py'],$log);
                launchLocal(['timeout','300s','python3','-B','tests/integration/report_resume.py'],$log);
            }
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log")))
                throw new RuntimeException('PHP diagnostics during report resume checks');
        } elseif ($workspaceUi) {
            $engine=$workspaceEngine[1];
            putenv('UI_ENGINE='.$engine);
            if ($engine==='chromium' && !getenv('CHROME_BIN')) putenv('CHROME_BIN=/usr/bin/chromium');
            localResearchWeb($dir,['chromium'=>8171,'firefox'=>8172,'webkit'=>8173][$engine],$web,true);
            launchLocal(['timeout','180s','python3','-B','tests/integration/workspace_recovery.py'],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log")))
                throw new RuntimeException('PHP diagnostics during workspace recovery checks');
        } elseif ($keywordUi) {
            $engine=$keywordEngine[1];
            putenv('UI_ENGINE='.$engine);
            if ($engine==='chromium' && !getenv('CHROME_BIN')) putenv('CHROME_BIN=/usr/bin/chromium');
            localResearchWeb($dir,['chromium'=>8161,'firefox'=>8162,'webkit'=>8163][$engine],$web,true);
            foreach (['keyword_project_draft','keyword_conflict'] as $test)
                launchLocal(['timeout','180s','python3','-B',"tests/integration/$test.py"],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log")))
                throw new RuntimeException('PHP diagnostics during keyword checks');
        } elseif ($projectContext) {
            putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
            putenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID=123-ci.apps.googleusercontent.com');
            $engine=$contextEngine[1];
            localResearchBrowser($dir,$engine);
            localResearchWeb($dir,['chromium'=>8151,'firefox'=>8152,'webkit'=>8153][$engine],$web,true);
            foreach (['service_pages_recovery','shared_service_pages','project_switch','project_draft_guard','empty_service_pages'] as $test)
                launchLocal(['timeout','300s','python3','-B',"tests/integration/$test.py"],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log")))
                throw new RuntimeException('PHP diagnostics during project switching');
        } elseif ($cabinetAccess) {
            putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
            putenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID=123-ci.apps.googleusercontent.com');
            localResearchBrowser($dir,$cabinetEngine[1]);
            localResearchWeb($dir,8182,$web,true);
            launchLocal(['timeout','480s','python3','-B','tests/integration/customer_routes.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/report_language.py'],$log);
            launchLocal(['timeout','180s','python3','-B','tests/integration/report_timeout.py'],$log);
            launchLocal(['timeout','180s','python3','-B','tests/integration/project_switch.py'],$log);
            launchLocal(['timeout','240s','python3','-B','tests/integration/project_sections.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/project_draft_guard.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/service_page_context.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/page_language.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/page_list_refresh.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/site_report_access.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/dashboard_retry.py'],$log);
            launchLocal(['timeout','180s','python3','-B','tests/integration/dashboard_access.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/shared_service_pages.py'],$log);
            launchLocal(['timeout','180s','python3','-B','tests/integration/empty_service_pages.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/service_pages_recovery.py'],$log);
            launchLocal(['timeout','420s','python3','-B','tests/integration/service_states.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/keyword_conflict.py'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/keyword_project_draft.py'],$log);
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log")))
                throw new RuntimeException('PHP diagnostics during cabinet route checks');
        } elseif ($profile==='catalog-replay') {
            launchLocal(['timeout','300s','python3','-B','tests/integration/catalog_replay.py'],$log);
        } elseif ($catalogUi || $comparisonHistory || in_array($profile,['catalog-access','client-journey','cabinet-gallery'],true)) {
            $port=$profile==='cabinet-gallery'?8137:8123;
            if ($catalogUi) $port=['chromium'=>8123,'firefox'=>8141,'webkit'=>8142][$catalogParts[2]];
            if ($profile==='cabinet-gallery') {
                putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
                // Synthetic ID to render the optional Google connection screen only.
                // Browser interception blocks all non-loopback requests, no credentials.
                putenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID=123-ci.apps.googleusercontent.com');
            }
            putenv('AIVISIORY_MAIL_ENCRYPTION_KEY='.bin2hex(random_bytes(32)));
            putenv("AIVISIORY_PUBLIC_URL=http://127.0.0.1:$port/aivisiory");
            putenv("DASHBOARD_ADDRESS=127.0.0.1:$port");
            putenv('AIVISIORY_PRACTICE_WALLET=YES');
            localResearchWeb($dir,$port,$web,true);
            if ($catalogUi) {
                putenv('UI_ENGINE='.$catalogParts[2]);
                if ($catalogParts[2]==='chromium' && !getenv('CHROME_BIN')) putenv('CHROME_BIN=/usr/bin/chromium');
                putenv('CATALOG_DESKTOP='.($catalogParts[1]==='desktop'?'1':'0'));
                if ($catalogParts[1]!=='language') {
                    if (!is_file(getenv('AXE_SCRIPT') ?: '')) throw new RuntimeException('Set AXE_SCRIPT to local axe.min.js');
                    launchLocal(['timeout','1500s','python3','-B','tests/integration/catalog_saved.py'],$log);
                }
                if ($catalogParts[1]!=='desktop') launchLocal(['timeout','600s','python3','-B','tests/integration/catalog_language.py'],$log);
            } elseif ($profile==='catalog-access') {
                launchLocal(['timeout','360s','python3','-B','tests/integration/catalog_revocation.py'],$log);
            } elseif ($comparisonHistory) {
                putenv('HISTORY_BROWSER='.$comparisonEngine[1]);
                if ($comparisonEngine[1]==='chromium' && !getenv('CHROME_BIN')) putenv('CHROME_BIN=/usr/bin/chromium');
                foreach (['history_links','page_history_ui'] as $test) {
                    launchLocal(['timeout','360s','python3','-B',"tests/integration/$test.py"],$log);
                }
            } elseif ($profile==='client-journey') {
                launchLocal(['php','tests/practice_wallet.php'],$log);
                launchLocal(['node','tests/integration/client_signup_journey.cjs'],$log);
            } else {
                putenv("AIV_GALLERY_DIR=$dir/gallery");
                launchLocal(['python3','-B','tests/integration/cabinet_gallery.py'],$log);
            }
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log")))
                throw new RuntimeException('PHP diagnostics during browser run');
        } elseif ($profile==='page-url') {
            // One fresh, migrated database. Keep all receipts outside the checkout.
            mkdir("$dir/sessions",0700);
            putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
            putenv("AIVISIORY_AUDIT_DIR=$dir/account");
            $php=['php','-d','zend.assertions=1','-d','assert.exception=1','-d',"session.save_path=$dir/sessions"];
            foreach (['test_systematic_35_349_v402','test_service_pipeline_v422','html_url_binding',
                       'html_comment_budget','content_review','answer_sample','page_metadata_consistency','page_factor_controls','page_contextual_links','import_factor_controls','client_capture_controls','schema_page_destinations','page_broken_link_location','integration/client_provider_scope','integration/selected_page_scope','integration/client_pagespeed','integration/client_store_evidence','integration/client_serp_cache','integration/page_seo_resources',
                       'integration/page_seo_http_limits','integration/client_audit'] as $test) {
                launchLocal([...$php,"tests/$test.php"],$log);
            }
            foreach (['services'=>'service_acceptance_v515','factors'=>'factor_persistence_v513'] as $name=>$test) {
                launchLocal([...$php,"tests/integration/$test.php",'--json'],"$dir/$name.json");
                $rows=json_decode(file_get_contents("$dir/$name.json"),true,128,JSON_THROW_ON_ERROR)[$name]??[];
                $ids=array_column($rows,$name==='services'?'service':'factor_id');
                $catalog=json_decode(file_get_contents("config/$name.json"),true,128,JSON_THROW_ON_ERROR);
                $expected=array_column($catalog,$name==='services'?'id':'ID');
                sort($ids,SORT_STRING);
                sort($expected,SORT_STRING);
                if ($ids!==$expected || count($rows)!==($name==='services'?35:349) || count(array_unique($ids))!==count($rows))
                    throw new RuntimeException("Unexpected $name inventory");
            }
            launchLocal([...$php,'scripts/run_factor_pairs.php','--strict'],"$dir/pairs.json");
            launchLocal(['python3','-B','tests/integration/account_http_v269.py'],"$dir/mail.log");
            if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated):/',file_get_contents($log)))
                throw new RuntimeException("PHP diagnostics in $log");
            echo "35 service cases, 349 persisted entries, factor pairs, account and local mail only. No live certification.\n";
        } elseif ($profile==='browser-history') {
            if (!is_executable(getenv('CHROME_BIN') ?: '/usr/bin/chromium'))
                throw new RuntimeException('Set CHROME_BIN to a local Chromium executable');
            // Both fixture and browser must use the locally owned database and host.
            putenv('AIVISIORY_BROWSER_CONTAINER');
            putenv('AIVISIORY_BROWSER_HOST');
            putenv('AIVISIORY_BROWSER_BIND');
            mkdir("$dir/sessions", 0700);
            mkdir("$dir/ini", 0700);
            $sessions = "$dir/sessions";
            if (strpbrk($sessions, "\r\n\"$;:") !== false) throw new RuntimeException('Unsafe session directory');
            file_put_contents("$dir/ini/sessions.ini", "session.save_path=\"$sessions\"\n");
            putenv('PHP_INI_SCAN_DIR='.(getenv('PHP_INI_SCAN_DIR') ?: '').":$dir/ini");
            foreach (['authenticated_history','report_preparation_races','workbench_save_races','decline_history_cap'] as $test) {
                $output = "$dir/$test.json";
                launchLocal(['timeout','300s','node',"tests/browser_{$test}_20261122.cjs"], $output);
                $result = json_decode(file_get_contents($output), true, 32, JSON_THROW_ON_ERROR);
                if (($result['status']??null)!=='PASS' || !is_int($result['checks']??null) || $result['checks']<1
                    || ($result['locales']??[])!==['en','ru','uk','ua'])
                    throw new RuntimeException("Incomplete browser history checks in $output");
                echo "$test PASS ", $result['checks'], " checks\n";
            }
        } elseif ($profile==='pilot-store') {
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
        } elseif ($profile==='client-wallet') {
            putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
            runLocalTests(['tests/client_price_preview.php','tests/client_launch_guards.php','tests/payment_boundary.php','tests/quote_catalogue.php',
                'tests/test_wallet_topup_v453.php','tests/integration/wallet_client_paging.php',
                'tests/integration/operation_budget.php','tests/integration/wallet_topup_v453.php',
                'tests/integration/paypal_sandbox.php','tests/integration/wallet_refund_snapshot.php',
                'tests/client_paypal_web.php','tests/client_paypal_http.php','tests/client_paypal_live_webhook.php','tests/client_paypal_live_checkout.php','tests/live_checkout_preflight.php','tests/api_auth_check.php','tests/service_prices.php',
                'tests/test_wallet_available_ledger_reconciliation_v467.php'],$log);
            if (!str_contains(file_get_contents($log),'PASS authenticated client wallet') ||
                !str_contains(file_get_contents($log),'PASS simulated PayPal') ||
                !str_contains(file_get_contents($log),'PayPal sandbox fixture + MySQL PASS') ||
                !str_contains(file_get_contents($log),'PASS wallet Sandbox HTTP') ||
                !str_contains(file_get_contents($log),'PASS PayPal Live webhook contract') ||
                !str_contains(file_get_contents($log),'PASS isolated Live Checkout contract') ||
                preg_match('/Warning:|Notice:|Fatal error:/',file_get_contents($log)))
                throw new RuntimeException('Incomplete client wallet checks');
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
        } elseif ($profile==='research-db') {
            // Same synthetic database scenarios as research-history.yml, without package installation.
            runLocalTests(['tests/internal_launch.php','tests/service_inventory_v151.php','tests/test_wallet_available_ledger_reconciliation_v467.php'],$log);
            localResearchWeb($dir,8169,$web,false);
            foreach(['partial_quote','batch_partial'] as $test)
                launchLocal([getenv('PHP_BIN'),"tests/integration/$test.php"],$log);
            stopLocal($web);$web=null;
            runLocalTests(['tests/integration/service_digest.php','tests/integration/completed_reviews.php','tests/integration/digest_scale.php',
                'tests/integration/wallet_refund_snapshot.php','tests/integration/monitor_owner.php','tests/integration/partial_worker.php',
                'tests/traffic_backtest.php','tests/study.php','tests/study_focus.php','tests/research_insights.php','tests/advice_evidence.php',
                'tests/groq_seo_geo_demo.php','tests/integration/research_history.php',
                'tests/impact_integrity.php','tests/observed_impact.php','tests/impact_trends_v191.php'],$log);
            localResearchWeb($dir,8183,$web,true);
            launchLocal([getenv('PHP_BIN'),'tests/integration/internal_repeat.php'],$log);
            stopLocal($web);$web=null;
        } elseif ($profile==='answer-sample') {
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,18235,$web,true);
            putenv('DASHBOARD_ADDRESS=127.0.0.1:18235');
            launchLocal(['timeout','360s',getenv('PHP_BIN'),'tests/integration/page_factors.php','--answers-only'],$log);
        } elseif ($profile==='report-grid') {
            runLocalTests(['tests/disavow_table.php','tests/report_detail_grid.php','tests/integration/report_detail_grid.php',
                'tests/integration/research_history_grids.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            foreach(['research_history_ui','decision_lab_ui','study_versions','report_details_browser'] as $test)
                launchLocal(['timeout','900s','python3','-B',"tests/integration/$test.py"],$log);
        } elseif ($profile==='picker-grid') {
            putenv("AIVISIORY_AUDIT_DIR=$dir/picker");
            launchLocal(['php','tests/integration/upgrade_link_snapshots.php'],$log);
            launchLocal(['timeout','120s','python3','-B','tests/integration/project_comparison_store_v481.py'],$log);
            runLocalTests(['tests/test_offline_adversarial_v446.php','tests/test_safe_page_redirect_capture_v466.php',
                'tests/seo_batch_v78.php','tests/seo_history_v72.php','tests/test_integrated_crosspage_v400.php',
                'tests/test_site_graph_diagnostics_v401.php','tests/test_project_comparison_view_v481.php','tests/project_comparison_result.php','tests/integration/comparison_page_picker.php',
                'tests/integration/comparison_history_grid.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            foreach(['comparison_picker_browser','comparison_history_browser'] as $test)
                launchLocal(['timeout','240s','python3','-B',"tests/integration/$test.py"],$log);
        } elseif ($profile==='inbox-grid') {
            runLocalTests(['tests/test_project_comparison_view_v481.php','tests/integration/archive_reports.php',
                'tests/integration/comparison_history_grid.php'],$log);
            mkdir("$dir/sessions", 0700);
            mkdir("$dir/ini", 0700);
            $sessions = "$dir/sessions";
            if (strpbrk($sessions, "\r\n\"$;:") !== false) throw new RuntimeException('Unsafe session directory');
            file_put_contents("$dir/ini/sessions.ini", "session.save_path=\"$sessions\"\n");
            putenv('PHP_INI_SCAN_DIR='.(getenv('PHP_INI_SCAN_DIR') ?: '').":$dir/ini");
            putenv("AIVISIORY_AUDIT_DIR=$dir/inbox");
            putenv("AIVISIORY_RATE_SECRET=".bin2hex(random_bytes(32)));
            foreach(['closed_exports','customer_settings_report_http_v486','project_comparison_http_v483'] as $test)
                launchLocal(['timeout','180s','python3','-B',"tests/integration/$test.py"],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            foreach(['comparison_history_browser','notification_grid_browser','support_inbox_browser'] as $test)
                launchLocal(['timeout','240s','python3','-B',"tests/integration/$test.py"],$log);
        } elseif ($profile==='overlap-grid') {
            runLocalTests(['tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/feature_service_contracts.php','tests/import_factor_controls.php',
                'tests/overlap_report_budget.php','tests/integration/overlap_report_grid.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','420s','python3','-B','tests/integration/overlap_tables.py'],$log);
        } elseif ($profile==='imported-grid') {
            runLocalTests(['tests/comparison_checks.php','tests/content_gap_evidence_v292.php',
                'tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/integration/report_detail_grid.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','420s','python3','-B','tests/integration/imported_report_tables.py'],$log);
        } elseif ($profile==='mention-grid') {
            runLocalTests(['tests/mention_report_budget.php','tests/report_budget_20261113.php',
                'tests/groq_import_boundaries_20261111.php','tests/groq_workbench_adapter_20261111.php',
                'tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/integration/report_detail_grid.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','360s','python3','-B','tests/integration/ai_observation_tables.py'],$log);
        } elseif ($profile==='monitor-grid') {
            runLocalTests(['tests/test_monitoring_evaluation_v332.php','tests/integration/monitor_owner.php',
                'tests/integration/monitor_lists.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/monitor_lists_browser.py'],$log);
        } elseif ($profile==='schedule-grid') {
            runLocalTests(['tests/integration/research_history.php','tests/integration/research_history_grids.php',
                'tests/integration/schedule_grid.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8189,$web,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/schedule_grid.py'],$log);
        } elseif ($profile==='search-tabs') {
            runLocalTests(['tests/standard_google_export.php','tests/search_edit.php','tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/integration/standard_export_history.php','tests/integration/gsc_tabs.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8187,$web,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/gsc_tabs.py'],$log);
            launchLocal(['timeout','180s','python3','-B','tests/integration/search_edit_browser.py'],$log);
        } elseif ($profile==='ga-grid') {
            runLocalTests(['tests/standard_google_export.php','tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/integration/standard_export_history.php','tests/integration/ga_table.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8186,$web,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/ga_table.py'],$log);
        } elseif ($profile==='source-grid') {
            runLocalTests(['tests/linking_pages.php','tests/link_inventory.php','tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/integration/standard_export_history.php','tests/integration/link_inventory.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8184,$web,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/link_inventory.py'],$log);
        } elseif ($profile==='inventory-grid') {
            launchLocal(['node','--test','tests/workbench_csv_20261229.cjs','tests/client_file_selection.cjs',
                'tests/decline_import_identity_20261216.cjs','tests/provider_metrics_20261229.cjs'],$log);
            runLocalTests(['tests/inventory_grid.php','tests/graph_grid.php','tests/url_inventory_chain_20261106.php','tests/p0_services_20261106.php',
                'tests/report_detail_grid.php','tests/compact_service_response.php','tests/integration/inventory_grid.php',
                'tests/integration/graph_grid.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/inventory_grid.py'],$log);
            launchLocal(['timeout','240s','python3','-B','tests/integration/graph_grid.py'],$log);
        } elseif ($profile==='action-grid') {
            runLocalTests(['tests/action_plan_rows.php','tests/action_plan_rules.php','tests/report_budget_20261113.php',
                'tests/service_semantics_v278.php','tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/integration/action_plan_rows.php','tests/integration/decline_max_report_20261113.php',
                'tests/integration/decline_content_maximum_20261115.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','300s','python3','-B','tests/integration/action_plan_rows.py'],$log);
        } elseif ($profile==='link-grid') {
            runLocalTests(['tests/link_response_compact.php','tests/page_broken_link_location.php',
                'tests/report_budget_20261113.php','tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/integration/link_response_grid.php','tests/integration/report_detail_grid.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/link_response_browser.py'],$log);
        } elseif ($profile==='opportunity-grid') {
            runLocalTests(['tests/compact_service_response.php','tests/report_detail_grid.php',
                'tests/integration/report_detail_grid.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','360s','python3','-B','tests/integration/opportunity_tables.py'],$log);
        } elseif ($profile==='page-decline') {
            runLocalTests(['tests/compact_service_response.php','tests/decline_advice_grid.php','tests/decline_context_presentation.php','tests/decline_daily_decrease.php',
                'tests/decline_form_examples.php','tests/decline_visible_observations_20261117.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','360s','python3','-B','tests/integration/google_metric_tables.py'],$log);
            launchLocal(['timeout','360s','python3','-B','tests/integration/page_decline_import.py'],$log);
            launchLocal(['timeout','360s','python3','-B','tests/integration/decline_context_browser.py'],$log);
            launchLocal(['timeout','360s','python3','-B','tests/integration/decline_max_table.py'],$log);
        } elseif ($profile==='progress-grid') {
            runLocalTests(['tests/project_effectiveness_contract_v221.php','tests/project_effectiveness_v217.php',
                'tests/test_stored_factor_coverage_v326.php','tests/test_stored_factor_detail_payload_v462.php',
                'tests/test_integrated_crosspage_v400.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','240s','python3','-B','tests/integration/project_changes.py'],$log);
            launchLocal(['timeout','240s','python3','-B','tests/integration/project_progress_timing.py'],$log);
        } elseif ($profile==='operator-grid') {
            runLocalTests(['tests/platform_operations_grid.php','tests/integration/platform_operations_grid.php',
                'tests/operator_lists.php','tests/operator_query_filters_v518.php','tests/admin_locale_v490.php',
                'tests/integration/wallet_navigation.php','tests/integration/ticket_navigation.php'],$log);
            launchLocal(['php','tests/integration/login_history_http.php','--100k'],$log);
            launchLocal(['php','tests/integration/operator_query_v518.php','115','--no-write'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            foreach(['platform_operations_browser','login_grid_browser'] as $suite)
                launchLocal(['timeout','360s','python3','-B',"tests/integration/$suite.py"],$log);
            launchLocal(['timeout','180s','python3','-B','tests/integration/archive_import_ui_20261217.py','--archives-only'],$log);
        } elseif ($profile==='live-grid') {
            runLocalTests(['tests/seo_outcome_report_v187.php','tests/seo_outcome_view_v187.php','tests/impact_integrity.php',
                'tests/workspace_filters.php','tests/project_pages.php','tests/project_picker.php','tests/live_study_grid.php','tests/live_grid.php','tests/seo_reports_navigation_v186.php','tests/seo_preview_v71.php',
                'tests/integration/live_project_grids.php'],$log);
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            putenv('DASHBOARD_ADDRESS=127.0.0.1:8183');
            launchLocal(['timeout','600s','python3','-B','tests/integration/live_grid_browser.py'],$log);
            launchLocal(['timeout','360s',getenv('PHP_BIN'),'tests/integration/network_archive.php'],$log);
        } elseif ($profile==='site-browser') {
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','600s','python3','-B','tests/integration/site_tools.py'],$log);
        } elseif ($profile==='research-browser') {
            localResearchBrowser($dir,'chromium');
            localResearchWeb($dir,8183,$web,true);
            foreach(['page_daily_impact','stop_browser_20261217','lost_response','service_digest_ui','research_history_ui'] as $test)
                launchLocal(['timeout','900s','python3','-B',"tests/integration/$test.py"],$log);
        } elseif ($reportPages) {
            $mobile=$reportParts[1]==='iphone';
            $engine=$mobile?'webkit':$reportParts[1];
            localResearchBrowser($dir,$engine,$mobile);
            localResearchWeb($dir,8183,$web,true);
            launchLocal(['timeout','900s','python3','-B','tests/integration/report_layout_matrix.py'],$log);
            if (!$mobile) launchLocal(['timeout','900s','python3','-B','tests/integration/report_restart.py'],$log);
            launchLocal(['timeout','900s','python3','-B','tests/integration/report_briefs.py'],$log);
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
                'integration/dataset_comparison_20261105','history_matrix','history_mismatch_copy','history_readable_context','integration/page_history'] as $test) {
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
            // Only consume the PHP block. Later workflow steps provision separate environments.
            $block = preg_split('/\R      - /', substr($yaml, strpos($yaml, $marker)), 2)[0];
            $lines = explode("\n", trim($block));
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
                if (is_dir($proof)) {
                    // PHP rename cannot move directories across mounts (including some overlays).
                    launchLocal(['mv','-T','--no-clobber','--',$proof,"$dir/dates"],$log);
                    clearstatcache();
                    if (file_exists($proof) || !is_dir("$dir/dates")) throw new RuntimeException("Check $proof");
                }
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
    if ($status===0 && $server!==null && getenv("LOCAL_KEEP_MYSQL_DATA")!=="1") {
        try { retireLocalMysqlData($dir); }
        catch (Throwable $e) { fwrite(STDERR,"Local cleanup skipped: ".$e->getMessage()."\n"); }
    }
}
if (!$status) echo "PASS LOCAL $profile ",trim(file_get_contents("$dir/revision")),"\n";
exit($status);
