<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplica cabeceras HTTP defensivas alineadas con OWASP Top 10 (CSP, HSTS,
 * anti-clickjacking, anti-MIME sniffing y Permissions-Policy) y elimina
 * cabeceras de fingerprinting del servidor.
 */
class SecurityHeadersMiddleware
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! (bool) config('security.headers.enabled', true)) {
            return $response;
        }

        if ((bool) config('security.headers.remove_powered_by', true)) {
            $response->headers->remove('X-Powered-By');

            if (function_exists('header_remove') && ! headers_sent()) {
                header_remove('X-Powered-By');
            }
        }

        $this->setIfNonEmpty($response, 'X-Frame-Options', (string) config('security.headers.frame_options', 'DENY'));
        $this->setIfNonEmpty($response, 'X-Content-Type-Options', (string) config('security.headers.content_type_options', 'nosniff'));
        $this->setIfNonEmpty($response, 'Referrer-Policy', (string) config('security.headers.referrer_policy', 'strict-origin-when-cross-origin'));
        $this->setIfNonEmpty($response, 'Permissions-Policy', (string) config('security.headers.permissions_policy', ''));
        $this->setIfNonEmpty($response, 'Cross-Origin-Opener-Policy', (string) config('security.headers.cross_origin_opener_policy', 'same-origin'));
        $this->setIfNonEmpty($response, 'X-Permitted-Cross-Domain-Policies', (string) config('security.headers.permitted_cross_domain_policies', 'none'));

        if ($this->shouldSendHsts($request)) {
            $response->headers->set('Strict-Transport-Security', $this->buildHstsHeader());
        }

        if ((bool) config('security.csp.enabled', true)) {
            $csp = $this->buildContentSecurityPolicy();

            if ($csp !== '') {
                $response->headers->set('Content-Security-Policy', $csp);
            }
        }

        return $response;
    }

    private function shouldSendHsts(Request $request): bool
    {
        if (! (bool) config('security.hsts.enabled', true)) {
            return false;
        }

        return $request->isSecure() || (bool) config('security.hsts.force', false);
    }

    private function buildHstsHeader(): string
    {
        $maxAge = max(0, (int) config('security.hsts.max_age', 31536000));
        $parts = ["max-age={$maxAge}"];

        if ((bool) config('security.hsts.include_subdomains', true)) {
            $parts[] = 'includeSubDomains';
        }

        if ((bool) config('security.hsts.preload', false)) {
            $parts[] = 'preload';
        }

        return implode('; ', $parts);
    }

    private function buildContentSecurityPolicy(): string
    {
        /** @var array<string, list<string>> $directives */
        $directives = config('security.csp.directives', []);

        if (! is_array($directives) || $directives === []) {
            return '';
        }

        $viteOrigins = $this->resolveLocalViteOrigins();

        if ($viteOrigins !== null) {
            [$httpOrigin, $wsOrigin] = $viteOrigins;

            foreach (['script-src', 'style-src', 'font-src', 'img-src'] as $directive) {
                $directives[$directive] = array_values(array_unique([
                    ...($directives[$directive] ?? ["'self'"]),
                    $httpOrigin,
                ]));
            }

            $directives['connect-src'] = array_values(array_unique([
                ...($directives['connect-src'] ?? ["'self'"]),
                $httpOrigin,
                $wsOrigin,
            ]));
        }

        $reverbOrigins = $this->resolveReverbOrigins();

        if ($reverbOrigins !== null) {
            $directives['connect-src'] = array_values(array_unique([
                ...($directives['connect-src'] ?? ["'self'"]),
                ...$reverbOrigins,
            ]));
        }

        $serialized = [];

        foreach ($directives as $directive => $sources) {
            if (! is_string($directive) || ! is_array($sources) || $sources === []) {
                continue;
            }

            $cleanSources = array_values(array_filter(
                array_map(static fn (mixed $source): string => trim((string) $source), $sources),
                static fn (string $source): bool => $source !== '',
            ));

            if ($cleanSources !== []) {
                $serialized[] = $directive.' '.implode(' ', $cleanSources);
            }
        }

        return implode('; ', $serialized);
    }

    /**
     * Habilita exclusivamente el origen de Vite HMR cuando la aplicación corre
     * en entorno `local` y existe `public/hot`, evitando abrir orígenes de
     * desarrollo en pruebas o producción.
     *
     * @return array{0: string, 1: string}|null
     */
    private function resolveLocalViteOrigins(): ?array
    {
        if (! app()->environment('local')) {
            return null;
        }

        $hotFile = public_path('hot');

        if (! is_file($hotFile)) {
            return null;
        }

        $rawUrl = trim((string) file_get_contents($hotFile));

        if ($rawUrl === '') {
            return null;
        }

        $parts = parse_url($rawUrl);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = (string) $parts['host'];
        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';
        $wsScheme = $scheme === 'https' ? 'wss' : 'ws';

        return [
            "{$scheme}://{$host}{$port}",
            "{$wsScheme}://{$host}{$port}",
        ];
    }

    /**
     * Habilita dinámicamente el origen WebSocket de Laravel Reverb en connect-src
     * solo cuando el broadcaster activo es `reverb`.
     *
     * @return list<string>|null
     */
    private function resolveReverbOrigins(): ?array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }

        $host = trim((string) config('centinela.reverb_client.host', ''));
        if ($host === '') {
            return null;
        }

        $scheme = strtolower(trim((string) config('centinela.reverb_client.scheme', 'http')));
        if (! in_array($scheme, ['http', 'https'], true)) {
            $scheme = 'http';
        }

        $port = (int) config('centinela.reverb_client.port', $scheme === 'https' ? 443 : 8080);
        $isDefaultPort = ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);
        $portSuffix = ($port > 0 && ! $isDefaultPort) ? ":{$port}" : '';
        $wsScheme = $scheme === 'https' ? 'wss' : 'ws';

        return [
            "{$wsScheme}://{$host}{$portSuffix}",
            "{$scheme}://{$host}{$portSuffix}",
        ];
    }

    private function setIfNonEmpty(Response $response, string $name, string $value): void
    {
        $trimmed = trim($value);

        if ($trimmed !== '') {
            $response->headers->set($name, $trimmed);
        }
    }
}
