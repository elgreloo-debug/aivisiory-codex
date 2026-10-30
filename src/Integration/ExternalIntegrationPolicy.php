<?php
declare(strict_types=1);
namespace AIVisiory\Integration;

/** Central server-side block for integrations awaiting explicit user approval. */
final class ExternalIntegrationPolicy {
    /** Keep empty until the user explicitly authorizes a named integration. */
    private const APPROVED = [];

    public static function assertApproved(string $provider): void {
        if (!in_array($provider, self::APPROVED, true)) {
            throw new \RuntimeException('EXTERNAL_INTEGRATION_NOT_APPROVED');
        }
    }
}
