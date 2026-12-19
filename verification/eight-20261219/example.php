<?php
declare(strict_types=1);
// Synthetic data only. Bind export fixtures to a disposable project when testing.
require_once __DIR__.'/../../tests/support/Eight33.php';
if(PHP_SAPI!=='cli'||$argc!==3||!ctype_digit($argv[1])||(int)$argv[1]<1)exit(64);
$cases=eight33((int)$argv[1]);
if(!isset($cases[$argv[2]]))exit(64);
echo json_encode($cases[$argv[2]],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
