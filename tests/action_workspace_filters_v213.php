<?php
$src=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
foreach(['priority-filter','status-filter','verification-filter','filtered-count','verifiedFindingIds.has','filterNodes.verification.value'] as $needle){if(!str_contains($src,$needle)){fwrite(STDERR,"Missing $needle\n");exit(1);}}
echo "PASS action workspace filters v213\n";
