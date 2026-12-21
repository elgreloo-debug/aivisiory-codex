<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;

use AIVisiory\ServiceWorkbench\StagingFiles;
require_once __DIR__.'/../ServiceWorkbench/StagingFiles.php';
use AIVisiory\Operations\PrivateOperationsPath;
require_once __DIR__.'/../Operations/PrivateOperationsPath.php';

/** Metadata only. Stale timestamps do not imply abandoned writers. */
final class ImportStagingReview
{
    public static function inspect(string $directory):array
    {
        clearstatcache(true);
        $directory=PrivateOperationsPath::directory($directory);
        $now=time();
        $counts=['source'=>0,'attempt'=>0,'lock'=>0];
        $old=['source'=>0,'attempt'=>0];
        $bytes=0;
        $unexpected=0;
        $seen=0;
        foreach (new \FilesystemIterator($directory,\FilesystemIterator::SKIP_DOTS) as $entry) {
            if (++$seen>1024) throw new \RuntimeException('STAGING_REVIEW_LIMIT');
            $name=$entry->getFilename();
            $type=StagingFiles::type($name);
            $info=@lstat($entry->getPathname());
            if (!$info) throw new \RuntimeException('STAGING_REVIEW_CHANGED');
            if (!StagingFiles::valid($type,$info,$now)) {
                ++$unexpected;
                continue;
            }
            ++$counts[$type];
            if ($type==='source') $bytes+=$info['size'];
            if ($type!=='lock' && $info['mtime']<$now-3600) ++$old[$type];
        }
        $review=$unexpected>0 || array_sum($old)>0 || $counts['source']>=8 || $counts['attempt']>=256;
        return ['read_only'=>true,'deletion_authorized'=>false,'review_required'=>$review,
            'recognized'=>$counts,'source_bytes'=>$bytes,'older_than_hour'=>$old,'unexpected'=>$unexpected];
    }
}
