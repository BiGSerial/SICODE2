<?php

use App\Models\{Company, User};
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

// "Página expirada" (419): o callback antigo (por TokenMismatchException) nunca rodava porque o Laravel converte a exceção em 419
// antes; o usuário caía na tela crua "Pagina Expirada". Agora: login volta ao login com aviso e e-mail, logado volta à tela com aviso,
// Livewire/JSON recebe 419 (o front recarrega), e o login não pode ser servido do cache nem enviado com token vencido.

uses(RefreshDatabase::class);

function expiredResponse(Request $request)
{
    $request->setLaravelSession(app('session')->driver());
    app()->instance('request', $request);
    app('url')->setRequest($request);

    return app(ExceptionHandler::class)->render($request, new TokenMismatchException('CSRF token mismatch.'));
}

function bindRoute(Request $request): Request
{
    $request->setRouteResolver(fn () => Route::getRoutes()->match($request));

    return $request;
}

it('volta ao login com aviso e o e-mail preenchido quando o formulário de login expirou', function () {
    $response = expiredResponse(bindRoute(Request::create('/login', 'POST', ['email' => 'fiscal@edp.com', 'password' => 'segredo'])));

    expect($response->getStatusCode())->toBe(302)
        ->and($response->headers->get('Location'))->toBe(route('login'))
        ->and(session('warning'))->toContain('login ficou aberta')
        ->and(session('_old_input'))->toBe(['email' => 'fiscal@edp.com'])
        ->and(session('_old_input'))->not->toHaveKey('password');
});

it('logado: volta para a tela de onde veio, com aviso e sem a senha', function () {
    $company = Company::create(['name' => 'Compel', 'email' => uniqid('c') . '@example.com']);
    $this->actingAs(User::factory()->create(['company_id' => $company->id]));

    $request  = Request::create('/qualquer-acao', 'POST', ['campo' => 'valor', 'password' => 'x'], [], [], ['HTTP_REFERER' => url('/home')]);
    $response = expiredResponse($request);

    expect($response->getStatusCode())->toBe(302)
        ->and(parse_url($response->headers->get('Location'), PHP_URL_PATH))->toBe('/home')
        ->and(session('warning'))->toContain('repita a ação')
        ->and(session('_old_input'))->toBe(['campo' => 'valor']);
});

it('Livewire/JSON recebe 419 com mensagem em português (o front recarrega a página)', function () {
    $request  = Request::create('/livewire/message/x', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $response = expiredResponse($request);

    expect($response->getStatusCode())->toBe(419)
        ->and(json_decode($response->getContent(), true)['message'])->toContain('sessão expirou');
});

it('serve o login sem cache e entrega um token novo para o envio', function () {
    $login = $this->get('/login');
    expect($login->headers->get('Cache-Control'))->toContain('no-store');
    $login->assertSee('data-login-form', false)->assertSee(route('csrf_token'), false);

    $token = $this->get('/csrf-token');
    $token->assertOk()->assertJsonStructure(['token']);
    expect($token->headers->get('Cache-Control'))->toContain('no-store');
});

it('dá a cada região um cookie de sessão e um caminho próprios quando o .env não define', function () {
    $saved = [];

    foreach (['SESSION_COOKIE' => '', 'SESSION_PATH' => '', 'APP_URL' => 'http://edpbr1204/es', 'SICODE_RULESET' => 'es', 'APP_NAME' => 'Sicode'] as $key => $value) {
        $saved[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
        $_ENV[$key]  = $_SERVER[$key] = $value;
        putenv("{$key}={$value}");
    }

    try {
        $config = require config_path('session.php');

        expect($config['cookie'])->toBe('sicode_es_session')->and($config['path'])->toBe('/es');
    } finally {
        foreach ($saved as $key => [$env, $server, $getenv]) {
            if ($env === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $env;
            }

            if ($server === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $server;
            }
            $getenv === false ? putenv($key) : putenv("{$key}={$getenv}");
        }
    }
});
