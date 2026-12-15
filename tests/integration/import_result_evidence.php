<?php
declare(strict_types=1);

require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
require_once __DIR__.'/../../src/ServiceWorkbench/BatchImport.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Csv.php';

use AIVisiory\ServiceWorkbench\{BatchImport, Csv, Pdf, Store, View};

$fixture = new LargeDatasetFixture();
$db = $fixture->db;
$tenant = $fixture->tenant;
$user = $fixture->user;
$project = $fixture->projects[0];
$period = ['start' => '2026-10-01', 'end' => '2026-10-02'];
$sessions = [];
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
};

try {
    foreach (['en', 'ru', 'ua'] as $lang) {
        foreach (['gsc', 'ga4'] as $service) {
            $gsc = $service === 'gsc';
            $metadata = $period + ($gsc ? [] : ['currency' => 'USD']);
            $row = ['date' => $period['start'], 'url' => 'https://example.org/guide'] + ($gsc
                ? ['query' => 'guide', 'clicks' => 1, 'impressions' => 10, 'position' => 4]
                : ['channel' => 'organic', 'sessions' => 10, 'converted_sessions' => 1, 'conversions' => 3, 'revenue_cents' => 123, 'currency' => 'USD']);
            $second = ['date' => $period['end']] + ($gsc
                ? ['clicks' => 0, 'impressions' => 30, 'position' => 8]
                : ['sessions' => 30, 'converted_sessions' => 0, 'conversions' => 2, 'revenue_cents' => -23]) + $row;
            $factorId = $gsc ? 'K03' : 'H25';
            $metric = $gsc ? 'ctr' : 'conversion_rate';
            $field = $gsc ? 'ctr' : 'session_conversion_rate';

            foreach (['weighted', 'zero', 'missing'] as $case) {
                $rows = [$row, $second];
                $expected = 0.025;
                if ($case === 'zero') {
                    $rows[0][$gsc ? 'clicks' : 'converted_sessions'] = 0;
                    $expected = 0.0;
                } elseif ($case === 'missing') {
                    if ($gsc) {
                        $rows = [array_replace($row, ['clicks' => 0, 'impressions' => 0, 'position' => null])];
                    } else {
                        unset($rows[1]['converted_sessions']);
                    }
                    $expected = null;
                }

                $label = "$lang/$service/$case";
                $key = bin2hex(random_bytes(16));
                $saved = Store::save($db, $tenant, $user, $project, $service, $metadata + ['rows' => $rows], $key, $lang);
                $id = $saved['report_id'];
                $report = Store::get($db, $tenant, $user, $project, $id);
                $result = $report['result'];
                $factor = $result['detail']['dataset_factor_observations'][$factorId];
                $check($factor['status'] === ($expected === null ? 'NOT_MEASURED' : 'OBSERVED'), "$label factor status");
                $check(array_key_exists($field, $factor['evidence']) &&
                    ($expected === null ? $factor['evidence'][$field] === null : (float)$factor['evidence'][$field] === $expected), "$label factor value");
                $check($factor['source'] === 'USER_IMPORTED_DATA' && trim($factor['recommendation']['text']) !== '', "$label source and recommendation");
                $check(str_contains(View::render($report, $lang), $factorId) &&
                    str_contains(PdfUnicodeText::extract(Pdf::render($report, $lang)), $factorId), "$label standard report exports factor");
                $replay = Store::save($db, $tenant, $user, $project, $service, $metadata + ['rows' => $rows], $key, $lang);
                $check($replay['replayed'] && $replay['report_id'] === $id, "$label report replay");

                $batch = BatchImport::create($db, $tenant, $user, $project, $service, $metadata, bin2hex(random_bytes(16)), $lang);
                $sessions[$batch['id']] = false;
                BatchImport::append($db, $tenant, $user, $project, $batch['id'], 0, ['rows' => $rows]);
                $batch = BatchImport::finish($db, $tenant, $user, $project, $batch['id'], count($rows), 1);
                $sessions[$batch['id']] = true;
                $batchReport = Store::get($db, $tenant, $user, $project, $batch['report_id']);
                $batchResult = $batchReport['result'];
                $check(array_key_exists($metric, $batchResult['metrics']) &&
                    ($expected === null ? $batchResult['metrics'][$metric] === null : (float)$batchResult['metrics'][$metric] === $expected), "$label batch metric");
                $evidence = $batchResult['detail']['imported_metric_evidence'];
                $check(count($evidence) === ($expected === null ? 0 : 1) && $batchResult['checks'] === [], "$label bounded batch evidence");
                if ($expected !== null) {
                    $nextStep = $evidence[0]['recommended_next_step'];
                    $check($evidence[0]['certified_factor'] === false && trim($nextStep) !== '', "$label batch guidance only");
                    $fragment = explode(' ', $nextStep, 4);
                    $prefix = implode(' ', array_slice($fragment, 0, 3));
                    $check(str_contains(View::render($batchReport, $lang), $prefix), "$label batch guidance visible in cabinet");
                    $check(str_contains(Csv::render($batchReport), $prefix), "$label batch guidance preserved in CSV");
                    $pdf = preg_replace('/\s+/u', ' ', PdfUnicodeText::extract(Pdf::render($batchReport, $lang)));
                    $check(str_contains($pdf, $prefix), "$label batch guidance visible in PDF");
                }
                $replay = BatchImport::finish($db, $tenant, $user, $project, $batch['id'], count($rows), 1);
                $check($replay['replayed'] && $replay['report_id'] === $batch['report_id'], "$label batch replay");
            }
        }
    }
    $check(Store::page($db, $tenant, $user, $project)['total'] === 36, 'history contains all unique reports');
    echo json_encode(['status' => 'PASS', 'checks' => $checks, 'reports' => 36, 'locales' => ['en', 'ru', 'ua']], JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    foreach ($sessions as $id => $completed) {
        if ($completed) {
            BatchImport::deleteCompleted($db, $tenant, $user, $project, $id);
        } else {
            BatchImport::cancel($db, $tenant, $user, $project, $id);
        }
    }
    $db->prepare('DELETE FROM service_import_sessions WHERE project_id=?')->execute([$project]);
    $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$project]);
    $fixture->cleanup();
}
