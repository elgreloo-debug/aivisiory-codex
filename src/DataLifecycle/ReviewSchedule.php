<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;

use AIVisiory\Operations\PrivateOperationsPath;
require_once __DIR__.'/ReviewInventory.php';
require_once __DIR__.'/PayloadFieldReview.php';
require_once __DIR__.'/../Operations/PrivateOperationsPath.php';

/** One aggregate receipt per isolated database directory and UTC day. */
final class ReviewSchedule
{
    public static function record(\PDO $db,string $directory):array
    {
        $dir=PrivateOperationsPath::directory($directory);
        // Recheck on replay too. A valid earlier receipt cannot cover a new schema.
        $schema=RetentionInventory::inspect($db);
        foreach (['unclassified_review_scope','missing_review_scope_tables','unreviewed_account_tables','missing_reviewed_tables','unreviewed_account_fields',
                  'unreviewed_project_tables','unreviewed_project_fields','unreviewed_project_writes','unreviewed_account_writes'] as $name) {
            if (($schema[$name]??null)!==[]) throw new \DomainException('SCHEMA_NOT_REVIEWED');
        }
        if (PayloadFieldReview::fromInventory($schema)['schema_review_required'])
            throw new \DomainException('SCHEMA_NOT_REVIEWED');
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
        try {
            $receipt=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException('INVALID_RECEIPT',0,$e);
        }
        if (!is_array($receipt)||array_keys($receipt)!==['inventory','sha256']
            ||!is_array($receipt['inventory'])||!is_string($receipt['sha256'])) {
            throw new \RuntimeException('INVALID_RECEIPT');
        }
        $saved=$receipt['inventory'];
        if (array_keys($saved)!==array_keys($inventory)
            ||$saved['read_only']!==true||$saved['deletion_authorized']!==false
            ||$saved['scope']!==$inventory['scope']||!is_string($saved['as_of_utc'])
            ||substr($saved['as_of_utc'],0,10)!==$date
            ||!preg_match('/^\d{4}-\d\d-\d\d (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',$saved['as_of_utc'])
            ||!is_int($saved['active_holds'])||$saved['active_holds']<0
            ||!is_array($saved['categories'])||array_keys($saved['categories'])!==array_keys($inventory['categories'])
            ||!hash_equals(hash('sha256',json_encode($saved,JSON_THROW_ON_ERROR)),$receipt['sha256'])) {
            throw new \RuntimeException('INVALID_RECEIPT');
        }
        foreach ($inventory['categories'] as $key=>$group) {
            $prior=$saved['categories'][$key];
            if (!is_array($prior)||array_keys($prior)!==array_keys($group)
                ||!is_array($prior['at_or_over_threshold'])) {
                throw new \RuntimeException('INVALID_RECEIPT');
            }
            if ($prior['days']!==$group['days']
                ||array_keys($prior['at_or_over_threshold'])!==array_keys($group['at_or_over_threshold'])) {
                throw new \RuntimeException('REVIEW_POLICY_CHANGED');
            }
            foreach ($prior['at_or_over_threshold'] as $count) {
                if (!is_int($count)||$count<0) throw new \RuntimeException('INVALID_RECEIPT');
            }
        }
        return ['created'=>$created,'as_of_utc'=>$saved['as_of_utc'],'sha256'=>$receipt['sha256'],'deletion_authorized'=>false];
    }
}
