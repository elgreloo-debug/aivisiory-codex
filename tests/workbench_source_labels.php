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

$expectations = [
    'en' => ['Supplied data not independently verified', 'Saved record subject to original source limitations', 'Source period not supplied', 'Not measured'],
    'ru' => ['Предоставленные данные не проверены независимо', 'Сохранённая запись с ограничениями исходного источника', 'Период источника не предоставлен', 'Не измерено'],
    'ua' => ['Надані дані не перевірено незалежно', 'Збережений запис з обмеженнями початкового джерела', 'Період джерела не надано', 'Не виміряно'],
];
$codes = ['USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED', 'SERVER_RECORD_WITH_ORIGINAL_SOURCE_LIMITS', 'SOURCE_PERIOD_NOT_PROVIDED', 'NOT_MEASURED'];
foreach ($expectations as $lang => $labels) {
    foreach ($codes as $index => $code) {
        $candidate = $saved;
        $candidate['result']['metric_provenance']['clicks']['reliability'] = $code;
        if ($code === 'NOT_MEASURED') {
            $candidate['result']['metric_provenance']['clicks']['value'] = null;
        }
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8"><main>'.View::render($candidate, $lang).'</main>', LIBXML_NOERROR | LIBXML_NOWARNING);
        $metric = (new DOMXPath($doc))->query('//main//dd/small')->item(0)?->textContent ?? '';
        if (!str_ends_with($metric, $labels[$index]) || str_contains($metric, $code)) {
            throw new RuntimeException("Wrong reliability label for $code in $lang");
        }
    }
    echo "PASS $lang: all four canonical metric reliability labels\n";
}

$billingExpectations = [
    'en' => ['A verified fixed price exists', 'Paid dispatch is disabled', 'Paid dispatch is disabled'],
    'ru' => ['Есть подтверждённая фиксированная цена', 'нет подтверждённой цены', 'Платный запуск отключён'],
    'ua' => ['Є підтверджена фіксована ціна', 'немає підтвердженої ціни', 'Платний запуск вимкнено'],
];
$billingStates = ['QUOTE_REQUIRED', 'DISABLED_UNPRICED', 'BILLING_CONFIGURATION_BLOCKED'];
foreach ($billingExpectations as $lang => $labels) {
    foreach ($billingStates as $index => $state) {
        $candidate = $saved;
        $candidate['result']['billing']['state'] = $state;
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8"><main>'.View::render($candidate, $lang).'</main>', LIBXML_NOERROR | LIBXML_NOWARNING);
        $message = (new DOMXPath($doc))->query('//p[@class="billing-state" and @role="status"]')->item(0)?->textContent ?? '';
        if (!str_contains($message, $labels[$index]) || str_contains($message, $state)) {
            throw new RuntimeException("Wrong billing explanation for $state in $lang");
        }
    }
    echo "PASS $lang: explanations for all three local billing states\n";
}
