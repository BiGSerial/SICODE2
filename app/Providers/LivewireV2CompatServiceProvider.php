<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Component;

/**
 * Compatibilidade da API de eventos do Livewire 2 no Livewire 3 (upgrade: docs/upgrade/LARAVEL13_LIVEWIRE4.md).
 *
 * O Livewire 3 removeu emit/emitTo/emitSelf/emitUp e dispatchBrowserEvent. O SICODE tem ~690 emit* e ~2.400
 * dispatchBrowserEvent em PHP. Em vez de reescrever 380 arquivos de uma vez, estas macros (o Component do v3
 * é Macroable) mantêm a mesma semântica. Código novo usa $this->dispatch() direto; a retirada destas macros
 * é da Fase 4, tela a tela.
 *
 * Macros só valem para chamadas em PHP: o v3 não deixa o front chamar método que não é da subclasse.
 */
class LivewireV2CompatServiceProvider extends ServiceProvider
{
    /**
     * Componentes cujo nome o v3 não resolve de volta para a classe. O v2 achava a classe por um manifesto de arquivos;
     * o v3 converte o nome em classe com Str::studly por segmento ("analises_pre" -> "AnalisesPre"), e a pasta é
     * "Analises_pre". Sem o registro explícito, @livewire('services.analises_pre...') dá ComponentNotFoundException
     * (as telas de Pré-análise davam 500). tests/Feature/Upgrade/LivewireComponentNamesTest.php barra casos novos.
     */
    public const ALIASES = [
        'services.analises_pre.main'           => \App\Http\Livewire\Services\Analises_pre\Main::class,
        'services.analises_pre.historic'       => \App\Http\Livewire\Services\Analises_pre\Historic::class,
        'services.analises_pre.accompany.main' => \App\Http\Livewire\Services\Analises_pre\Accompany\Main::class,
        'services.analises_pre.forms.analise'  => \App\Http\Livewire\Services\Analises_pre\Forms\Analise::class,
    ];

    public function boot(): void
    {
        foreach (self::ALIASES as $name => $class) {
            \Livewire\Livewire::component($name, $class);
        }

        /*
         * v2: o evento era disparado no elemento raiz do componente, com bubbles:true e detail = data || {}.
         * Reproduz exatamente isso pelo js() do v3. NÃO usar $this->dispatch($event, $data): o v3 mandaria o array
         * como um parâmetro posicional e o JS receberia event.detail = [{...}] (quebraria swal/modais), e ainda
         * acionaria listeners Livewire de mesmo nome, o que o v2 não fazia.
         */
        Component::macro('dispatchBrowserEvent', function (string $event, $data = null) {
            $detail = $data ?? (object) [];

            if (is_array($detail) && $detail === []) {
                $detail = (object) [];
            }

            $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

            /** @var Component $this */
            $this->js(sprintf(
                '$wire.$el.dispatchEvent(new CustomEvent(%s, { bubbles: true, detail: %s }))',
                json_encode($event, $flags),
                json_encode($detail, $flags),
            ));
        });

        // v2: evento para todos os listeners da página. v3: dispatch() já é global.
        // Parâmetros posicionais continuam chegando na ordem (SupportEvents::__dispatch faz $method(...$params)).
        Component::macro('emit', function (string $event, ...$params) {
            /** @var Component $this */
            return $this->dispatch($event, ...$params);
        });

        // v2: só para o componente com esse nome. v3: dispatch()->to(nome).
        Component::macro('emitTo', function (string $name, string $event, ...$params) {
            /** @var Component $this */
            return $this->dispatch($event, ...$params)->to($name);
        });

        // v2: só para o próprio componente. v3: dispatch()->self().
        Component::macro('emitSelf', function (string $event, ...$params) {
            /** @var Component $this */
            return $this->dispatch($event, ...$params)->self();
        });

        // v2: só para os componentes ancestrais. O v3 não tem "up": vira global (todo listener da página recebe).
        // Ver §3.1 item 2 do doc: eventos genéricos como refresh_list podem atualizar mais de uma lista.
        Component::macro('emitUp', function (string $event, ...$params) {
            /** @var Component $this */
            return $this->dispatch($event, ...$params);
        });

        // v2: forgetComputed('x') descarta o valor guardado de getXProperty() nesta requisição; sem argumento,
        // descarta todos. No v3/v4 é unset($this->x). Veio da develop em 2026-11-23 (Reports\Productions::loadNext).
        Component::macro('forgetComputed', function (...$names) {
            /** @var Component $this */
            $names = $names === [] || $names === [null]
                ? \Livewire\Features\SupportComputed\SupportLegacyComputedPropertySyntax::getComputedPropertyNames($this)
                : \Illuminate\Support\Arr::flatten($names);

            foreach ($names as $name) {
                unset($this->{$name});
            }
        });

        // v2: propriedades públicas da subclasse (usado para renderizar a view fora do ciclo). No v3/v4 é $this->all().
        Component::macro('getPublicPropertiesDefinedBySubClass', function () {
            /** @var Component $this */
            return $this->all();
        });
    }
}
