<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use RuntimeException;

/**
 * Assinatura PS256 pelo executável do OpenSSL (AZURE_OPENSSL_BINARY), a rota homologada no servidor da EDP. Opcional:
 * com a variável vazia a assinatura é feita no próprio PHP (RsaPss). Não há troca automática entre as duas.
 *
 * `proc_open` com argumentos em array (sem shell); entra o texto por STDIN e sai a assinatura por STDOUT, sem arquivo
 * temporário. Na linha de comando só vai o CAMINHO da chave, nunca credencial: chave com senha não é aceita aqui.
 */
final class OpensslCliPss
{
    public function __construct(
        private readonly string $binary,
        private readonly string $keyPath,
        private readonly float $timeout = 10.0,
    ) {
        $real = realpath($binary);

        if (!str_starts_with($binary, '/') || $real === false || !is_file($real) || !is_executable($real) || !str_starts_with(basename($binary), 'openssl')) {
            throw new AzureAuthException('Azure: AZURE_OPENSSL_BINARY deve ser o caminho absoluto de um executável openssl.');
        }

        if (!function_exists('proc_open')) {
            throw new AzureAuthException('Azure: proc_open está desabilitado neste PHP (disable_functions). Deixe AZURE_OPENSSL_BINARY vazio para assinar pelo PHP.');
        }

        if ($keyPath === '' || !is_readable($keyPath)) {
            throw new AzureAuthException('Azure: AZURE_OPENSSL_BINARY exige a chave privada em arquivo PEM próprio (AZURE_CLIENT_PRIVATE_KEY_PATH), sem senha.');
        }
    }

    public function sign(string $message): string
    {
        $command = [$this->binary, 'dgst', '-sha256', '-sign', $this->keyPath, '-sigopt', 'rsa_padding_mode:pss', '-sigopt', 'rsa_pss_saltlen:32', '-sigopt', 'rsa_mgf1_md:sha256'];
        // Ambiente mínimo: o processo filho não herda as credenciais do .env.
        $env = array_filter(['PATH' => getenv('PATH'), 'LD_LIBRARY_PATH' => getenv('LD_LIBRARY_PATH')], 'is_string');

        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);

        if (!is_resource($process)) {
            throw new RuntimeException('Azure: não foi possível executar o AZURE_OPENSSL_BINARY.');
        }
        [$stdin, $stdout, $stderr] = $pipes;
        stream_set_blocking($stdin, false);
        stream_set_blocking($stdout, false);
        stream_set_blocking($stderr, false);

        $signature = '';
        $pending   = $message;
        $deadline  = microtime(true) + $this->timeout;
        $exit      = -1;

        try {
            while (true) {
                $left = $deadline - microtime(true);

                if ($left <= 0) {
                    proc_terminate($process, 9);

                    throw new RuntimeException('Azure: o AZURE_OPENSSL_BINARY não respondeu a tempo.');
                }
                $read   = array_values(array_filter([$stdout, $stderr], fn ($pipe) => !feof($pipe)));
                $write  = $pending !== '' ? [$stdin] : [];
                $except = null;

                if ($read === [] && $write === []) {
                    break;
                }

                if (@stream_select($read, $write, $except, 0, (int) min(200_000, $left * 1_000_000)) === false) {
                    continue;
                }

                if ($write !== []) {
                    $written = @fwrite($stdin, $pending);
                    $pending = $written === false ? '' : substr($pending, $written);

                    if ($pending === '') {
                        fclose($stdin);
                    }
                }

                foreach ($read as $pipe) {
                    $chunk = (string) fread($pipe, 8192);
                    $signature .= $pipe === $stdout ? $chunk : ''; // o stderr é só esvaziado: pode citar o caminho da chave
                }
            }
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $exit = proc_close($process);
        }

        if ($exit !== 0 || strlen($signature) < 256) {
            throw new RuntimeException("Azure: o AZURE_OPENSSL_BINARY falhou ao assinar (código {$exit}). Confira a permissão da chave para o usuário do PHP-FPM.");
        }

        return $signature;
    }
}
