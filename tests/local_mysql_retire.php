<?php
declare(strict_types=1);
require_once __DIR__.'/../scripts/disposable_mysql.php';
$dir=sys_get_temp_dir().'/aiv-ci-'.bin2hex(random_bytes(6));
if (!mkdir($dir,0700)) throw new RuntimeException('Fixture unavailable');
$reject=static function()use($dir){
    try {retireLocalMysqlData($dir);} catch(RuntimeException){return;}
    throw new LogicException('Unsafe cleanup allowed');
};
mkdir("$dir/keep");
file_put_contents("$dir/keep/log",'saved');
symlink("$dir/keep","$dir/data");
$reject();
unlink("$dir/data");
mkdir("$dir/data");
mkdir("$dir/data/mysql");
touch("$dir/data/auto.cnf");
touch("$dir/mysql.log");
$reject();
file_put_contents("$dir/mysql.log",'[MY-010910] Shutdown complete');
touch("$dir/mysql.pid");
$reject();
unlink("$dir/mysql.pid");
symlink("$dir/keep","$dir/data/mysql/link");
retireLocalMysqlData($dir);
if(is_dir("$dir/data")||!is_file("$dir/mysql.log")||file_get_contents("$dir/keep/log")!=='saved')
    throw new LogicException('Unexpected directory after cleanup');
unlink("$dir/keep/log");
rmdir("$dir/keep");
unlink("$dir/mysql.log");
rmdir($dir);
echo "PASS isolated local cleanup, shutdown, PID, logs and symlinks\n";
