<?php
declare(strict_types=1);
$src=file_get_contents(__DIR__.'/../src/Google/GoogleConnections.php');
$checks=[
 'refresh rotation is persisted'=>str_contains($src,"refresh_token_enc=?,expires_at=?"),
 'CAS checks original refresh token'=>str_contains($src,"AND refresh_token_enc=? AND expires_at=?"),
 'no rotation preserves existing token'=>str_contains($src,<<<'NEEDLE'
$rotated===null?$row['refresh_token_enc']
NEEDLE
),
 'successful CAS rechecks authorization'=>str_contains($src,'if($q->rowCount()===1){')&&str_contains($src,'if(!ProjectRepository::activeProject($db,$tenant,$user,$project))'),
 'revocation is checked after CAS'=>str_contains($src,"GOOGLE_CONNECTION_REVOKED")&&str_contains($src,'$verify->fetchColumn()')
];
foreach($checks as $name=>$pass){if(!$pass){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "PASS: $name\n";}
