<?php
declare(strict_types=1);
$script=__DIR__.'/../scripts/runtime_preflight_v154.php';
$command=escapeshellarg(PHP_BINARY).' '.escapeshellarg($script);
exec($command,$lines,$status);
$r=json_decode(implode("\n",$lines),true);
if(!is_array($r)||!isset($r['extensions'],$r['ready_for_offline_html_tests'],$r['ready_for_full_integration']))throw new RuntimeException('PREFLIGHT_SCHEMA_FAILED');
if($r['ready_for_offline_html_tests']!==($r['extensions']['dom']&&$r['extensions']['mbstring']))throw new RuntimeException('PREFLIGHT_HTML_GATE_FAILED');
if($status!==($r['ready_for_offline_html_tests']?0:77))throw new RuntimeException('PREFLIGHT_EXIT_CODE_FAILED');
if($r['live_api_tests_performed']!==false)throw new RuntimeException('LIVE_API_MISREPRESENTED');
echo "PASS: runtime preflight correctly reports capabilities and exit status\n";
