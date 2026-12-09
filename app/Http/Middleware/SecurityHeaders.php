<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Tambahkan header keamanan HTTP standar pada seluruh respons aplikasi.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()', false);
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none', false);
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin', false);

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        if (! $response->headers->has('Content-Security-Policy')) {
            $isLocalDev = app()->environment('local');
            $viteSrc = $isLocalDev ? ' http://localhost:5173 http://127.0.0.1:5173 ws://localhost:5173 ws://127.0.0.1:5173' : '';

            // Alpine.js standar membutuhkan 'unsafe-eval', dan beberapa view memakai inline script/style.
            $csp = implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
                "object-src 'none'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval'{$viteSrc}",
                "style-src 'self' 'unsafe-inline' https://fonts.bunny.net{$viteSrc}",
                "font-src 'self' https://fonts.bunny.net data:",
                "img-src 'self' data: blob:",
                "connect-src 'self'{$viteSrc}",
            ]);

            $response->headers->set('Content-Security-Policy', $csp, false);
        }

        // Cegah caching browser untuk halaman terautentikasi yang berisi data sensitif
        // (kecuali respons PDF/file download yang membutuhkan header cache tersendiri).
        $contentType = (string) $response->headers->get('Content-Type', '');
        if ($request->user() && ! str_contains($contentType, 'application/pdf')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
