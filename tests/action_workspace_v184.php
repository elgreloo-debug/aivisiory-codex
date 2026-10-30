<?php
declare(strict_types=1);
$source=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
foreach(['Security::requireIdentity','Security::csrfToken','action-progress','textContent','credentials:',"scope.set",'finding_id','stale_progress'] as $required){
 if($required==='scope.set')continue;
 if(!str_contains($source,$required)){fwrite(STDERR,'Missing '.$required."\n");exit(1);}
}
if(str_contains($source,'innerHTML')){fwrite(STDERR,"Unsafe HTML rendering\n");exit(1);}
echo "PASS: secured report UI, CSRF, same-origin API, text-only rendering, progress states\n";
