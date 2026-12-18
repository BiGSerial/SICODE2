<?php

namespace Tests\Support;

use App\Enum\WorkScheduleStatus;
use App\Models\{City, Company, Note, Operation, Order, Service, ServiceUser, User, UserRegion, Viability, WorkSchedule};
use App\Services\WorkSchedules\WorkScheduleActivity;

/** Cenários da Programação (docs/programacao/README.md) para os testes. */
final class WorkScheduleFixtures
{
    private const FLAGS = ['superadm', 'admin', 'management', 'operator', 'user', 'contract', 'first_pass', 'bypassprod', 'engineer', 'responsible', 'onlyparner'];

    private static int $sequence = 0;

    public static function enable(bool $on = true): void
    {
        config(['sicode.ruleset' => 'es', 'sicode.rules.es.work_schedule.enabled' => $on]);
    }

    /** Usuário só com as permissões pedidas (a factory sorteia as demais). */
    public static function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + array_fill_keys(self::FLAGS, false));
    }

    /** Gestão: chave Gestão e a atividade Programação (sem a atividade, a chave não dá entrada). */
    public static function manager(): User
    {
        return tap(self::user(['management' => true]), fn (User $user) => self::grant($user));
    }

    /** A atividade Programação (a migration de provisionamento cria; recria se um teste apagou). */
    public static function activity(): Service
    {
        return WorkScheduleActivity::service() ?? Service::create(['service' => 'Programação', 'folder' => WorkScheduleActivity::FOLDER, 'construction' => true]);
    }

    /** Programador: atividade Programação (Executar) e as bases associadas no cadastro. */
    public static function programmer(string ...$bases): User
    {
        return tap(self::user(['user' => true]), fn (User $user) => self::link($user, ...$bases));
    }

    /** Dá a atividade Programação ao usuário, com as marcações pedidas, e associa as bases. */
    public static function link(User $user, string ...$bases): void
    {
        self::grant($user);
        self::bases($user, ...$bases);
    }

    public static function grant(User $user, bool $execute = true, bool $dispatch = false): ServiceUser
    {
        return ServiceUser::updateOrCreate(['user_id' => $user->id, 'service_id' => self::activity()->uuid], ['service' => $execute, 'dispatch' => $dispatch]);
    }

    /** Bases de construção associadas no cadastro do usuário (`user_regions`). */
    public static function bases(User $user, string ...$bases): void
    {
        foreach ($bases as $base) {
            UserRegion::firstOrCreate(['user_id' => $user->id, 'region' => $base]);
        }
    }

    /** Responsável: atividade Programação só com Despachar (acompanha), as bases associadas e, se pedidas, as empresas sob responsabilidade. */
    public static function responsible(array $bases = [], array $companies = []): User
    {
        $user = self::user(['responsible' => true]);
        self::grant($user, false, true);
        self::bases($user, ...$bases);
        $user->Companies()->sync(array_map(fn (Company $company) => $company->id, $companies));

        return $user;
    }

    /** Engenheiro só com a chave Engenheiro e as bases: não entra na Programação. */
    public static function engineer(string ...$bases): User
    {
        return tap(self::user(['engineer' => true]), fn (User $user) => self::bases($user, ...$bases));
    }

    /** Município da regional. O código dele é `RD` + regional. */
    public static function city(string $base, string $region = 'NORTE'): City
    {
        return City::firstOrCreate(['rdMunicipio' => 'RD' . $base], ['municipio' => 'Cidade ' . $base, 'cidade' => 'Cidade ' . $base, 'baseConstrucao' => $base, 'regiao' => $region]);
    }

    /** Nota/OV sem Ordem, na regional pedida (null = município não cadastrado). */
    public static function note(?string $base = 'VITORIA', array $attributes = []): Note
    {
        $n = ++self::$sequence;

        return Note::create($attributes + [
            'note'      => (string) (4500000000 + $n),
            'type_note' => 1,
            'nexp'      => $base === null ? 'SEMCIDADE' : self::city($base)->rdMunicipio,
            'rubrica'   => 'RUB-A',
        ]);
    }

    /**
     * Ordem da obra com as operações 10 e 20. O padrão é elegível (liberada, 10 confirmada, 20 com fim planejado); `null` = sem a operação.
     *
     * @param array<string, mixed>|null $op20
     * @param array<string, mixed>|null $op10
     */
    public static function order(Note $note, array $order = [], ?array $op20 = [], ?array $op10 = []): Order
    {
        $n     = ++self::$sequence;
        $order = Order::create($order + ['note_id' => $note->id, 'ordem' => (string) (150000000 + $n), 'statusSist' => 'LIB  CAPC', 'pep' => "ES/26-{$n}", 'canceled' => false]);

        if ($op10 !== null) {
            Operation::create($op10 + ['order_id' => $order->id, 'operacao' => '0010', 'status' => 'CONF LIB']);
        }

        if ($op20 !== null) {
            Operation::create($op20 + [
                'order_id'        => $order->id,
                'operacao'        => '0020',
                'status'          => 'LIB',
                'inicioPlanejado' => now()->addDays(20),
                'fimPlanejado'    => now()->addDays(30),
            ]);
        }

        return $order;
    }

    /** Obra elegível com uma Ordem. */
    public static function work(?string $base = 'VITORIA', array $note = [], array $op20 = []): Note
    {
        return tap(self::note($base, $note), fn (Note $work) => self::order($work, [], $op20));
    }

    public static function company(string $name): Company
    {
        return Company::create(['name' => $name, 'email' => 'empresa' . (++self::$sequence) . '@example.test']);
    }

    /** Contratação da obra: a viabilidade cobre todas as Ordens dela. */
    public static function hire(Note $note, Company $company, string $when, array $attributes = []): Viability
    {
        $viability = Viability::create($attributes + [
            'note_id'  => $note->id, 'company_id' => $company->id, 'user_id' => self::user()->id,
            'hired'    => true, 'hired_at' => $when, 'status' => 9, 'completed' => true, 'approved' => true,
            'canceled' => false, 'rejected' => false, 'tacit' => false, 'visible_partner' => false,
        ]);

        $viability->Orders()->sync($note->Orders()->pluck('id')->all());

        return $viability;
    }

    /** Programação da obra; sem `$orders`, cobre todas as Ordens dela. */
    public static function schedule(Note $note, WorkScheduleStatus $status, ?array $orders = null): WorkSchedule
    {
        $schedule = WorkSchedule::create(['note_id' => $note->id, 'status' => $status, 'planned_date' => now()->addDays(10)]);
        $schedule->Orders()->sync($orders ?? $note->Orders()->pluck('id')->all());

        return $schedule;
    }
}
