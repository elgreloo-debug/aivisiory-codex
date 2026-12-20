<?php
declare(strict_types=1);
use AIVisiory\Security\Security;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../support/NetworkArchiveFixture.php';
require_once __DIR__.'/../support/JobHistoryFixture.php';
require_once __DIR__.'/../../src/Security.php';

if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!preg_match('/^127\.0\.0\.1:[1-9][0-9]{3,4}$/D',(string)getenv('DASHBOARD_ADDRESS'))) exit(77);
if ($argc>2||($argc===2&&$argv[1]!=='--jobs')) exit(2);
$jobs=$argc===2;
$driver=$jobs?JobHistoryFixture::class:NetworkArchiveFixture::class;
$script=$jobs?'job_history.cjs':'network_archive.cjs';
$fixture=new LargeDatasetFixture();
try {
    $driver::seed($fixture);
    session_start(Security::sessionOptions(false));
    $_SESSION=['user_id'=>$fixture->user,'tenant_id'=>$fixture->tenant,'credentials_version'=>1,
        'authenticated_at'=>time(),'last_seen_at'=>time(),'csrf'=>bin2hex(random_bytes(32))];
    $sid=session_id();
    session_write_close();
    $proc=proc_open(['node',__DIR__.'/'.$script],[STDIN,STDOUT,STDERR],$pipes,null,
        ['SID'=>$sid,'PROJECT'=>(string)$fixture->projects[0]]+getenv());
    if (!is_resource($proc)||proc_close($proc)!==0) throw new RuntimeException('ARCHIVE_BROWSER_FAILED');
} finally {
    if (isset($sid)) {
        session_id($sid);
        session_start(Security::sessionOptions(false));
        session_destroy();
    }
    $driver::cleanup($fixture);
    $fixture->cleanup();
}
