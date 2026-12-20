<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__.'/GoogleMetrics.php';

/** Called only after a CSRF-checked POST. No resource identifiers supplied by the browser. */
function fetchSampleData(\PDO $db,int $tenant,int $user,int $project,string $source): array
{
    $binding=GoogleMetrics::binding($db,$tenant,$user,$project,$source);
    return GoogleMetrics::projectPages($db,$tenant,$user,$project,(int)$binding['connection_id'],$source,$binding['resource_id'],true);
}
