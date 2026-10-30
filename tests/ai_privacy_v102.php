<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/AIInputPrivacy.php';
require_once __DIR__.'/../src/AI/OfflineAIService.php';
require_once __DIR__.'/../src/AI/AIResultValidator.php';
use AIVisiory\AI\OfflineAIService;
use AIVisiory\AI\AIResultValidator;
$p=OfflineAIService::prepare('content', [['source'=>'USER_INPUT','observed_at'=>'2026-10-21T10:00:00Z','field'=>'description','value'=>'Reach alice@example.com with api_key=supersecret12345']]);
assert(!str_contains(json_encode($p),'alice@example.com'));
assert(!str_contains(json_encode($p),'supersecret12345'));
assert(in_array('email',$p['redaction_types'],true));
assert(in_array('credential',$p['redaction_types'],true));
assert($p['requires_human_privacy_review']===true);
assert(AIResultValidator::validate($p,'{"findings":[]}')['count']===0);
echo "AI privacy boundary OK\n";
