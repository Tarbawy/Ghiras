<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tukar pengalihan (Location) ke hos sendiri menjadi laluan relatif.
 * Ini memastikan pelayar kekal pada hos:port yang sama walaupun aplikasi berada di belakang
 * proksi atau diakses melalui port bukan lalai (cth. http://rpi4b.local:8082).
 */
class RelativeRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $location = $response->headers->get('Location');
        if ($location && preg_match('#^https?://#i', $location)) {
            $target = parse_url($location);
            $self = $request->getHost();
            if (($target['host'] ?? null) === $self) {
                $rel = ($target['path'] ?? '/') . (isset($target['query']) ? '?' . $target['query'] : '') . (isset($target['fragment']) ? '#' . $target['fragment'] : '');
                $response->headers->set('Location', $rel);
            }
        }
        return $response;
    }
}
