<?php
declare(strict_types=1);
$s=file_get_contents(__DIR__.'/../src/Google/GoogleConnections.php');
foreach ([
 'disconnected_at IS NULL FOR UPDATE',
 'GOOGLE_CONNECTION_REVOKED',
 'if($q->rowCount()===1)',
 'SELECT id FROM google_connections WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? FOR UPDATE',
 'if(!ProjectRepository::activeProject($db,$tenant,$user,$project))',
] as $needle){if(strpos($s,$needle)===false){fwrite(STDERR,"Missing guard: $needle\n");exit(1);}}
echo "v87 binding/revocation static guards: OK\n";
