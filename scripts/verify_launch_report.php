<?php
declare(strict_types=1);
// Offline equivalent of .github/workflows/launch-report.yml for a clean checkout.
// Uses the existing repository KPI calculator. No token, fetch or status upload.
if (PHP_SAPI !== 'cli') exit(77);
chdir(dirname(__DIR__));

function launchCheck(array $command, $input = null): string
{
    if ($input !== null && !rewind($input)) {
        throw new RuntimeException('Cannot rewind verification input');
    }
    $process = proc_open($command, [
        $input ?? ['file', '/dev/null', 'r'],
        ['pipe', 'w'],
        STDERR,
    ], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start verification');
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0 || $output === false) {
        throw new RuntimeException('Failed command ' . implode(' ', $command));
    }
    return $output;
}

function launchInput(string $data)
{
    $stream = tmpfile();
    if (!$stream || fwrite($stream, $data) !== strlen($data) || !rewind($stream)) {
        throw new RuntimeException('Cannot prepare verification input');
    }
    return $stream;
}

try {
    $head = trim(launchCheck(['git','rev-parse','HEAD']));
    $clean = static function () use ($head): void {
        if (launchCheck(['git','status','--porcelain']) !== ''
            || trim(launchCheck(['git','rev-parse','HEAD'])) !== $head) {
            throw new RuntimeException('Use a clean checkout of the target commit');
        }
    };
    $clean();
    $report = 'docs/LAUNCH_REPORT_RU.md';
    $pattern = '~github\.com/elgreloo-debug/aivisiory-codex/blob/([a-f0-9]{40})/docs/LAUNCH_REPORT_RU\.md~';
    if (preg_match_all($pattern, file_get_contents($report), $matches) !== 1) {
        throw new RuntimeException('Expected one previous report SHA');
    }
    $base = $matches[1][0];
    echo "LOCAL PHP ", PHP_VERSION, " HEAD $head previous $base\n";
    $previous = launchInput(launchCheck(['git','show',"$base:$report"]));
    echo launchCheck(['php','scripts/check_staged_acceptance.php',$base]);
    $kpi = launchInput(launchCheck(['python3','scripts/acceptance_kpi.py']));
    echo launchCheck(['php','tests/launch_report_consistency.php',stream_get_meta_data($previous)['uri']], $kpi);
    if (launchCheck(['php','scripts/open_criteria.php'], $kpi) !== file_get_contents('docs/OPEN_CRITERIA_RU.md')) {
        throw new RuntimeException('Stale priority list. Regenerate with php scripts/open_criteria.php using the KPI JSON.');
    }
    $matrix = launchCheck(['php','scripts/service_acceptance_matrix.php'], $kpi);
    if ($matrix !== file_get_contents('docs/SERVICE_ACCEPTANCE_RU.md')) {
        throw new RuntimeException('Service matrix differs from the checked-in report');
    }
    $clean();
    echo "PASS LOCAL service matrix and launch report for $head\n";
} catch (Throwable $error) {
    fwrite(STDERR, "FAIL LOCAL " . $error->getMessage() . "\n");
    exit(1);
}
