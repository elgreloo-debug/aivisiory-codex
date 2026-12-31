<?php
declare(strict_types=1);

use AIVisiory\Google\GoogleSignIn;
use AIVisiory\Google\ProjectReports;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__.'/../src/Google/GoogleSignIn.php';
require_once __DIR__.'/../src/Google/ProjectReports.php';

// Read-only. Never log environment values or tokens. No network or DB access.
$origin = 'https://app.aivisiory.com';
$base = $origin.'/aivisiory';
$reports = ProjectReports::client();
$checks = [
    'production environment' => getenv('AIVISIORY_ENV') === 'production',
    'client dashboard URL' => rtrim((string)getenv('AIVISIORY_PUBLIC_URL'), '/') === $base,
    'reports client in registered Merchant project' => str_starts_with($reports, '65396890293-'),
    'sign-in client format' => preg_match('/^\d+-[a-z0-9-]+\.apps\.googleusercontent\.com$/D', (string)getenv('AIVISIORY_GOOGLE_CLIENT_ID')) === 1,
    'login callback' => getenv('AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI') === $base.'/oauth/google/login-callback',
    'sign-in configuration and approval' => GoogleSignIn::available(),
];
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS ' : 'CHECK ').$name.PHP_EOL;
}
echo "MANUAL Confirm client origins, secret rotation, OAuth audience, scopes, privacy links and verification in Google Cloud. Test consent and revocation with a separate customer.\n";
exit(in_array(false, $checks, true) ? 1 : 0);
