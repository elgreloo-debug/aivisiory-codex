# v354 — Verified job result evidence

Added `VerifiedJobEvidence` to calculate a deterministic SHA-256 evidence identifier from a tenant-scoped, successful job revision and its persisted result. `inspect()` reads a successfully completed job, stored result, and billing link from MySQL and validates the stored job snapshot before emitting the identifier.

**Important:** evidence digest is not a cryptographic signature, an external provider attestation, or permission to charge. `charge_authorized=false` is intentional. Existing generic wallet settlement remains blocked for linked jobs. A trustworthy pricing/usage calculation, atomic settlement and reconciliation under concurrent MySQL transactions still need implementation and live tests.

Tests cover deterministic hashing, result tampering detection and rejection of unfinished jobs. MySQL and concurrent financial transactions were not run.
