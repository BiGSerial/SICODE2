<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\ValidateSignature as Middleware;
use Illuminate\Support\Str;

class ValidateSignature extends Middleware
{
    /**
     * The names of the query string parameters that should be ignored.
     *
     * @var array<int, string>
     */
    protected $except = [
        // 'fbclid',
        // 'utm_campaign',
        // 'utm_content',
        // 'utm_medium',
        // 'utm_source',
        // 'utm_term',
    ];

    /**
     * Link assinado na fila leva o endereço do `APP_URL` (nome curto do servidor). Aberto por outro nome (domínio completo, IP), o
     * navegador chega com outro host e a assinatura, que inclui o endereço, não confere. Por isso também vale a assinatura feita para o
     * mesmo caminho e parâmetros no endereço oficial: a chave continua exigida, só o nome do servidor deixa de importar.
     * O link é trocado para o endereço atual por App\Support\Urls\PortableUrl.
     */
    public function handle($request, Closure $next, ...$args)
    {
        try {
            return parent::handle($request, $next, ...$args);
        } catch (InvalidSignatureException $e) {
            [$relative] = $this->parseArguments($args);

            if (!$relative && $this->signedForAppUrl($request)) {
                return $next($request);
            }

            throw $e;
        }
    }

    private function signedForAppUrl(Request $request): bool
    {
        $canonical = rtrim((string) config('app.url'), '/');
        $current   = rtrim($request->root(), '/');
        $signature = (string) $request->query('signature', '');

        if ($canonical === '' || $signature === '' || strcasecmp($canonical, $current) === 0) {
            return false;
        }

        $expires = $request->query('expires');

        if ($expires && now()->getTimestamp() > (int) $expires) {
            return false;
        }

        $query = collect(explode('&', (string) $request->server->get('QUERY_STRING')))
            ->reject(fn (string $part) => in_array(Str::before($part, '='), array_merge(['signature'], $this->except), true))
            ->join('&');

        $original = rtrim($canonical . substr($request->url(), strlen($current)) . '?' . $query, '?');

        foreach (array_filter([config('app.key'), ...(config('app.previous_keys') ?? [])]) as $key) {
            if (hash_equals(hash_hmac('sha256', $original, $key), $signature)) {
                return true;
            }
        }

        return false;
    }
}
