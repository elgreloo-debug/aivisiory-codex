<?php
declare(strict_types=1);
$s=file_get_contents(__DIR__.'/../src/Seo/SeoJobQueue.php');
foreach(['assertActiveMembership($db,$tenant,$project,$user)','pm.revoked_at IS NULL','tm.revoked_at IS NULL','JOIN projects p','FOR UPDATE'] as $part){if(!str_contains($s,$part))throw new RuntimeException('Missing access guard: '.$part);}
if(substr_count($s,'self::assertActiveMembership($db,$tenant,$project,$user);')!==2)throw new RuntimeException('Both enqueue paths must guard access');
echo "seo_queue_access_v85 static contract OK\n";
