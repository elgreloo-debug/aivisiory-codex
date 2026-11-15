<?php
declare(strict_types=1);
namespace AIVisiory\Infrastructure;
/** Retry only establishing a new connection and its read-only compatibility check.
 * Never wrap statements, transactions, provider calls or financial operations here.
 */
final class ConnectionRetry {
    public static function connect(callable $open, ?callable $pause=null): \PDO {
        $pause ??= static fn(int $microseconds)=>usleep($microseconds);
        for($attempt=0;;$attempt++) {
            try { return $open(); }
            catch(\PDOException $e) {
                $driver=(int)($e->errorInfo[1]??0);
                if($attempt>=2 || !in_array($driver,[2002,2003,2006,2013],true))throw $e;
                $pause(250000*(1<<$attempt));
            }
        }
    }
}
