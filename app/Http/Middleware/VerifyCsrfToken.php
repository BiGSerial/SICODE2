<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

// Laravel 13: o CSRF do framework virou PreventRequestForgery (VerifyCsrfToken ficou como alias obsoleto).
// Requisição com Sec-Fetch-Site: same-origin passa sem token; as demais continuam pela conferência do token.
// O nome da classe do app fica igual porque o Kernel, o config/sanctum.php e os testes a referenciam.
class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        //
    ];
}
