{{-- Principais tecnologias com a versão lida de cada componente (App\Support\System\TechStack; as do navegador
     são preenchidas por resources/js/layout/tech-stack.js e ficam ocultas se a biblioteca não estiver na página). --}}
<div class="tech-stack" aria-label="Tecnologias">
    @foreach (\App\Support\System\TechStack::server() as $tech)
        <span class="tech-stack-item" data-tech="{{ $tech['key'] }}">{{ $tech['name'] }} {{ $tech['version'] }}</span>
    @endforeach
    <span class="tech-stack-item" data-tech-js="alpine" data-tech-name="Alpine.js" hidden></span>
    <span class="tech-stack-item" data-tech-js="bootstrap" data-tech-name="Bootstrap" hidden></span>
    <span class="tech-stack-item" data-tech-js="chartjs" data-tech-name="Chart.js" hidden></span>
</div>
