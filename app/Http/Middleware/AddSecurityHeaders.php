<?php

namespace App\Http\Middleware;

use App\Support\PrivatePage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $vite = $this->viteDevServer();
        $viteSocket = preg_replace('/ http/', ' ws', $vite);

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' https://cdn.tiny.cloud https://www.instagram.com https://checkout.epayco.co https://analytics.ahrefs.com{$vite}",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net https://fonts.googleapis.com https://cdnjs.cloudflare.com https://cdn.tiny.cloud{$vite}",
            "font-src 'self' https://fonts.bunny.net https://fonts.googleapis.com https://fonts.gstatic.com https://cdnjs.cloudflare.com{$vite}",
            "img-src 'self' data: blob: https:{$vite}",
            "media-src 'self' https:",
            "frame-src 'self' https://www.youtube.com https://www.youtube-nocookie.com https://www.instagram.com https://secure.epayco.co https://*.epayco.co",
            "connect-src 'self' https://cdn.tiny.cloud https://sp.tinymce.com https://www.instagram.com https://analytics.ahrefs.com https://*.epayco.co webpack:{$vite}{$viteSocket}",
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self' https://*.epayco.co",
            "frame-ancestors 'self'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // El service worker también respeta no-store (public/sw.js)
        if (PrivatePage::matches($request)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    /** Address of `npm run dev` with a leading space; empty outside local or when Vite is off. */
    private function viteDevServer(): string
    {
        return app()->isLocal() && Vite::isRunningHot()
            ? ' '.trim((string) file_get_contents(Vite::hotFile()))
            : '';
    }
}
