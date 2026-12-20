<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;

use AIVisiory\Operations\PrivateOperationsPath;
require_once __DIR__.'/ReviewInventory.php';
require_once __DIR__.'/../Operations/PrivateOperationsPath.php';

/** One aggregate receipt per isolated database directory and UTC day. */
final class ReviewSchedule
{
    public static function record(\PDO $db,string $directory):array
    {
        $dir=PrivateOperationsPath::directory($directory);
        $inventory=ReviewInventory::count($db);
        $date=substr($inventory['as_of_utc'],0,10);
        $path=PrivateOperationsPath::file("$dir/review-$date.json");
        $created=false;
        if (!file_exists($path)) {
            $body=json_encode($inventory,JSON_THROW_ON_ERROR);
            $json=json_encode(['inventory'=>$inventory,'sha256'=>hash('sha256',$body)],JSON_THROW_ON_ERROR);
            $tmp=$dir.'/.review-'.bin2hex(random_bytes(16));
            $mask=umask(0077);
            try { $out=fopen($tmp,'xb'); } finally { umask($mask); }
            if (!$out) throw new \RuntimeException('RECEIPT_OPEN_FAILED');
            try {
                if (fwrite($out,$json)!==strlen($json)||!fflush($out)||!fsync($out)) {
                    throw new \RuntimeException('RECEIPT_WRITE_FAILED');
                }
                // Atomic publication without replacing a concurrent winner.
                $created=@link($tmp,$path);
            } finally {
                fclose($out);
                unlink($tmp);
            }
        }
        $file=PrivateOperationsPath::file($path,true);
        $raw=file_get_contents($file,false,null,0,65537);
        if ($raw===false||strlen($raw)>65536) throw new \RuntimeException('INVALID_RECEIPT');
        $receipt=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
        $saved=$receipt['inventory']??[];
        if (($saved['read_only']??null)!==true||($saved['deletion_authorized']??null)!==false
            ||($saved['scope']??null)!==$inventory['scope']||substr($saved['as_of_utc']??'',0,10)!==$date
            ||array_keys($saved['categories']??[])!==array_keys($inventory['categories'])
            ||!hash_equals(hash('sha256',json_encode($saved,JSON_THROW_ON_ERROR)),$receipt['sha256']??'')) {
            throw new \RuntimeException('INVALID_RECEIPT');
        }
        foreach ($inventory['categories'] as $key=>$group) {
            $prior=$saved['categories'][$key];
            if (($prior['days']??null)!==$group['days']
                ||array_keys($prior['at_or_over_threshold']??[])!==array_keys($group['at_or_over_threshold'])) {
                throw new \RuntimeException('REVIEW_POLICY_CHANGED');
            }
        }
        return ['created'=>$created,'as_of_utc'=>$saved['as_of_utc'],'sha256'=>$receipt['sha256'],'deletion_authorized'=>false];
    }
}
