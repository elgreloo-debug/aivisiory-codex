<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Growth/ActionTracker.php';
use AIVisiory\Growth\ActionTracker;
$yes=[['SUGGESTED','PLANNED'],['PLANNED','IN_PROGRESS'],['IN_PROGRESS','IMPLEMENTED'],['IMPLEMENTED','IN_PROGRESS'],['DISMISSED','PLANNED']];
foreach($yes as [$a,$b])if(!ActionTracker::transition($a,$b))throw new RuntimeException('TRANSITION_REJECTED');
$no=[['SUGGESTED','IMPLEMENTED'],['IMPLEMENTED','DISMISSED'],['INVALID','PLANNED'],['PLANNED','PLANNED']];
foreach($no as [$a,$b])if(ActionTracker::transition($a,$b))throw new RuntimeException('TRANSITION_ACCEPTED');
$src=file_get_contents(__DIR__.'/../src/Growth/ActionTracker.php');
foreach(['Security::lockProjectAccess','ON DUPLICATE KEY UPDATE','AND status=?','AND tenant_id=? AND project_id=?','LIMIT '] as $fragment)if(!str_contains($src,$fragment))throw new RuntimeException('GUARD_MISSING');
echo "growth tracker v96: OK\n";
