<?php
declare(strict_types=1);
$s=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
foreach(["next.searchParams.set('auto_verify','1')","query.get('auto_verify')==='1'","String(result.recheck_id)!==expectedCheck","vt.outdated"] as $needle){if(strpos($s,$needle)===false){fwrite(STDERR,"FAIL $needle\n");exit(1);}}
echo "PASS automatic post-recheck verification, report identity guard and localized stale state\n";
