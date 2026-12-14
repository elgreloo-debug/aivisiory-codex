"""Validate P05 fixture expectations independently of the production analyzer."""
from datetime import date
from decimal import Decimal, ROUND_HALF_UP
from fractions import Fraction
import json
from pathlib import Path


def check_series(case_id, values, expected_indices, expected_percentages):
    indices = [
        i for i in range(1, len(values))
        if values[i - 1] > 0 and Fraction(values[i], values[i - 1]) <= Fraction(4, 5)
    ]
    assert indices == expected_indices, case_id
    assert len(indices) == len(expected_percentages), case_id
    for index, expected in zip(indices, expected_percentages):
        percent = Fraction(100 * (values[index] - values[index - 1]), values[index - 1])
        rounded = (Decimal(percent.numerator) / Decimal(percent.denominator)).quantize(
            Decimal('.01'), rounding=ROUND_HALF_UP
        )
        assert rounded == Decimal(str(expected)), case_id
    return len(indices)


if not __debug__:
    raise RuntimeError('ASSERTIONS_REQUIRED')

fixtures = Path(__file__).parent / 'fixtures'
dated = json.loads((fixtures / 'decline_semantic_extension_20261116.json').read_text())['cases']
daily = json.loads((fixtures / 'decline_content_semantics_20261115.json').read_text())['cases']

for case in dated:
    check_series(case['id'], case['values'], case['indices'], case['percents'])
    assert all(
        (date.fromisoformat(b) - date.fromisoformat(a)).days == 1
        for a, b in zip(case['dates'], case['dates'][1:])
    ), case['id']

for case in daily:
    alerts = check_series(case['id'], case['values'], case['expected_alert_indices'], case['expected_percent'])
    assert case['expected_recommendations'] == (0 if case['sampled'] else alerts), case['id']

print(json.dumps({
    'status': 'PASS',
    'cases': len(dated),
    'daily_cases': len(daily),
    'total_cases': len(dated) + len(daily),
    'method': 'Independent exact threshold, decimal rounding, calendar and recommendation suppression',
}))
