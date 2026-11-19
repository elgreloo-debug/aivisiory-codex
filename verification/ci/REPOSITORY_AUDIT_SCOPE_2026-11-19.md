# GitHub repository audit scope

This PR verifies every Git-tracked path from the checkout, including root files, configuration, docs, sources, tests, verification and workflow definitions. It emits per-file SHA-256 and folder counts.

This is not a comparison to any uncommitted local workstation files, remote production environment, or external API.

The PR is mergeable only after its autonomous regression is observed passing.
