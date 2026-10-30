<?php
$src=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
foreach (['const nextSteps=', 'outcomeByFinding.set(', 'outcomeByFinding.clear()', 'nextSteps[change.outcome]', 'guidanceByFinding.get(String(id))', 'NOT_RECHECKED', 'VERIFIED_FIXED', 'REGRESSION', 'STILL_PRESENT'] as $needle) {if(strpos($src,$needle)===false){fwrite(STDERR,"FAIL $needle\n");exit(1);}}
echo "PASS: localized follow-up guidance for saved comparisons\n";
