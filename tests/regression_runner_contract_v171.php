<?php
declare(strict_types=1);
$runner=file_get_contents(__DIR__.'/../scripts/full_regression_v171.py');
foreach (["p.returncode==77", "re.match(r'^SKIP", "partial_coverage", "'TIMEOUT'", "'lint_errors'", "'mysql':'NOT_RUN'"] as $part) {
 if (!str_contains($runner,$part)) { fwrite(STDERR,"Missing regression contract: $part\n"); exit(1); }
}
echo "PASS: regression runner recognizes legacy SKIP and partial coverage\n";
