<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/IntegrationReadiness.php';
require_once __DIR__.'/../src/AI/OfflineAIService.php';
use AIVisiory\Platform\IntegrationReadiness;
use AIVisiory\AI\OfflineAIService;
$read=static function(string $path):array{return json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);};
$result=IntegrationReadiness::report($read(__DIR__.'/../config/services.json'),$read(__DIR__.'/../config/service_execution_contracts_v42.json'),OfflineAIService::SUPPORTED);
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),PHP_EOL;
if($result['global_issues'])exit(1);
