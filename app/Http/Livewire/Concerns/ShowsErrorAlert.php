<?php

namespace App\Http\Livewire\Concerns;

use App\Support\Errors\{ErrorCode, UnexpectedError};
use Throwable;

/**
 * Erro na tela no padrão (docs/ERROS.md § "Como a tela mostra o erro"): alerta SweetAlert2 com título, texto e a faixa
 * "Código do erro" com o id único (DES-307-261210143205-K3XQ), o mesmo gravado no log.
 *
 *   } catch (\Throwable $e) {
 *       $this->errorAlert($e, 'Não foi possível despachar', ErrorCode::DispatchUnexpected, ['note_id' => $note->id]);
 *   }
 */
trait ShowsErrorAlert
{
    protected function errorAlert(Throwable|string $error, string $title = 'Não foi possível concluir', ErrorCode $unexpected = ErrorCode::GeneralUnexpected, array $context = []): void
    {
        $message = $error instanceof Throwable
            ? UnexpectedError::message($error, $unexpected, $context + ['component' => static::class])
            : $error;

        $this->dispatchBrowserEvent('ops-error', ['title' => $title, 'message' => $message]);
    }
}
