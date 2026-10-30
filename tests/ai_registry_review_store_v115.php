<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/ModelRegistryReviewStore.php';
use AIVisiory\AI\ModelRegistryReviewStore;
assert(class_exists(ModelRegistryReviewStore::class));
$source=file_get_contents(__DIR__.'/../src/AI/ModelRegistryReviewStore.php');
$sql=file_get_contents(__DIR__.'/../sql/015_ai_registry_review.sql');
foreach(['FOR UPDATE','beginTransaction','rollBack','can_propose','can_review','ModelRegistryChange::propose','ModelRegistryChange::review','PROPOSAL_NOT_PENDING','REVIEW_CONFLICT','PROPOSAL_TAMPERED','REGISTRY_STATE_UNINITIALIZED'] as $required)assert(str_contains($source,$required),$required);
foreach(['ai_registry_admin_permissions','ai_registry_review_state','ai_registry_proposals','ai_registry_review_events','FOREIGN KEY'] as $required)assert(str_contains($sql,$required),$required);
assert(!str_contains($source,'curl_exec('));
assert(!str_contains($source,'can_apply=true'));
echo "AI registry persistent review static contract v115 PASS (MySQL integration unavailable)\n";
