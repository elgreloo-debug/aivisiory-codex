# Autonomous regression PR verification

This change opens a PR-triggered workflow run for the current main codebase, allowing GitHub Actions job IDs and actual logs to be retrieved through the GitHub connector.

Acceptance: run `Autonomous PHP contracts` and report the real outcome. Do not label it PASS until all jobs complete successfully.
