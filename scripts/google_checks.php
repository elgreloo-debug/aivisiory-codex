<?php
declare(strict_types=1);
// Both CI runners start with a disposable database migrated through 059.
if (PHP_SAPI !== 'cli' || getenv('AIVISIORY_ENV') !== 'test' || getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES') exit(77);
chdir(dirname(__DIR__));
$tests = [
    'google_local_choice',
    'google_oauth_v62','google_oauth_hardening_v86','google_metrics_v63','google_daily_integrity','google_query_integrity',
    'google_signin_v64','google_link_v65','google_unlink_v66','google_binding_race_v87',
    'google_membership_lock_v88','google_metrics_revocation_v89','google_refresh_race_v90',
    'google_refresh_rotation_v91','google_period','page_google_metrics_wiring_v189',
    'test_google_dashboard_v68','test_google_comparison_v69','native_import_v516',
    'google_response_shapes','integration/google_consent','google_local_launcher',
];
foreach ($tests as $name) {
    $upgrade = $name === 'integration/google_consent';
    $cmd = [PHP_BINARY,'-d','zend.exception_ignore_args=1','-d','display_errors=1',
        '-d','session.save_path='.session_save_path(),"tests/$name.php"];
    if ($upgrade) $cmd[] = '--upgrade';
    $child = proc_open($cmd,[['file','/dev/null','r'],['pipe','w'],['redirect',1]],$pipes);
    if (!is_resource($child)) throw new RuntimeException("Cannot run $name");
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status = proc_close($child);
    echo "$name ",$output;
    if ($status !== 0 || preg_match('/Warning:|Fatal error:|Notice:|Deprecated:|Parse error:/i',$output)
        || ($upgrade && !str_contains($output,'PASS independent sources'))) {
        throw new RuntimeException("Failed Google check $name, exit $status");
    }
}
echo 'PASS Google checks ',count($tests),PHP_EOL;
