<?php
declare(strict_types=1);
$src=file_get_contents(__DIR__.'/../src/Platform/ProviderProfiles.php');
assert($src!==false);
// Both update and deletion must atomically invalidate old diagnostics.
assert(substr_count($src,"DELETE FROM platform_provider_diagnostics WHERE provider=?")===2);
assert(str_contains($src,"$"."db->beginTransaction()"));
assert(str_contains($src,"$"."db->commit()"));
$ui=file_get_contents(__DIR__.'/../public/platform-admin/providers.php');
require_once __DIR__.'/../src/Platform/AdminLocale.php';
assert(str_contains($ui,"\$message=\$t['saved']"));
foreach(['en','ru','uk'] as $lang){$copy=\AIVisiory\Platform\AdminLocale::copy('providers',$lang);assert($copy['saved']!==''&&$copy['removed']!=='');}
echo "Provider diagnostics invalidation v131 passed\n";
