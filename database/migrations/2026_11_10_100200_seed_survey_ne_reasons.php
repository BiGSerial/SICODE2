<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    /**
     * Motivos iniciais de "Não executado". Idempotente: só insere o que ainda não existe (por nome) e nunca altera
     * o que o admin já editou.
     *
     * @var array<string, array<int, string>>
     */
    private array $taxonomy = [
        'CLIENTE NÃO LOCALIZADO' => [],
        'PEDIDO GERADO ERRADO'   => [
            'AUSÊNCIA DE MOTORES',
            'DECLARAÇÃO DE CARGA',
            'REMOÇÃO POSTE PADRÃO',
            'CLIENTE DESEJA APENAS ALTERAÇÃO DE CARGA NO MEDIDOR',
        ],
        'PONTO DE ENTREGA NÃO EXECUTADO OU ADEQUADO' => [],
        'SOMENTE LIBERAR PARA LIGAÇÃO'               => [
            'ANÁLISE DE CARGA',
            'REJEIÇÃO ANTERIOR INDEVIDA',
        ],
        'VERIFICAR DISPONIBILIDADE DE CONCENTRADOR SECUNDÁRIO' => [],
        'CLIENTE SEM UNIDADE CONSUMIDORA'                      => [],
    ];

    public function up(): void
    {
        $reasonOrder = 0;

        foreach ($this->taxonomy as $reasonName => $causes) {
            $reasonOrder += 10;
            $reasonId = DB::table('survey_ne_reasons')->where('name', $reasonName)->value('id')
                ?? DB::table('survey_ne_reasons')->insertGetId([
                    'name' => $reasonName, 'active' => true, 'display_order' => $reasonOrder, 'created_at' => now(), 'updated_at' => now(),
                ]);

            $causeOrder = 0;

            foreach ($causes as $causeName) {
                $causeOrder += 10;

                if (!DB::table('survey_ne_causes')->where('survey_ne_reason_id', $reasonId)->where('name', $causeName)->exists()) {
                    DB::table('survey_ne_causes')->insert([
                        'survey_ne_reason_id' => $reasonId, 'name' => $causeName, 'active' => true, 'display_order' => $causeOrder,
                        'created_at'          => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Dados de catálogo: não são removidos (podem estar em uso por análises).
    }
};
