<?php
declare(strict_types=1);
// Offline registry and translation integrity; no database or provider calls.
if (PHP_SAPI !== 'cli') exit(77);
$root = dirname(__DIR__);
function integrityCheck(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$read = static fn(string $path): array => json_decode(file_get_contents($root.'/'.$path), true, 64, JSON_THROW_ON_ERROR);
$catalog = $read('config/services.json');
$fixtures = $read('tests/fixtures/service_inputs_v276.json')['inputs'];
integrityCheck(count($catalog) === 35, 'Expected 35 main services');
$ids = [];
foreach ($catalog as $main) {
    foreach (array_merge([$main], $main['features'] ?? []) as $entry) {
        $id = $entry['id'] ?? '';
        integrityCheck(is_string($id) && preg_match('/^[a-z][a-z0-9_]*$/D', $id) === 1 && !isset($ids[$id]), 'Invalid or duplicate service ID');
        $ids[$id] = true;
        foreach (['en','ru','uk'] as $lang) {
            $title = $entry['title_'.$lang] ?? null;
            integrityCheck(is_string($title) && preg_match('//u', $title) === 1 && trim($title) !== '', "$id missing title $lang");
        }
    }
}
integrityCheck(count($ids) === 39, 'Expected 39 total tools');
integrityCheck(!array_diff_key($ids, $fixtures) && !array_diff_key($fixtures, $ids), 'Fixture registry mismatch');
$expected = null;
foreach (['en','ru','uk'] as $lang) {
    $dict = require $root.'/src/Locale/'.$lang.'.php';
    integrityCheck(is_array($dict) && count($dict)>0, "Empty dictionary $lang");
    $keys = array_keys($dict);
    sort($keys, SORT_STRING);
    $expected ??= $keys;
    integrityCheck($keys === $expected, "Dictionary key mismatch $lang");
    foreach ($dict as $key => $value) {
        integrityCheck(is_string($value) && trim($value) !== '' && preg_match('//u', $value) === 1, "Invalid translation $lang:$key");
    }
}
require_once $root.'/src/ServiceWorkbench/Catalog.php';
require_once $root.'/src/Locale/Translator.php';
$actual = \AIVisiory\ServiceWorkbench\Catalog::all();
integrityCheck(!array_diff_key($actual,$ids) && !array_diff_key($ids,$actual), 'Runtime catalog mismatch');
foreach ($actual as $id => $entry) {
    foreach (['en'=>'en','ru'=>'ru','ua'=>'uk','uk'=>'uk'] as $locale=>$suffix) {
        integrityCheck(\AIVisiory\ServiceWorkbench\Catalog::title($id,$locale,$actual)===$entry['title_'.$suffix], "Runtime title mismatch $id:$locale");
    }
}
foreach (['/'=>'en','/ru'=>'ru','/ua'=>'uk','/ua/features'=>'uk'] as $path=>$locale) {
    integrityCheck(\AIVisiory\Locale\Translator::fromPath($path)===$locale, "Locale route mismatch $path");
}
echo "PASS 35 main services, 39 tools, 117 titles, fixture parity and core dictionaries\n";
