<?php
declare(strict_types=1);
namespace AIVisiory\Integration;

/** Central server-side block for integrations awaiting explicit user approval. */
final class ExternalIntegrationPolicy {
    /** Separate deployment decisions. A login or worker approval never enables operator probes. */
    public static function approved(string $purpose): bool {
        return match ($purpose) {
            'google_signin' => getenv('AIVISIORY_GOOGLE_SIGNIN_APPROVED') === 'YES',
            'groq_jobs' => getenv('AIVISIORY_GROQ_JOBS_APPROVED') === 'YES'
                && getenv('AIVISIORY_GROQ_PRODUCTION_DISPATCH') === 'ENABLED'
                && getenv('AIVISIORY_GROQ_CUSTOMER_BILLING') === 'ENABLED'
                && getenv('AIVISIORY_GROQ_TEST_MODE') !== 'YES'
                && getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES'
                && getenv('AIVISIORY_ENV') === 'production',
            default => false,
        };
    }

    public static function assertApproved(string $provider): void {
        if (!self::approved($provider)) {
            throw new \RuntimeException('EXTERNAL_INTEGRATION_NOT_APPROVED');
        }
    }
}
