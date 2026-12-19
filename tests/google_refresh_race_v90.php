<?php
declare(strict_types=1);
$source=file_get_contents(__DIR__.'/../src/Google/GoogleConnections.php');
$required=['AND access_token_enc=? AND refresh_token_enc=? AND expires_at=?','GOOGLE_REFRESH_CONFLICT_RETRY','GOOGLE_CONNECTION_REVOKED','ProjectRepository::activeProject(','if($q->rowCount()===1)'];
foreach($required as $needle){if(!str_contains($source,$needle)){fwrite(STDERR,"Missing refresh safety guard: $needle\n");exit(1);}}
echo "v90 optimistic refresh fencing guards: OK\n";
