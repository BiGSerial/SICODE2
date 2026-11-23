<?php

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Laravel 13 (docs/upgrade/LARAVEL13_LIVEWIRE4.md, passo 3c).

function csrfOutsideTests(): VerifyCsrfToken
{
    // Em teste o middleware pula a checagem (runningUnitTests); aqui ela roda como em produção.
    return new class(app(), app(Encrypter::class)) extends VerifyCsrfToken
    {
        protected function runningUnitTests()
        {
            return false;
        }
    };
}

it('o CSRF do app é o PreventRequestForgery do Laravel 13', function () {
    expect(is_subclass_of(VerifyCsrfToken::class, PreventRequestForgery::class))->toBeTrue();
})->group('upgrade');

it('POST do próprio site passa pela origem; de outro site sem token continua barrado', function () {
    $next = fn () => response('ok');

    $sameOrigin = Request::create('/qualquer', 'POST', server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    $sameOrigin->setLaravelSession(app('session.store'));

    expect(csrfOutsideTests()->handle($sameOrigin, $next)->getContent())->toBe('ok');

    $crossSite = Request::create('/qualquer', 'POST', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
    $crossSite->setLaravelSession(app('session.store'));

    expect(fn () => csrfOutsideTests()->handle($crossSite, $next))->toThrow(TokenMismatchException::class);
})->group('upgrade');

it('o cache continua devolvendo objetos (serializable_classes = null)', function () {
    config(['cache.default' => 'file']);
    $when = Carbon::parse('2026-11-23 10:00:00');

    Cache::put('upgrade-l13-carbon', ['dt_status' => $when], 60);

    expect(Cache::get('upgrade-l13-carbon')['dt_status'])->toBeInstanceOf(Carbon::class)
        ->and(config('cache.serializable_classes'))->toBeNull();

    Cache::forget('upgrade-l13-carbon');
})->group('upgrade');

it('a sessão continua serializada em php (json derrubaria as sessões abertas)', function () {
    expect(config('session.serialization'))->toBe('php');
})->group('upgrade');
