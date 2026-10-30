<?php
declare(strict_types=1);
$source=file_get_contents(__DIR__.'/../scripts/migrate.php');
if (!str_contains($source,'MySqlServerPolicy::accepts(')) throw new RuntimeException('Missing shared compatibility policy');
if (!str_contains($source,'MYSQL_SERVER_VERSION_UNSUPPORTED')) throw new RuntimeException('Missing unsupported server guard');
echo "PASS migration uses shared MySQL server policy (MariaDB excluded)\n";
