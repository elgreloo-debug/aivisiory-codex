"""Independent Fraction oracle for canonical numbers returned by the PHP probe.
No production arithmetic imported; no DB, provider, or persistent writes.
This selected boundary sample is not exhaustive service acceptance.
"""
import json
import math
from decimal import Decimal
from fractions import Fraction
from pathlib import Path
import subprocess

root = Path(__file__).resolve().parents[1]
cases = []

def add(branch, previous, current):
    cases.append({'id': f'{branch}-{len(cases)}', 'branch': branch,
                  'previous': previous, 'current': current})

# Finite binary64 classes include subnormal and maximum, not just ordinary counts.
for previous in [0.0, 5e-324, 1e-320, 1e-308, 1e-100, .1, 1.0, 1e100, 1e308, float.fromhex('0x1.fffffffffffffp+1023')]:
    threshold = previous * .8
    values = [0.0, previous, threshold]
    if threshold > 0:
        values += [math.nextafter(threshold, 0.0), math.nextafter(threshold, math.inf)]
    for current in values:
        if math.isfinite(current):
            add('generic_history', previous, current)
# Integer arithmetic stays exact before the independently checked 4/5 comparison.
for previous in [0, 1, 4, 5, 99, 100, 101, 9007199254740990, 9007199254740991]:
    boundary = (previous * 4) // 5
    for current in sorted({0, previous, max(0, boundary - 1), boundary, boundary + 1}):
        for branch in ['generic_history', 'content_daily']:
            add(branch, previous, current)

# Half-cent percentage neighbors use exact integer construction, including large safe counts.
for previous in [20000, 2000000, 200000000, 9007199254740000]:
    for loss_units in [4001, 4003, 9999, 10001, 15999, 19999]:
        boundary = Fraction(previous) * (1 - Fraction(loss_units, 20000))
        assert boundary.denominator == 1
        for shift in [-1, 0, 1]:
            current = int(boundary) + shift
            if 0 <= current and current * 5 <= previous * 4:
                for branch in ['generic_history', 'content_daily']:
                    add(branch, previous, current)

process = subprocess.run(['php', 'tests/decline_numeric_probe_20261117.php'],
                         input=json.dumps(cases, allow_nan=False), text=True,
                         capture_output=True, cwd=root, check=True, timeout=30)
rows = json.loads(process.stdout, parse_float=Decimal)
assert len(rows) == len(cases)
for case, row in zip(cases, rows):
    assert case['id'] == row['id']
    # Parse PHP's actual canonical serialization, avoiding a second float rounding.
    previous, current = Fraction(row['previous']), Fraction(row['current'])
    expected = int(previous > 0 and current < previous and current * 5 <= previous * 4)
    assert row['alerts'] == expected, (case, row, expected)
    assert row['days'] == (1 if expected else None), (case, row)
    if expected:
        scaled = (previous - current) * 10000 / previous
        # Exact nearest integer with ties away from zero; no decimal context rounding.
        rounded = (2 * scaled.numerator + scaled.denominator) // (2 * scaled.denominator)
        want_percent = -Decimal(rounded) / Decimal(100)
        assert Decimal(str(row['percent'])) == want_percent, (case, row, str(want_percent))
    else:
        assert row['percent'] is None, (case, row)
print(json.dumps({'status': 'PASS', 'cases': len(rows),
                  'method': 'Independent Fraction on PHP canonical decimal values; integer and binary64 boundary classes',
                  'scope': 'LocalDataProcessors numerical predicate only; selected threshold/percentage rounding only; not all surfaces or full service/factor acceptance'}))
