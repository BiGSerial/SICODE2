<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Página que carrega token CSRF e não pode ser reaproveitada do cache/"voltar" do navegador (login): sem isso o navegador mostra a
 * cópia antiga, com o token de uma sessão que já não existe, e o envio cai em "Página expirada".
 */
class NoStoreCache
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }
}
