<?php
declare(strict_types=1);
$script=file_get_contents(__DIR__.'/../scripts/groq_live_smoke_v173.php');
foreach(['GROQ_API_KEY','GroqTransport::request','JSON_THROW_ON_ERROR','customer_wallet_touched','PHP_SAPI','extension_loaded'] as $token){if(!str_contains($script,$token))throw new RuntimeException('Missing smoke guard: '.$token);}
if(str_contains($script,'file_put_contents('))throw new RuntimeException('Live smoke must not persist response');
echo "PASS: isolated Groq live smoke contract\n";
