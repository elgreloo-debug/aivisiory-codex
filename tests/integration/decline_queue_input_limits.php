<?php
declare(strict_types=1);

require_once __DIR__.'/../support/DeclineSurfaceCases.php';
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
require_once __DIR__.'/../../src/Services/JobSupervisor.php';

use AIVisiory\ServiceWorkbench\{JobBridge, Store};
use AIVisiory\Services\{JobSupervisor, OfflineJobResultStore};

$fixture = new LargeDatasetFixture();
$db = $fixture->db;
$project = $fixture->projects[0];
$user = $fixture->user;
$tenant = $fixture->tenant;
$checks = 0;
$check = static function (bool $condition, string $reason) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException($reason);
    }
    $checks++;
};
$jobs = $db->prepare('SELECT COUNT(*) FROM offline_analysis_jobs WHERE user_id=? AND project_id=?');

try {
    $empty = Store::save($db, $tenant, $user, $project, 'decline_detection', [], bin2hex(random_bytes(16)), 'en');
    $unmeasured = Store::get($db, $tenant, $user, $project, $empty['report_id']);
    $check($unmeasured['result']['status'] === 'NEEDS_DATA' && $unmeasured['result']['metrics'] === [], 'Empty report has no measurements');
    $jobs->execute([$user, $project]);
    $before = (int) $jobs->fetchColumn();
    try {
        JobBridge::prepare($db, $tenant, $user, $project, $empty['report_id'], [], 'en');
        throw new LogicException('Unmeasured report prepared');
    } catch (DomainException $error) {
        $check($error->getMessage() === 'REPORT_HAS_NO_ANALYSIS', 'Empty report cannot be prepared');
    }
    $jobs->execute([$user, $project]);
    $check((int) $jobs->fetchColumn() === $before && !$db->inTransaction(), 'Empty report created no job');
    $check(OfflineJobResultStore::read($db, $user, $project, 'report-'.$empty['report_id']) === null, 'Empty report has no worker result');

    foreach ([false, true] as $daily) {
        $data = ['history' => [
            ['date' => '2026-01-01', 'value' => 100],
            ['date' => '2026-01-02', 'value' => 80],
        ]];
        if ($daily) {
            $data['content_context'] = [
                'page_url' => 'https://example.com/article', 'metric' => 'clicks',
                'unit' => 'count', 'timezone' => 'UTC', 'period' => 'day',
                'complete' => true, 'source' => 'USER_DECLARED',
            ];
        }

        // The source context and filters contribute the first two array levels.
        $filters = ['label' => 'test'];
        for ($level = 2; $level < 16; $level++) {
            $filters = ['group' => $filters];
        }
        $data['_source_context'] = ['filters' => $filters];
        $saved = Store::save($db, $tenant, $user, $project, 'decline_detection', $data, bin2hex(random_bytes(16)), 'en');
        $source = Store::get($db, $tenant, $user, $project, $saved['report_id']);
        $prepare = static fn(array $input) => JobBridge::prepare($db, $tenant, $user, $project, $saved['report_id'], $input);

        $tooDeep = $data;
        $tooDeep['_source_context']['filters'] = ['group' => $filters];
        $tooLarge = $data;
        $tooLarge['_source_context']['filters']['label'] = '';
        $overhead = strlen(json_encode($tooLarge, JSON_THROW_ON_ERROR));
        $tooLarge['_source_context']['filters']['label'] = str_repeat('x', 1048577 - $overhead);
        $check(strlen(json_encode($tooLarge, JSON_THROW_ON_ERROR)) === 1048577, 'size fixture');
        $tooManyPoints = $data;
        $day = new DateTimeImmutable('2024-01-01', new DateTimeZone('UTC'));
        $tooManyPoints['history'] = [];
        for ($i = 0; $i < 366; $i++) {
            $tooManyPoints['history'][] = ['date' => $day->format('Y-m-d'), 'value' => 100];
            $day = $day->modify('+1 day');
        }
        $jobs->execute([$user, $project]);
        $before = (int) $jobs->fetchColumn();
        foreach ([[$tooDeep, 'INPUT_DEPTH'], [$tooLarge, 'INPUT_TOO_LARGE']] as [$invalid, $expected]) {
            try {
                $prepare($invalid);
                throw new LogicException('Invalid input prepared');
            } catch (InvalidArgumentException $error) {
                $check($error->getMessage() === $expected, 'Expected '.$expected);
            }
            $jobs->execute([$user, $project]);
            $check((int) $jobs->fetchColumn() === $before && !$db->inTransaction(), 'Rejection must leave queue unchanged');
        }

        try {
            $prepare($tooManyPoints);
            throw new LogicException('Out-of-range history prepared');
        } catch (DomainException $error) {
            $check($error->getMessage() === 'REPORT_INPUT_MISMATCH', 'Row overflow cannot reuse a valid report');
        }
        $jobs->execute([$user, $project]);
        $check((int) $jobs->fetchColumn() === $before && !$db->inTransaction(), 'Row overflow leaves queue unchanged');

        if ($daily) {
            foreach (declineInvalidDailyFields($data) as $label => [$invalid]) {
                try {
                    $prepare($invalid);
                    throw new LogicException('Invalid daily context prepared');
                } catch (DomainException $error) {
                    $check($error->getMessage() === 'REPORT_INPUT_MISMATCH', 'Changed daily field '.$label);
                }
                $jobs->execute([$user, $project]);
                $check((int) $jobs->fetchColumn() === $before && !$db->inTransaction(), 'No queued job for '.$label);
            }
        }

        $job = $prepare($data);
        $repeat = $prepare($data);
        $check($job['job_id'] === $repeat['job_id'], 'Preparation is repeatable');
        $jobs->execute([$user, $project]);
        $check((int) $jobs->fetchColumn() === $before + 1, 'Only one job');
        $run = JobSupervisor::run($db, $user, $project, $job['job_id'], 8);
        $check($run['status'] === 'SUCCEEDED' && $run['stop_confirmed'], 'Worker accepts permitted depth');
        $result = OfflineJobResultStore::read($db, $user, $project, $job['job_id']);
        $check($result['metrics']['alerts'] === 1 && $result['detail']['alerts'][0]['change_percent'] == -20, 'Expected report');
        $check(Store::get($db, $tenant, $user, $project, $saved['report_id']) === $source, 'Source report unchanged');

        $zero = $data;
        $zero['history'][0]['value'] = 0;
        $zero['history'][1]['value'] = 0;
        $zero['_input_origin'] = 'USER_IMPORTED';
        $zeroSaved = Store::save($db, $tenant, $user, $project, 'decline_detection', $zero, bin2hex(random_bytes(16)), 'en');
        $zeroJob = JobBridge::prepare($db, $tenant, $user, $project, $zeroSaved['report_id'], $zero, 'en');
        $check(JobBridge::prepare($db, $tenant, $user, $project, $zeroSaved['report_id'], $zero, 'en') === $zeroJob, 'Zero input replay returns the same job');
        $run = JobSupervisor::run($db, $user, $project, $zeroJob['job_id'], 8);
        $check($run['status'] === 'SUCCEEDED' && $run['stop_confirmed'], 'Worker accepts measured zero');
        $check(($run['billing']['decision'] ?? null) === 'NO_BILLING_LINK', 'Zero input is unlinked');
        $zeroResult = OfflineJobResultStore::read($db, $user, $project, $zeroJob['job_id']);
        $check(($zeroResult['metrics']['points_checked'] ?? null) === 2 && ($zeroResult['metrics']['alerts'] ?? null) === 0, 'Measured zero result is durable');
        $check($zeroResult['source'] === 'USER_IMPORTED' && $zeroResult['recommendations'] === [], 'Zero result preserves source and no advice');

    }
    echo json_encode(['status' => 'PASS', 'checks' => $checks, 'profiles' => 2], JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    foreach (['offline_analysis_job_results', 'offline_analysis_job_inputs', 'offline_analysis_job_large_inputs', 'offline_analysis_jobs', 'service_runs'] as $table) {
        $db->prepare('DELETE FROM '.$table.' WHERE project_id=? AND user_id=?')->execute([$project, $user]);
    }
    $fixture->cleanup();
}
