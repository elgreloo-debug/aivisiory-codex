<?php
declare(strict_types=1);
$ui=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
$api=file_get_contents(__DIR__.'/../public/fix_verification.php');
foreach(['verification-load','verification-summary','verification-details','verifiedFindingIds','loadVerification','fix-verification?','addVerificationBadge','INSUFFICIENT_HISTORY','VERIFIED_FIXED','verificationText'] as $needle){if(!str_contains($ui,$needle))throw new RuntimeException('Missing verification UI: '.$needle);}
foreach(['Security::projectAccess','Security::urlAccess','PageCheckHistory::latestPair','FixVerification::verify'] as $needle){if(!str_contains($api,$needle))throw new RuntimeException('Missing secured API: '.$needle);}
if(str_contains($ui,'innerHTML='))throw new RuntimeException('Unsafe HTML insertion');
echo "PASS localized secured verification UI contract\n";
