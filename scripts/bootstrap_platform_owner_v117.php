<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Platform/PlatformAuth.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Platform\PlatformAuth;
// Secrets are accepted from an interactive terminal, never from argv or a URL.
if(!function_exists('stream_isatty') || !stream_isatty(STDIN)){fwrite(STDERR,"Interactive terminal required (PHP 8.1+). Do not pipe credentials.\n");exit(1);}
$db=Db::connect();$count=(int)$db->query('SELECT COUNT(*) FROM platform_administrators')->fetchColumn();if($count!==0){fwrite(STDERR,"Bootstrap blocked: platform admin already exists.\n");exit(1);}
fwrite(STDOUT,"Owner email: ");$email=strtolower(trim((string)fgets(STDIN)));
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254){fwrite(STDERR,"Invalid email\n");exit(1);}
fwrite(STDOUT,"Owner password (input visible; run in private terminal): ");$password=rtrim((string)fgets(STDIN),"\r\n");
if(strlen($password)<16||strlen($password)>1024){fwrite(STDERR,"Password must be 16-1024 bytes\n");exit(1);}
$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$secret='';for($i=0;$i<32;$i++)$secret.=$alphabet[random_int(0,31)];
$encrypted=PlatformAuth::encryptSecret($secret);$hash=password_hash($password,PASSWORD_DEFAULT);unset($password);
$db->beginTransaction();try{$db->query('SELECT id FROM platform_administrators LIMIT 1 FOR UPDATE')->fetchColumn();$q=$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,'owner')");$q->execute([$email,$hash,$encrypted]);$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
fwrite(STDOUT,"\nSet up your authenticator using this secret (shown ONCE): $secret\nStore recovery material offline. No recovery flow is implemented yet.\n");
