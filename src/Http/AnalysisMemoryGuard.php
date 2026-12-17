<?php
declare(strict_types=1);
namespace AIVisiory\Http;

final class AnalysisMemoryGuard
{
    public static function install(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
        // Leave room for a fixed JSON response if the analysis exhausts PHP's heap.
        ini_set('display_errors', '0');
        $reserve = str_repeat(' ', 65536);
        register_shutdown_function(static function () use (&$reserve): void {
            $reserve = null;
            $error = error_get_last();
            if (($error['type'] ?? null) !== E_ERROR ||
                !str_starts_with($error['message'], 'Allowed memory size') ||
                headers_sent() || ob_get_length() > 0) return;
            header('HTTP/1.1 503 Service Unavailable', true, 503);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo '{"error":"ANALYSIS_MEMORY_LIMIT"}';
        });
    }
}
