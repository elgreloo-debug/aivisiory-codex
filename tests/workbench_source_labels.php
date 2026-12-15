<?php
declare(strict_types=1);

require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';

use AIVisiory\ServiceWorkbench\{Executor, View};

$fixture = json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'), true, 32, JSON_THROW_ON_ERROR);
$input = $fixture['inputs']['gsc'] + ['_input_origin' => 'USER_IMPORTED'];
$report = Executor::run('gsc', $input, 7);
$report['checks'][] = [
    'factor_id' => 'K03',
    'status' => 'OBSERVED',
    'source' => 'USER_IMPORTED_DATA',
    'observed_at' => '2026-10-26T10:00:00Z',
];
$saved = ['id' => 1, 'created_at' => '2026-10-26 10:00:00', 'result' => $report];
$before = serialize($saved);

foreach (['en' => 'Imported data', 'ru' => 'Импортированные данные', 'ua' => 'Імпортовані дані'] as $lang => $label) {
    $html = View::render($saved, $lang);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><main>'.$html.'</main>', LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    foreach (['//main/p[2]', '//main//dd/small', '//article[@class="evidence-item"]/p[@class="muted"]'] as $area) {
        $nodes = $xpath->query($area);
        if ($nodes->length === 0) {
            throw new RuntimeException("Missing $area in $lang");
        }
        foreach ($nodes as $node) {
            if (!str_contains($node->textContent, $label) || str_contains($node->textContent, 'USER_IMPORTED')) {
                throw new RuntimeException("Missing localized source in $area in $lang");
            }
        }
    }
    if (serialize($saved) !== $before) {
        throw new RuntimeException("Rendering changed evidence in $lang");
    }
    echo "PASS $lang: report, metrics and evidence source labels; saved evidence unchanged\n";
}
