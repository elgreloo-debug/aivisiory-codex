<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$rules=file_get_contents($root.'/.htaccess');
$checks=[
 'internal directories denied'=>str_contains($rules,'config|content|docs|sql|src|tests'),
 'direct public directory denied'=>str_contains($rules,'|public)(?:/|$)'),
 'dotfiles denied'=>str_contains($rules,'RewriteRule (^|/)\.'),
 'sql and env files denied'=>str_contains($rules,'env|ini|log|sql'),
 'no existing-file bypass'=>!str_contains($rules,'REQUEST_FILENAME'),
 'only web assets allowed'=>str_contains($rules,'^assets/(.+\.'),
 'PHP direct access denied'=>str_contains($rules,'(?:php|html?|cgi'),
 'router fallback'=>str_contains($rules,'RewriteRule ^ public/router.php'),
 'login routed'=>str_contains($rules,'^login/?$ public/login.php'),
 'blog endpoint routed'=>str_contains($rules,'^api/blog/more/?$ public/blog_more.php'),
];
foreach($checks as $name=>$ok){echo ($ok?'PASS':'FAIL').': '.$name.PHP_EOL;if(!$ok)exit(1);}
