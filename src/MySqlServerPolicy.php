<?php
declare(strict_types=1);
namespace AIVisiory\Infrastructure;
/** Server compatibility for MySQL and Percona Server installations.
 * phpMyAdmin is an administration interface, not a database vendor.
 * MariaDB is rejected; version support is not restricted to MySQL 8.4.
 * SQL migration compatibility still requires integration testing.
 */
final class MySqlServerPolicy {
    public static function accepts(string $version, string $comment = ''): bool {
        if (preg_match('/mariadb|tidb|oceanbase/i', $version.' '.$comment) === 1) return false;
        if (preg_match('/^(\d+)\.(\d+)\.(\d+)(?:[-+.]|$)/D', $version, $m) !== 1) return false;
        $major=(int)$m[1];$minor=(int)$m[2];
        if ($major < 5 || ($major === 5 && $minor < 7)) return false;
        // Ubuntu's Oracle MySQL package reports `@@version_comment = Ubuntu`
        // and includes `-0ubuntu` in VERSION(); accept that exact packaging
        // signature while continuing to reject MariaDB and compatible forks.
        $ubuntuMysql=preg_match('/^\d+\.\d+\.\d+-\d+ubuntu\d/i',$version)===1
            && preg_match('/^\(?Ubuntu\)?(?:\s|$)/i',$comment)===1;
        $knownServer=preg_match('/mysql|percona/i',$comment)===1||$ubuntuMysql;
        if($major>=10&&!$knownServer)return false;
        return $comment === '' ? $major < 10 : $knownServer;
    }
    public static function assertConnection(\PDO $db): void {
        $row = $db->query('SELECT VERSION() AS version, @@version_comment AS comment')->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row) || !self::accepts((string)($row['version'] ?? ''), (string)($row['comment'] ?? ''))) {
            throw new \RuntimeException('MYSQL_SERVER_VERSION_UNSUPPORTED');
        }
    }
}
