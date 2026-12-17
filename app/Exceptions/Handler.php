<?php

namespace App\Exceptions;

use App\Services\Files\StorageOutage;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        // Token CSRF vencido ("Página expirada"). O Laravel converte o TokenMismatchException em HttpException 419 ANTES dos callbacks
        // (Handler::prepareException), então o callback é pelo 419 — o antigo, por TokenMismatchException, nunca rodava e o usuário via
        // a tela crua "Pagina Expirada".
        $this->renderable(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            return $this->sessionExpiredResponse($request);
        });

        // Azure fora do ar, container ou credencial errada: 503 com código do erro, nunca a tela crua de 500.
        $this->renderable(function (Throwable $e, Request $request) {
            if (!StorageOutage::isStorageFailure($e)) {
                return null;
            }
            $message = app(StorageOutage::class)->message($e);

            return $request->expectsJson() || $request->hasHeader('X-Livewire')
                ? response()->json(['storageError' => true, 'message' => $message], 503)
                : response()->view('errors.storage', ['message' => $message], 503);
        });

        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * Resposta para o token CSRF vencido:
     *  - Livewire/JSON: 419 (o front recarrega a página com aviso; ver resources/js/livewire/page-expired.js);
     *  - login: volta ao login com o e-mail preenchido e o aviso (a página de login ficou aberta além da sessão);
     *  - logado: volta para a tela de onde veio, com os dados digitados (exceto senha) e o aviso para repetir a ação;
     *  - deslogado: login, guardando o destino.
     */
    private function sessionExpiredResponse(Request $request)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Sua sessão expirou. A página será atualizada.'], 419);
        }

        if ($request->routeIs('login') || $request->is('login')) {
            return redirect()->route('login')
                ->withInput($request->only('email', 'remember'))
                ->with('warning', 'A página de login ficou aberta por muito tempo e expirou. Entre novamente.');
        }

        if (auth()->check()) {
            return redirect()->back()
                ->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token']))
                ->with('warning', 'Sua sessão foi renovada. Confira os dados e repita a ação.');
        }

        return redirect()->guest(route('login'))
            ->with('warning', 'Sua sessão expirou. Entre novamente para continuar.');
    }
}
