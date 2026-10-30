<?php
declare(strict_types=1);
$source=file_get_contents(__DIR__.'/../src/Seo/PageCheckHistory.php');
$need=['INNER JOIN project_memberships pm','pm.revoked_at IS NULL','tm.revoked_at IS NULL','pm.project_id=pu.project_id','pm.user_id=:member_project',"'member_project'=>",'pu.project_id=:project_check','pu.tenant_id=:tenant_check'];
foreach($need as $needle){if(!str_contains($source,$needle)){fwrite(STDERR,"FAIL missing $needle\n");exit(1);}echo "PASS $needle\n";}
echo "PASS source-level membership gate (requires real MySQL E2E)\n";
