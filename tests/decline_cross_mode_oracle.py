"""Independent expected results for the four local decline profiles, no network."""
import datetime
import itertools
import json
import subprocess
from fractions import Fraction
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PHP = r"""
require 'src/Services/LocalDataProcessors.php';
while (($line = fgets(STDIN)) !== false) {
    try {
        $data = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $r = AIVisiory\Services\LocalDataProcessors::run('decline_detection', $data)['result'];
        $out = [array_map(fn($a) => [$a['date'], $a['comparison_days'], $a['change_percent']], $r['alerts']),
                $r['daily_decrease'] ?? null, $r['sustained_decline'] ?? null,
                $r['data_quality']['recommendations_suppressed'], $r['metrics']];
    } catch (InvalidArgumentException $e) {
        $out = $e->getMessage();
    }
    echo json_encode($out, JSON_THROW_ON_ERROR), PHP_EOL;
}
"""
START = datetime.date(2028, 2, 27)
METRICS = ['clicks', 'sessions', 'page_views', 'impressions']


def expected(values, dates, content, sampled, complete):
    suppress = sampled is True or complete is False
    eligible = content and sampled is False and not suppress
    alerts = []
    for i, (before, after) in enumerate(zip(values, values[1:]), 1):
        if before == 0:
            continue
        loss = 1 - Fraction(str(after)) / Fraction(str(before))
        if loss >= Fraction(1, 5):
            hundredths = int(loss * 10000 + Fraction(1, 2))
            alerts.append([dates[i].isoformat(), (dates[i]-dates[i-1]).days, -hundredths/100])
    daily = trend = None
    if eligible and len(values) >= 3 and all(x > y for x, y in zip(values, values[1:])):
        daily = dict(first=values[0], last=values[-1])
    tail = values[-5:]
    if eligible and len(tail) == 5 and tail[0] and Fraction(tail[-1], tail[0]) <= Fraction(4, 5):
        if sum(a <= b for a, b in zip(tail, tail[1:])) <= 1:
            trend = dict(method='p05-five-days-v1', start=dates[-5].isoformat(),
                         end=dates[-1].isoformat(), values=list(tail))
    return [alerts, daily, trend, suppress, dict(points_checked=len(values), alerts=len(alerts))]


def cases(content, imported):
    values_list = [[0, 0], [0, 20], [100, 81], [100, 80], [100, 0], [32, 21],
                   [9007199254740991, 7205759403792792], [9007199254740991, 7205759403792793],
                   [100, 90, 95, 85, 80], [100, 90, 95, 85, 81], [100, 90, 80, 70, 60, 110],
                   [1, 100, 90, 85, 85, 80], [100, 99, 98], list(range(365, 0, -1))]
    if not content:
        values_list += [[0.125, 0.1], [0.125, 0.10000000000000002], [1e-300, 0.0]]
    for i, values in enumerate(itertools.chain(values_list, itertools.product(range(3), repeat=5))):
        dates = [START + datetime.timedelta(days=j * (1 if content else 2)) for j in range(len(values))]
        data = dict(history=[dict(date=d.isoformat(), value=v) for d, v in zip(dates, values)])
        if content:
            data['content_context'] = dict(page_url='https://example.com/a', metric=METRICS[i % 4],
                                           unit='count', timezone='Europe/Kyiv', period='day',
                                           complete=True, source='USER_DECLARED')
        if imported:
            data['_input_origin'] = 'USER_IMPORTED'
        for sampled, complete in itertools.product([None, True, False], repeat=2):
            flags = {k:v for k,v in dict(sampled=sampled, complete=complete).items() if v is not None}
            want = ('INVALID_SOURCE_CONTEXT' if content and complete is False else
                    expected(values, dates, content, sampled, complete))
            yield data | ({'_source_context':flags} if flags else {}), want
        if content and i == 0:
            yield data | {'history':[data['history'][0], dict(date='2028-02-29', value=0)]}, 'INVALID_HISTORY'


def main():
    counts = {}
    for content, imported in itertools.product([False, True], repeat=2):
        batch = list(cases(content, imported))
        raw = ''.join(json.dumps(d) + '\n' for d, _ in batch)
        actual = subprocess.run(['php', '-r', PHP], input=raw, cwd=ROOT, check=True,
                                text=True, stdout=subprocess.PIPE).stdout.splitlines()
        for (data, want), line in zip(batch, actual, strict=True):
            if json.loads(line) != want:
                raise AssertionError((data, want, line))
        name = ('daily' if content else 'generic') + ('_import' if imported else '_supplied')
        counts[name] = len(batch)
    print(json.dumps(dict(profiles=counts, total=sum(counts.values()), mismatches=0)))


if __name__ == '__main__':
    main()
