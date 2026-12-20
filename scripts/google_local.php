<?php
declare(strict_types=1);

use AIVisiory\Google\GoogleOAuth;
use AIVisiory\Infrastructure\Db;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../src/Google/GoogleOAuth.php';
require_once __DIR__.'/../src/Db.php';

const CALLBACK = 'http://localhost:8123/aivisiory/oauth/google/callback';

function stopGoogleLocal(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

function readWebClient(string $path): array
{
    $file = realpath($path);
    $root = dirname(__DIR__).DIRECTORY_SEPARATOR;
    if (!$file || !is_file($file) || !is_readable($file)
        || strncasecmp($file, $root, strlen($root)) === 0) {
        stopGoogleLocal('Выберите локальный JSON вне репозитория.');
    }
    $data = json_decode((string)@file_get_contents($file, false, null, 0, 65537), true, 16);
    $web = $data['web'] ?? null;
    if (!is_array($web) || !is_array($web['redirect_uris'] ?? null)
        || !in_array(CALLBACK, $web['redirect_uris'], true)) {
        stopGoogleLocal('Нужен JSON Web application с адресом '.CALLBACK);
    }
    return [$web['client_id'] ?? null, $web['client_secret'] ?? null];
}

if ($argc < 2 || $argc > 3 || !in_array($argv[1], ['check', 'start', 'demo'], true)) {
    stopGoogleLocal('php scripts/google_local.php check|start|demo [client.json]');
}
$demo = $argv[1] === 'demo';
if ($demo) {
    if (!in_array(getenv('AIVISIORY_ENV'), [false, 'test'], true)
        || getenv('AIVISIORY_DSN') || !in_array(getenv('AIVISIORY_DISPOSABLE_DB'), [false, 'YES'], true)) {
        stopGoogleLocal('Демо запускается отдельно без настроек существующей базы.');
    }
    if (!isset($argv[2]) && !getenv('AIVISIORY_GOOGLE_CLIENT_ID') && !getenv('AIVISIORY_GOOGLE_CLIENT_SECRET')) {
        $home = getenv('HOME');
        if (!$home || !is_file($home.'/Downloads/aivisiory-google.json')) {
            stopGoogleLocal('Укажите путь к JSON веб-клиента или сохраните его в ~/Downloads/aivisiory-google.json.');
        }
        $argv[2] = $home.'/Downloads/aivisiory-google.json';
    }
} elseif (getenv('AIVISIORY_ENV') !== 'test' || getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES') {
    stopGoogleLocal('Только тестовая среда с отдельной одноразовой MySQL.');
}
foreach (['pdo_mysql', 'openssl', 'curl', 'mbstring'] as $ext) {
    if (!extension_loaded($ext)) stopGoogleLocal('Нужно расширение PHP '.$ext);
}
[$id, $secret] = isset($argv[2]) ? readWebClient($argv[2])
    : [getenv('AIVISIORY_GOOGLE_CLIENT_ID'), getenv('AIVISIORY_GOOGLE_CLIENT_SECRET')];
if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]+\.apps\.googleusercontent\.com$/D', $id)
    || !is_string($secret) || !preg_match('/^[!-~]{8,512}$/D', $secret)) {
    stopGoogleLocal('Проверьте Client ID и Client Secret.');
}
if (getenv('AIVISIORY_GOOGLE_REDIRECT_URI') && getenv('AIVISIORY_GOOGLE_REDIRECT_URI') !== CALLBACK) {
    stopGoogleLocal('Несовпадение адреса возврата. Требуется '.CALLBACK);
}
if ($demo) {
    $port = @stream_socket_server('tcp://127.0.0.1:8123');
    if (!$port) stopGoogleLocal('Порт 8123 занят. Новый стенд не создан.');
    fclose($port);
    require_once __DIR__.'/google_demo.php';
    try {
        [$project, $email, $password] = prepareGoogleDemo();
    } catch (Throwable) {
        stopGoogleLocal('Не удалось подготовить отдельную MySQL 8. Проверьте LOCAL_MYSQL_BASE, права и 3 ГиБ свободного места.');
    }
}
putenv('AIVISIORY_GOOGLE_CLIENT_ID='.$id);
putenv('AIVISIORY_GOOGLE_CLIENT_SECRET='.$secret);
putenv('AIVISIORY_GOOGLE_REDIRECT_URI='.CALLBACK);
try {
    GoogleOAuth::config();
    $probe = bin2hex(random_bytes(16));
    if (GoogleOAuth::decrypt(GoogleOAuth::encrypt($probe)) !== $probe) throw new RuntimeException();
} catch (Throwable) {
    stopGoogleLocal('Проверьте AIVISIORY_TOKEN_ENCRYPTION_KEY (32 байта в Base64).');
}
try {
    $db = Db::connect();
    $db->query('SELECT consent_source, scopes, project_id FROM google_connections LIMIT 0');
    $db->query('SELECT user_id FROM google_resource_bindings LIMIT 0');
    if (!$db->query("SHOW INDEX FROM google_connections WHERE Key_name='uq_google_owner_source'")->fetchColumn()) throw new RuntimeException('GOOGLE_OWNER_INDEX_REQUIRED');
    unset($db);
} catch (Throwable) {
    stopGoogleLocal('Проверьте доступ к тестовой MySQL и миграции по 062 включительно.');
}
echo "OK: локальные настройки GSC и GA4. Вход в Google ещё не проверен.\n";
if ($argv[1] === 'check') exit(0);

umask(0077);
$sessions = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aiv-google-'.bin2hex(random_bytes(16));
if (!mkdir($sessions, 0700)) stopGoogleLocal('Не удалось создать каталог сессий.');
putenv('AIVISIORY_LOCAL_GOOGLE_READ=YES');
putenv('PHP_CLI_SERVER_WORKERS');
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
// The built-in server writes request URLs (including OAuth codes) to stderr.
$command = [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0',
    '-d', 'zend.exception_ignore_args=1', '-d', 'session.save_path='.$sessions,
    '-S', '127.0.0.1:8123', '-t', 'public', 'scripts/dev_router.php'];
$server = proc_open($command, [['file',$null,'r'],['file',$null,'w'],['file',$null,'w']],
    $pipes, dirname(__DIR__), null, ['bypass_shell'=>true]);
if (!is_resource($server)) { rmdir($sessions); stopGoogleLocal('Не удалось запустить PHP.'); }
register_shutdown_function(static function () use ($server, $sessions): void {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    foreach (glob($sessions.'/sess_*') ?: [] as $file) @unlink($file);
    @rmdir($sessions);
});
usleep(350000);
if (!proc_get_status($server)['running']) stopGoogleLocal('Сервер не запущен. Проверьте порт 8123.');
echo "Откройте http://localhost:8123/aivisiory/login?lang=ru на этом компьютере.\n";
if ($demo) {
    echo "Временный вход AIVisiory $email\n";
    fwrite(STDERR, "Временный пароль $password\n");
    echo "http://localhost:8123/aivisiory/google-resources?project_id=$project&lang=ru\n";
    echo "Подключите GSC и GA4 по отдельности. Выберите ресурсы вручную. При остановке ключ будет утрачен.\n";
}
echo "Для остановки нажмите Enter или закройте терминал.\n";
fgets(STDIN);
