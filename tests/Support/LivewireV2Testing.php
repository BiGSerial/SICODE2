<?php

namespace Tests\Support;

use Livewire\Features\SupportTesting\Testable;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Asserções de teste do Livewire 2 sobre o Livewire 3 (upgrade: docs/upgrade/LARAVEL13_LIVEWIRE4.md).
 *
 * No app, `dispatchBrowserEvent()` virou uma macro que dispara o CustomEvent pelo `js()` do v3
 * (App\Providers\LivewireV2CompatServiceProvider). Aqui as asserções antigas leem esses efeitos `xjs` da última
 * resposta e reconstroem (evento, dados) como o v2 fazia, para os ~80 testes continuarem valendo sem reescrita.
 */
class LivewireV2Testing
{
    /**
     * PDF falso COM conteúdo de PDF, do tamanho pedido (em KB). O Livewire 3 detecta o tipo do arquivo temporário pelo
     * conteúdo (finfo), e a triagem do SICODE (AttachmentPolicy::CONTENT_CHECKED) recusa "PDF" vazio como deve. O
     * UploadedFile::fake()->create('x.pdf', N) do Laravel gera bytes nulos, que no v2 passavam porque o tipo vinha do nome.
     */
    public static function fakePdf(string $name, int $kilobytes = 20): \Illuminate\Http\UploadedFile
    {
        $head = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n";
        $body = str_repeat('0', max(0, $kilobytes * 1024 - strlen($head) - 6));

        return \Illuminate\Http\UploadedFile::fake()->createWithContent($name, $head . $body . "\n%%EOF");
    }

    public static function register(): void
    {
        if (Testable::hasMacro('assertDispatchedBrowserEvent')) {
            return;
        }

        // Eventos de navegador da última resposta: [['event' => nome, 'data' => array|escalar], ...]
        Testable::macro('browserEvents', function (): array {
            /** @var Testable $this */
            $effects = $this->lastState->getEffects();
            $events  = [];

            foreach ($effects['xjs'] ?? [] as $js) {
                $expr = is_array($js) ? ($js['expression'] ?? '') : (string) $js;

                if (preg_match('/new CustomEvent\((".*?"), \{ bubbles: true, detail: (.*) \}\)\)$/s', $expr, $m)) {
                    $events[] = ['event' => json_decode($m[1], true), 'data' => json_decode($m[2], true)];
                }
            }

            return $events;
        });

        // v2: sem $data só confere o nome; com callback chama ($nome, $dados); com valor exige dados idênticos.
        Testable::macro('assertDispatchedBrowserEvent', function (string $name, $data = null) {
            /** @var Testable $this */
            $events = collect($this->browserEvents());

            if ($data === null) {
                $test = $events->contains('event', $name);
            } elseif (is_callable($data)) {
                $event = $events->first(fn ($e) => $e['event'] === $name);
                $test  = $event && $data($event['event'], $event['data']);
            } else {
                $test = (bool) $events->first(fn ($e) => $e['event'] === $name && $e['data'] == $data);
            }

            PHPUnit::assertTrue($test, "Failed asserting that an event [{$name}] was fired" . ($data !== null && !is_callable($data) ? ' with data: ' . json_encode($data) : '.'));

            return $this;
        });

        // v2: getDispatchQueue() no componente instanciado à mão (new Analise(), sem Livewire::test): eventos de navegador
        // disparados até ali, [['event' => nome, 'data' => ...], ...]. No v3/v4 a macro dispatchBrowserEvent guarda um js().
        \Livewire\Component::macro('getDispatchQueue', function (): array {
            /** @var \Livewire\Component $this */
            $events = [];

            foreach (\Livewire\store($this)->get('js', []) as $js) {
                $expr = is_array($js) ? ($js['expression'] ?? '') : (string) $js;

                if (preg_match('/new CustomEvent\((".*?"), \{ bubbles: true, detail: (.*) \}\)\)$/s', $expr, $m)) {
                    $events[] = ['event' => json_decode($m[1], true), 'data' => json_decode($m[2], true)];
                }
            }

            return $events;
        });

        // v2: $component->payload['effects'] (html só quando re-renderizou; dispatches = eventos de navegador; returns).
        // No v3 a resposta inicial é HTML (o html vai junto); numa chamada seguinte, 'html' só vem se renderizou de novo.
        Testable::macro('v2Effects', function (): array {
            /** @var Testable $this */
            $state    = $this->lastState;
            $effects  = $state->getEffects() ?? [];
            $response = $state->getResponse();
            $isUpdate = $response && str_contains((string) $response->headers->get('Content-Type'), 'json');

            return [
                'html'       => $effects['html'] ?? ($isUpdate ? null : $state->getHtml()),
                'dispatches' => $this->browserEvents(),
                'returns'    => $effects['returns'] ?? [],
            ];
        });

        // v2: $component->payload inteiro (para testes que conferem que um dado NÃO vazou para o front).
        Testable::macro('v2Payload', function (): array {
            /** @var Testable $this */
            return [
                'effects'    => $this->v2Effects() + ['raw' => $this->lastState->getEffects()],
                'serverMemo' => ['data' => $this->lastState->getSnapshotData()],
            ];
        });

        Testable::macro('assertNotDispatchedBrowserEvent', function (string $name) {
            /** @var Testable $this */
            PHPUnit::assertFalse(collect($this->browserEvents())->contains('event', $name), "Failed asserting that an event [{$name}] was not fired.");

            return $this;
        });
    }
}
