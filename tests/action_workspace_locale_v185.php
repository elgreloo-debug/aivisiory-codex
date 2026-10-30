<?php
$src=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
foreach (['en','ru','uk'] as $locale) {if(!str_contains($src,"'".$locale."'")){fwrite(STDERR,"Missing locale $locale\n");exit(1);}}
foreach(['JSON_HEX_TAG','JSON_HEX_AMP','JSON_HEX_APOS','JSON_HEX_QUOT','htmlspecialchars','t.stale','t.verify','t.saving'] as $needle){if(!str_contains($src,$needle)){fwrite(STDERR,"Missing $needle\n");exit(1);}}
if(str_contains($src,'innerHTML'))exit(1);
echo "PASS: EN/RU/UK localized workspace, escaped output and preserved progress workflow\n";
