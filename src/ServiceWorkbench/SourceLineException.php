<?php
declare(strict_types=1);

namespace AIVisiory\ServiceWorkbench;

final class SourceLineException extends \InvalidArgumentException
{
    public function __construct(string $code, public readonly int $sourceLine, ?\Throwable $previous = null)
    {
        parent::__construct($code, 0, $previous);
    }
}
