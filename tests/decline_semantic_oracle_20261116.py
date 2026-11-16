"""Independent exact arithmetic; never imports the production decline algorithm."""
from pathlib import Path
from fractions import Fraction
from decimal import Decimal, ROUND_HALF_UP
from datetime import date
import json
fixture = Path(__file__).parent / 'fixtures/decline_semantic_extension_20261116.json'
cases = json.loads(fixture.read_text())['cases']
for case in cases:
    values = case['values']
    indices = [i for i in range(1, len(values)) if values[i-1] > 0 and Fraction(values[i], values[i-1]) <= Fraction(4, 5)]
    assert indices == case['indices'], case['id']
    for j, i in enumerate(indices):
        percent = Fraction(100 * (values[i] - values[i-1]), values[i-1])
        rounded = (Decimal(percent.numerator) / Decimal(percent.denominator)).quantize(Decimal('.01'), rounding=ROUND_HALF_UP)
        assert rounded == Decimal(str(case['percents'][j])), case['id']
    assert all((date.fromisoformat(b) - date.fromisoformat(a)).days == 1 for a, b in zip(case['dates'], case['dates'][1:])), case['id']
print(json.dumps({'status': 'PASS', 'cases': len(cases), 'method': 'Independent Fraction4/5,Decimal rounding,literal expectations,calendar arithmetic'}))
