"""Resolve and create a checkout-local directory for verification outputs."""

from pathlib import Path


def output_directory(root: Path, relative: str) -> Path:
    """Require a real directory below verification; callers own overwrite policy."""
    requested = Path(relative)
    if requested.parts[:1] != ("verification",) or len(requested.parts) < 2:
        raise ValueError("VERIFICATION_OUTPUT_REQUIRED")
    if ".." in requested.parts:
        raise ValueError("VERIFICATION_OUTPUT_REQUIRED")

    directory = root.resolve()
    for part in requested.parts:
        directory /= part
        if directory.is_symlink():
            raise ValueError("VERIFICATION_OUTPUT_SYMLINK")
        directory.mkdir(exist_ok=True)
    return directory
