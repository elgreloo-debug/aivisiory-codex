<?php
declare(strict_types=1);
namespace AIVisiory\Infrastructure;
/** Strict splitter for versioned schema DDL. Never silently execute unknown SQL syntax. */
final class SqlMigrationSplitter {
    public static function statements(string $sql): array {
        $result=[]; $buffer=''; $quote=null; $lineComment=false; $blockComment=false; $len=strlen($sql);
        for ($i=0;$i<$len;$i++) {
            $c=$sql[$i]; $next=$i+1<$len?$sql[$i+1]:'';
            if ($lineComment) { if ($c==="\n") { $lineComment=false; $buffer.="\n"; } continue; }
            if ($blockComment) { if ($c==='*' && $next==='/') { $blockComment=false; $i++; } continue; }
            if ($quote!==null) {
                $buffer.=$c;
                if ($c==='\\' && $next!=='') { $buffer.=$next; $i++; continue; }
                if ($c===$quote) { if ($next===$quote) { $buffer.=$next; $i++; } else { $quote=null; } }
                continue;
            }
            if ($c==='-' && $next==='-' && ($i+2===$len || ctype_space($sql[$i+2]))) { $lineComment=true; $i++; continue; }
            if ($c==='#') { $lineComment=true; continue; }
            if ($c==='/' && $next==='*') { $blockComment=true; $i++; continue; }
            if ($c==='\'' || $c==='"' || $c==='`') { $quote=$c; $buffer.=$c; continue; }
            if ($c===';') { if (trim($buffer)!=='') $result[]=trim($buffer); $buffer=''; continue; }
            $buffer.=$c;
        }
        if ($quote!==null || $blockComment) throw new \RuntimeException('MIGRATION_SQL_UNTERMINATED');
        if (trim($buffer)!=='') throw new \RuntimeException('MIGRATION_SQL_MISSING_TERMINATOR');
        if (!$result) throw new \RuntimeException('MIGRATION_SQL_EMPTY');
        foreach ($result as $statement) {
            if (!preg_match('/^(CREATE|ALTER|DROP|RENAME|INSERT|UPDATE|DELETE|SET)\s/i', $statement)) throw new \RuntimeException('MIGRATION_SQL_UNSUPPORTED_STATEMENT');
        }
        return $result;
    }
}
