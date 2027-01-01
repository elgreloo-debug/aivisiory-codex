<?php
declare(strict_types=1);
// Run from the checkout being measured. No database or network access.
require_once 'src/ServiceWorkbench/Executor.php';
require_once 'src/ServiceWorkbench/DatasetComparisonStore.php';
use AIVisiory\ServiceWorkbench\{Executor, DatasetComparison as Comparison, ReportComparison};

function checkHistory(bool $ok, string $case): void {
    if (!$ok) throw new RuntimeException($case);
}

function subsets(array $keys): array {
    $sets = [[]];
    foreach ($keys as $key) {
        foreach ($sets as $set) $sets[] = [...$set, $key];
    }
    return $sets;
}

function expectedMetrics(array $rows, bool $ga): array {
    $sum = static fn(string $key) => array_sum(array_column($rows, $key));
    if ($ga) return [
        'sessions'=>$sum('sessions'), 'converted_sessions'=>$sum('converted_sessions'),
        'conversions'=>$sum('conversions'), 'revenue_cents'=>$sum('revenue_cents'),
        'conversion_rate'=>$sum('converted_sessions') / $sum('sessions')
    ];
    $weight = 0;
    foreach ($rows as $row) $weight += $row['position'] * $row['impressions'];
    return ['clicks'=>$sum('clicks'), 'impressions'=>$sum('impressions'),
        'ctr'=>$sum('clicks') / $sum('impressions'), 'position'=>$weight / $sum('impressions')];
}

$fixtures = json_decode(file_get_contents('tests/fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR);
$options = ['query'=>['tea','coffee'], 'url'=>['https://example.org/a','https://example.org/b'],
    'device'=>['mobile','desktop'], 'country'=>['US','UA'], 'channel'=>['Organic Search','Direct']];
$digest = hash_init('sha256');
$pairs = $refusals = 0;
foreach (['gsc','gsc_queries','ga4'] as $service) {
    $ga = $service === 'ga4';
    $keys = $ga ? ['url','channel'] : ['query','url','device','country'];
    $sets = subsets($keys);
    $data = $fixtures[$ga ? 'ga4' : 'gsc'];
    $reports = [];
    foreach (['baseline','current'] as $offset=>$side) {
        $data[$side]['rows'] = [];
        foreach ($sets as $index=>$variant) {
            $row = ['date'=>$data[$side]['start']];
            foreach ($keys as $key) $row[$key] = $options[$key][(int)in_array($key,$variant,true)];
            $n = $index + 1 + $offset;
            $data[$side]['rows'][] = $row + ($ga
                ? ['sessions'=>20+$n, 'converted_sessions'=>$n, 'conversions'=>$n*0.125, 'revenue_cents'=>107*$n-300]
                : ['clicks'=>$n, 'impressions'=>100+$n, 'position'=>4+$n]);
        }
        $reports[] = Executor::run($service,$data[$side],7) + ['id'=>$offset+1];
    }
    [$a,$b] = $reports;
    foreach (array_slice($sets,1) as $dims) foreach ($sets as $selected) {
        $filters = [];
        foreach ($selected as $key) $filters[$key] = $options[$key][1];
        $r = Comparison::compare($a,$b,$dims,$filters);
        ksort($filters);
        $case = json_encode([$service,$dims,$filters],JSON_THROW_ON_ERROR);
        $count = 2 ** count(array_diff($dims,$selected));
        checkHistory($r['status']==='COMPARABLE' && $r['dimensions']===$dims && $r['filters']===$filters
            && $r['total_groups']===$count && count($r['groups'])===$count,$case);
        // Filters retain the original country spelling. Group keys use canonical lower case.
        if (isset($filters['country'])) $filters['country']=strtolower($filters['country']);
        $seen = [];
        foreach ($r['groups'] as $group) {
            $labels = $group['dimensions'];
            $key = serialize($labels);
            checkHistory(array_keys($labels)===$dims && !isset($seen[$key]) && !array_diff_assoc(array_intersect_key($labels,$filters),$filters),$case);
            $seen[$key] = true;
            foreach (['baseline','current'] as $side) {
                $rows = array_filter($data[$side]['rows'],static function($row)use($labels,$filters){
                    if(isset($row['country']))$row['country']=strtolower($row['country']);
                    return !array_diff_assoc($labels+$filters,$row);
                });
                checkHistory((bool)$rows,$case);
                foreach (expectedMetrics($rows,$ga) as $metric=>$value) {
                    $actual = $group[$side][$metric] ?? null;
                    checkHistory(is_numeric($actual) && abs($actual-$value)<1e-12,"$case $side $metric");
                }
            }
        }
        hash_update($digest,$case.json_encode($r['groups'],JSON_THROW_ON_ERROR));
        $pairs++;
    }
    $reject = static function(array $bad,string $reason) use ($service,$keys,$a,$digest,&$refusals): void {
        $r = Comparison::compare($a,$bad,$keys);
        $agg = $r['aggregate_comparison'];
        $reasons = [$r['reason'],$agg['reason']??null,...array_column($agg['not_measured'],'reason')];
        checkHistory($r['status']==='INCOMPARABLE' && $r['groups']===[] && in_array($reason,$reasons,true),"$service $reason");
        if ($reason==='IDENTITY_MISMATCH') checkHistory($agg['mismatched_fields']===['version'],$reason);
        if (in_array($reason,[$agg['reason']??null,...array_column($agg['not_measured'],'reason')],true)) {
            $labels = array_map(static fn($lang)=>ReportComparison::reasonText($reason,$lang),['en','ru','ua']);
            checkHistory(!in_array($reason,$labels,true) && !in_array('',$labels,true) && count(array_unique($labels))===3,$reason);
        }
        hash_update($digest,json_encode([$service,$reasons],JSON_THROW_ON_ERROR));
        $refusals++;
    };
    $bad=$b; $bad['version']='other'; $reject($bad,'IDENTITY_MISMATCH');
    $bad=$b; unset($bad['metric_provenance']); $reject($bad,'MISSING_METRIC_PROVENANCE');
    $bad=$b; array_pop($bad['detail']['rows']); $reject($bad,'INCOMPLETE_OR_INVALID_SAVED_DATASET');
    $bad=$b; $bad['detail']['method']='other'; $reject($bad,'DATASET_METHOD_MISMATCH');
    foreach (['timezone'=>'UTC','sampled'=>true,'complete'=>false] as $key=>$value) {
        $bad=$b;
        foreach ($bad['metric_provenance'] as &$metric) $metric['sample_scope']['source_context'][$key]=$value;
        unset($metric);
        $reject($bad,$key==='timezone'?'SAMPLE_SCOPE_MISMATCH':'SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED');
    }
    if ($ga) {
        $bad=$b; $bad['metric_provenance']['revenue_cents']['currency']='EUR';
        $reject($bad,'CURRENCY_MISMATCH_OR_UNKNOWN');
    }
}
checkHistory($pairs===492 && $refusals===22,'matrix coverage');
echo "PASS history pairs=$pairs refusals=$refusals sha256=",hash_final($digest),"\n";
