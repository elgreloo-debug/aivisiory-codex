<?php
declare(strict_types=1);
// Локальный прогон кнопок запуска. Только новая тестовая база и loopback.
if (PHP_SAPI !== 'cli') exit(77);
require_once __DIR__.'/disposable_mysql.php';
chdir(dirname(__DIR__));
umask(0077);
$engine=$argv[1]??'';
if (!in_array($engine,['chromium','firefox','webkit'],true)) exit(64);
if ($engine==='chromium' && !is_executable(getenv('CHROME_BIN')?:'')) {
    throw new RuntimeException('Set CHROME_BIN');
}
foreach (array_keys(getenv()) as $key) {
    if (str_starts_with($key,'AIVISIORY_') || in_array($key,['GH_TOKEN','GITHUB_TOKEN'],true)) putenv($key);
}
$dir=rtrim(sys_get_temp_dir(),'/').'/aiv-ci-'.bin2hex(random_bytes(6));
if (!mkdir($dir,0700) || !mkdir("$dir/sessions",0700)) exit(1);
echo "LOCAL catalog-repeat-$engine PHP ",PHP_VERSION," logs $dir\n";
$server=$web=null;
try {
    putenv('LOCAL_MYSQL_TRANSPORT=loopback');
    putenv("UI_ENGINE=$engine");
    putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
    putenv('AIVISIORY_RATE_SECRET='.bin2hex(random_bytes(32)));
    disposableMysql($dir,$server);
    $probe=stream_socket_server('tcp://127.0.0.1:0');
    if (!$probe) throw new RuntimeException('Loopback unavailable');
    $address=stream_socket_get_name($probe,false);
    fclose($probe);
    putenv('PUBLIC_TEST_PORT='.explode(':',$address)[1]);
    putenv('PHP_BIN='.PHP_BINARY);
    putenv("REPEAT_SESSION_DIR=$dir/sessions");
    $web=launchLocal([PHP_BINARY,'-d',"session.save_path=$dir/sessions",'-S',$address,'-t','public','scripts/dev_router.php'],"$dir/http.log",true);
    for ($i=0; $i<50 && proc_get_status($web)['running']; $i++) {
        usleep(100000);
        $socket=@stream_socket_client("tcp://$address",$errno,$error,0.2);
        if ($socket) { fclose($socket); break; }
    }
    if (!proc_get_status($web)['running'] || $i===50) throw new RuntimeException('Unable to start HTTP');
    $log="$dir/tests.log";
    launchLocal(['timeout','2400s','python3','-B','tests/integration/catalog_repeat_ui.py'],$log);
    if (preg_match('/(?:Warning|Notice|Fatal error|Deprecated|Parse error):/i',file_get_contents("$dir/http.log").file_get_contents($log)))
        throw new RuntimeException('PHP diagnostics');
    $rows=file($log,FILE_IGNORE_NEW_LINES);
    $expected=[];
    $services=json_decode(file_get_contents('config/services.json'),true,512,JSON_THROW_ON_ERROR);
    foreach (['ru','ua','en'] as $lang) foreach ([360,1366] as $width) foreach ($services as $service)
        $expected[]="PASS $engine $lang $width ".$service['id'].' 201 201 200';
    if (count(array_unique($expected))!==210 || array_values(preg_grep('/^PASS /',$rows))!==$expected)
        throw new RuntimeException('Incomplete repeat checks');
} finally {
    stopLocal($web);
    stopLocal($server);
    if ($server!==null && is_dir("$dir/data")) retireLocalMysqlData($dir);
}
echo "PASS $engine 210 started, repeated and reopened\n";
