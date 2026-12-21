<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Only files created by the temporary upload protocol, never saved imports. */
final class StagingFiles
{
    public static function type(string $name):?string
    {
        return match(true) {
            $name==='allocation.lock'=>'lock',
            (bool)preg_match('/^source-[a-f0-9]{32}\.(csv|ndjson|jsonl|json)$/D',$name)=>'source',
            (bool)preg_match('/^attempt-[a-f0-9]{64}$/D',$name)=>'attempt',
            default=>null,
        };
    }

    public static function valid(?string $type,array $info,int $now):bool
    {
        return $type!==null && ($info['mode']&0177777)===0100600 && $info['nlink']===1
            && $info['mtime']<=$now && ($type!=='attempt'||$info['size']<=4096);
    }

    public static function sameFile(string $path,$stream):bool
    {
        clearstatcache(true,$path);
        $entry=@lstat($path);
        $open=fstat($stream);
        return $entry && $open && $open['dev']===$entry['dev'] && $open['ino']===$entry['ino']
            && $open['nlink']===1 && ($open['mode']&0170000)===0100000;
    }

    public static function recordAttempt(string $path):void
    {
        clearstatcache(true,$path);
        $existing=file_exists($path);
        $mask=umask(0077);
        try { $handle=@fopen($path,$existing?'r+b':'x+b'); }
        finally { umask($mask); }
        if (!$handle) throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
        try {
            if (!flock($handle,LOCK_EX|LOCK_NB)||!self::sameFile($path,$handle))
                throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
            $now=time();
            $info=fstat($handle);
            if (!$info||!self::valid('attempt',$info,$now)) throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
            $times=$existing?json_decode(stream_get_contents($handle,4097),true):[];
            if (!is_array($times)||!array_is_list($times)) throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
            foreach ($times as $stamp)
                if (!is_int($stamp)||$stamp<0||$stamp>$now) throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
            $times=array_values(array_filter($times,static fn($stamp)=>$stamp>$now-600));
            if (count($times)>=20) throw new \RuntimeException('IMPORT_RATE_LIMIT');
            $times[]=$now;
            $encoded=json_encode($times,JSON_THROW_ON_ERROR);
            if (!rewind($handle)||!ftruncate($handle,0)||fwrite($handle,$encoded)!==strlen($encoded)||!fflush($handle))
                throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
        } finally { fclose($handle); }
    }

    /** Caller holds allocation.lock. Validate the entire directory before removing any stale files. */
    public static function reclaim(string $dir):array
    {
        $now=time();
        $count=['source'=>0,'attempt'=>0];
        $old=[];
        $seen=0;
        try {
            foreach(new \FilesystemIterator($dir,\FilesystemIterator::SKIP_DOTS) as $file) {
                if (++$seen>1024) throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
                $type=self::type($file->getFilename());
                $path=$file->getPathname();
                clearstatcache(true,$path);
                $info=@lstat($path);
                if (!$info && $type==='source' && !file_exists($path) && !is_link($path)) continue;
                if (!$info||!self::valid($type,$info,$now)) throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
                if ($type==='lock') continue;
                ++$count[$type];
                if ($info['mtime']<$now-3600) $old[$path]=$type;
            }
        } catch (\UnexpectedValueException $e) {
            throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
        }
        foreach ($old as $path=>$type) {
            $handle=@fopen($path,'rb');
            if (!$handle) {
                clearstatcache(true,$path);
                if (!file_exists($path)&&!is_link($path)) { --$count[$type]; continue; }
                throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
            }
            try {
                if (!flock($handle,LOCK_EX|LOCK_NB)) continue;
                $info=fstat($handle);
                if (!$info||!self::sameFile($path,$handle)||!self::valid($type,$info,$now))
                    throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
                if ($info['mtime']>=$now-3600) continue;
                if (!@unlink($path)) throw new \RuntimeException('SOURCE_STORAGE_UNAVAILABLE');
                --$count[$type];
            } finally { fclose($handle); }
        }
        return $count;
    }
}
