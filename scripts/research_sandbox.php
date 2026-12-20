<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/../src/Platform/DataForSeoConnection.php';
try {
    $summary=AIVisiory\Platform\DataForSeoConnection::sandboxSummary();
    echo json_encode($summary,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
} catch (Throwable $e) {
    fwrite(STDERR,'Sandbox failed at line '.$e->getLine().' in '.basename($e->getFile())."\n");
    exit(1);
}
