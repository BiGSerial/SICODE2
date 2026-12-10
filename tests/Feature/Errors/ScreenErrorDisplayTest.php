<?php

namespace Tests\Feature\Errors;

use App\Enum\CancellationRequestScope;
use App\Http\Livewire\Config\Services\Removerules;
use App\Http\Livewire\Dispatchs\Payment\Cancellation\QueueIndex;
use App\Models\{CancellationCategory, CancellationRequest, Contract, Note, Order, Service, User};
use App\Services\Payment\CancellationRequestService;
use App\Support\Errors\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Gate};
use Livewire\Livewire;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/**
 * Exibir o erro não pode quebrar a tela: forçamos a falha dentro de telas reais e conferimos
 * que o componente segue de pé e o aviso sai com código D{UF}-NNN (sem SQL na tela).
 */
class ScreenErrorDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sicode.ruleset' => 'es']);
        Gate::before(fn () => true);
        \Illuminate\Support\Facades\Notification::fake();
    }

    private function cancellationRequest(User $owner): CancellationRequest
    {
        $note     = Note::create(['note' => 'N' . random_int(1000, 9999)]);
        $order    = Order::create(['note_id' => $note->id, 'ordem' => 'OV-1']);
        $category = CancellationCategory::create([
            'name'               => 'Pedido do Cliente',
            'slug'               => 'pedido-do-cliente',
            'active'             => true,
            'require_evidence'   => false,
            'min_evidence_files' => 0,
        ]);

        return app(CancellationRequestService::class)->createRequest($note, CancellationRequestScope::ORDERS_PARTIAL->value, $category, [$order->id], [], $owner, null);
    }

    /** Extrai o título do swal disparado pelo componente. */
    private function swalTitle($component): string
    {
        $events = collect($component->payload['effects']['dispatches'] ?? [])->where('event', 'swal')->values();
        $this->assertNotEmpty($events, 'a tela devia mostrar o aviso (swal)');

        return (string) $events->last()['data']['title'];
    }

    public function test_rule_with_code_is_shown_with_its_code_and_the_screen_keeps_working(): void
    {
        $first   = User::factory()->create(['can_dispatch' => true]);
        $second  = User::factory()->create(['can_dispatch' => true]);
        $request = $this->cancellationRequest($first);
        app(CancellationRequestService::class)->claimRequest($request, $first);

        $component = Livewire::actingAs($second)->test(QueueIndex::class, ['service' => 'payment'])
            ->call('claim', $request->id)
            ->assertOk();

        $this->assertMatchesRegularExpression('/^Solicitação já assumida por outro usuário\. \(DES-307-[0-9]{12}-[A-Z2-9]{4}\)$/', $this->swalTitle($component));
        $component->call('$refresh')->assertOk();
    }

    public function test_database_error_shows_unexpected_code_with_reference_and_never_the_sql(): void
    {
        $user    = User::factory()->create(['can_dispatch' => true]);
        $request = $this->cancellationRequest($user);

        $this->mock(CancellationRequestService::class)
            ->shouldReceive('claimRequest')
            ->andThrow(new PDOException("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'id'"));

        $component = Livewire::actingAs($user)->test(QueueIndex::class, ['service' => 'payment'])
            ->call('claim', $request->id)
            ->assertOk();

        $title = $this->swalTitle($component);
        $this->assertMatchesRegularExpression('/^Erro inesperado \(DES-903-[0-9]{12}-[A-Z2-9]{4}\)\. Informe este código ao suporte\.$/', $title);
        $this->assertStringNotContainsString('SQLSTATE', $title);
    }

    public function test_legacy_rule_without_code_keeps_its_text_and_gains_area_code(): void
    {
        $user    = User::factory()->create(['can_dispatch' => true]);
        $request = $this->cancellationRequest($user);

        $this->mock(CancellationRequestService::class)
            ->shouldReceive('claimRequest')
            ->andThrow(new RuntimeException('Regra antiga sem código.'));

        $component = Livewire::actingAs($user)->test(QueueIndex::class, ['service' => 'payment'])
            ->call('claim', $request->id)
            ->assertOk();

        $this->assertMatchesRegularExpression('/^Regra antiga sem código\. \(DES-903-[0-9]{12}-[A-Z2-9]{4}\)$/', $this->swalTitle($component));
    }

    public function test_screen_with_fixed_text_gets_the_code_suffix_when_the_database_fails(): void
    {
        $user     = User::factory()->create(['admin' => true]);
        $service  = Service::create(['service' => 'Medição', 'project' => false, 'folder' => 'medicao']);
        $company  = \App\Models\Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
        $contract = Contract::query()->create(['number' => 'CT-1', 'company_id' => $company->id]);
        $this->assertSame($company->id, $contract->company_id, 'company_id entra por atribuição em massa');

        $component = Livewire::actingAs($user)->test(Removerules::class, ['service' => $service, 'contract' => $contract, 'action_id' => 'r1']);

        DB::partialMock()->shouldReceive('table')->with('service_contract_rules')
            ->andThrow(new PDOException('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away'));

        $component->call('remove', 'r1')->assertOk();

        $toast = collect($component->payload['effects']['dispatches'] ?? [])->firstWhere('event', 'torrada');
        $this->assertNotNull($toast, 'a tela devia mostrar o aviso (torrada)');
        $this->assertSame('danger', $toast['data']['status']);
        $this->assertMatchesRegularExpression('/^ERRO ao tentar remover a regra\. \(DES-910-[0-9]{12}-[A-Z2-9]{4}\)$/', $toast['data']['menssage']);
    }

    public function test_every_error_code_used_in_app_exists_in_the_catalog(): void
    {
        $cases   = array_map(fn ($case) => $case->name, ErrorCode::cases());
        $missing = [];

        foreach (\Illuminate\Support\Facades\File::allFiles(app_path()) as $file) {
            preg_match_all('/ErrorCode::([A-Za-z]+)\b(?!\()/', $file->getContents(), $matches);

            foreach (array_unique($matches[1]) as $name) {
                if (!in_array($name, $cases, true) && !in_array($name, ['cases', 'from', 'tryFrom', 'regionTag'], true)) {
                    $missing[] = $file->getRelativePathname() . ': ErrorCode::' . $name;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_every_unexpected_error_call_uses_the_variable_of_its_own_catch(): void
    {
        $wrong = [];

        foreach (\Illuminate\Support\Facades\File::allFiles(app_path()) as $file) {
            $src = $file->getContents();

            if (!str_contains($src, 'UnexpectedError::')) {
                continue;
            }

            preg_match_all('/catch \([^)]*?\$(\w+)\)\s*\{/', $src, $catches, PREG_OFFSET_CAPTURE);

            foreach ($catches[0] as $index => [$match, $offset]) {
                $var   = $catches[1][$index][0];
                $start = $offset + strlen($match);
                $depth = 1;

                for ($i = $start; $i < strlen($src) && $depth > 0; $i++) {
                    $depth += $src[$i] === '{' ? 1 : ($src[$i] === '}' ? -1 : 0);
                }

                preg_match_all('/UnexpectedError::(?:message|suffix|report)\(\$(\w+)/', substr($src, $start, $i - $start), $calls);

                foreach ($calls[1] as $used) {
                    if ($used !== $var) {
                        $wrong[] = $file->getRelativePathname() . ": catch \${$var} mas usa \${$used}";
                    }
                }
            }
        }

        $this->assertSame([], $wrong);
    }
}
