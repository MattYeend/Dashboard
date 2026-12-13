<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Organisation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ResolvePublicOrganisation
{
    /**
     * Resolve the organisation from the route slug and make it the current tenant.
     *
     * There is no user and no session login on these routes, so the slug is
     * the only thing that picks the tenant. An unknown slug is a plain 404.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organisation = Organisation::query()
            ->where('slug', (string) $request->route('organisation'))
            ->first();

        abort_if($organisation === null, 404);

        $previous = Organisation::current();

        $organisation->makeCurrent();

        Inertia::share('organisation', [
            'name' => $organisation->name,
            'slug' => $organisation->slug,
            'noindex' => (bool) $organisation->help_centre_noindex,
        ]);

        $nonce = config('help.csp_enabled') ? Vite::useCspNonce() : null;

        try {
            $response = $next($request);
        } finally {
            $this->restoreTenant($previous);
        }

        foreach ($this->securityHeaders($organisation, $nonce) as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    /**
     * Put back the tenant that was current before this request, if any.
     */
    private function restoreTenant(?Organisation $previous): void
    {
        if ($previous !== null) {
            $previous->makeCurrent();

            return;
        }

        Organisation::forgetCurrent();
    }

    /**
     * Get the security headers for a help centre response.
     *
     * @return array<string, string>
     */
    private function securityHeaders(Organisation $organisation, ?string $nonce): array
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];

        if ($nonce !== null) {
            $headers['Content-Security-Policy'] = $this->contentSecurityPolicy($nonce);
        }

        if ($organisation->help_centre_noindex) {
            $headers['X-Robots-Tag'] = 'noindex, nofollow';
        }

        return $headers;
    }

    /**
     * Build the Content Security Policy for a request nonce.
     */
    private function contentSecurityPolicy(string $nonce): string
    {
        $styleSources = (array) config('help.csp_style_sources', []);
        $fontSources = (array) config('help.csp_font_sources', []);

        // A nonce makes browsers ignore 'unsafe-inline', so the two are
        // never sent together.
        $inlineStyles = config('help.csp_style_unsafe_inline')
            ? "'unsafe-inline'"
            : "'nonce-{$nonce}'";

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            'style-src '.implode(' ', ["'self'", $inlineStyles, ...$styleSources]),
            'font-src '.implode(' ', ["'self'", ...$fontSources]),
            "img-src 'self' data:",
            "connect-src 'self'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'none'",
        ]);
    }
}
