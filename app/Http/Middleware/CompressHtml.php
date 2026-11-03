<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kompres halaman HTML analisis maritim dengan gzip bila browser menerimanya. Halaman kapal 600–950 KB, dan server (nginx/traefik)
 * tidak mengompresnya. Respons yang sudah dikompres, bukan HTML (Excel, JSON), atau kecil dibiarkan.
 */
class CompressHtml
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $content = $response->getContent();
        if (! str_contains((string) $request->header('Accept-Encoding'), 'gzip') || $response->headers->has('Content-Encoding')
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html') || $content === false || strlen($content) < 2048) {
            return $response;
        }
        $response->setContent(gzencode($content, 6));
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Vary', 'Accept-Encoding', false);
        $response->headers->remove('Content-Length');

        return $response;
    }
}
