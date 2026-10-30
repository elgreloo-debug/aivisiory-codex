<?php
declare(strict_types=1);
$script=realpath(__DIR__.'/../scripts/migrate.php');
assert($script!==false);
$run=static function(array $args) use ($script): array {
    $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg($script);
    foreach ($args as $arg) $command.=' '.escapeshellarg($arg);
    exec($command.' 2>&1',$lines,$code);
    return [$code,implode("\n",$lines)];
};
[$code,$out]=$run(['--plan']);
assert($code===0 && str_contains($out,'PLAN 018_platform_price_drafts.sql') && str_contains($out,'No database connection'));
[$code,$out]=$run([]);
assert($code===2);
[$code,$out]=$run(['--apply','--plan']);
assert($code===2);
[$code,$out]=$run(['--apply','--to=999']);
assert($code===2);
[$code,$out]=$run(['--apply','--to=018','--plan']);
assert($code===2);
echo "migration_cli_v124 OK\n";
