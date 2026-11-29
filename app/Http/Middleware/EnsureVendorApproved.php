<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVendorApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $vendor = $user?->vendorProfile;

        if (! $vendor) {
            return response()->json(['message' => 'Vendor profile not found.'], 404);
        }

        if ($vendor->approval_status !== 'approved') {
            return response()->json([
                'message' => 'Your vendor account is awaiting Super Admin approval.',
                'approval_status' => $vendor->approval_status,
            ], 403);
        }

        return $next($request);
    }
}
