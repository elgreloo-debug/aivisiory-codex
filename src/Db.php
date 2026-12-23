<?php
declare(strict_types=1);
namespace AIVisiory\Infrastructure;
require_once __DIR__.'/MySqlServerPolicy.php';
require_once __DIR__.'/ConnectionRetry.php';
final class Db {
    public static function connect(): \PDO {
        $dsn=(string)(getenv('AIVISIORY_DSN') ?: '');
        if (!str_starts_with($dsn,'mysql:')) throw new \RuntimeException('CONFIGURATION_REQUIRED');
        if (!extension_loaded('pdo_mysql')) throw new \RuntimeException('PDO_MYSQL_REQUIRED');
        return ConnectionRetry::connect(static function()use($dsn): \PDO {
        $db=new \PDO($dsn,getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[
            \PDO::ATTR_TIMEOUT=>2,
            \PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
        if(class_exists('AIVisiory\\Http\\HttpWallDeadline',false))\AIVisiory\Http\HttpWallDeadline::trackConnection($db);
        MySqlServerPolicy::assertConnection($db);
        $db->exec("SET SESSION time_zone = '+00:00'");
        return $db;
        });
    }
}
