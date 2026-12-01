<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequestSecurityMiddleware
{
    /**
     * Block obvious exploit probes, null-byte injections, and path-traversal attempts early.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $rawUri = (string) $request->server('REQUEST_URI', '');
        $decodedUri = rawurldecode($rawUri);
        $path = strtolower('/' . ltrim($request->path(), '/'));

        $blockedProbePaths = [
            '/.env',
            '/.git',
            '/.htaccess',
            '/wp-login.php',
            '/wp-admin',
            '/xmlrpc.php',
            '/phpmyadmin',
            '/pma',
            '/vendor/phpunit',
        ];

        foreach ($blockedProbePaths as $probe) {
            if ($path === $probe || str_starts_with($path, $probe . '/')) {
                $this->logSecurityEvent($request, 'security.probe_blocked', "Blocked suspicious probe {$path} from {$request->ip()}");
                return $this->deny($request, 'Forbidden security probe detected.');
            }
        }

        if (str_contains($rawUri, "\0") || str_contains($decodedUri, "\0")) {
            $this->logSecurityEvent($request, 'security.null_byte_blocked', "Blocked null-byte URI from {$request->ip()}");
            return $this->deny($request, 'Malformed request rejected.');
        }

        if (preg_match('/(\.\.\/|\.\.\\\\|%2e%2e%2f|%2e%2e\\\\|<\?php)/i', $rawUri . ' ' . $decodedUri) === 1) {
            $this->logSecurityEvent($request, 'security.traversal_blocked', "Blocked path traversal/script pattern from {$request->ip()}");
            return $this->deny($request, 'Suspicious path or script sequence rejected.');
        }

        return $next($request);
    }

    protected function logSecurityEvent(Request $request, string $action, string $description): void
    {
        try {
            ActivityLog::record($request->user()?->id, $action, null, $description);
        } catch (\Throwable) {
            // Never let logging failure interrupt a security block response.
        }
    }

    protected function deny(Request $request, string $message): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return response($message, 403);
    }
}
