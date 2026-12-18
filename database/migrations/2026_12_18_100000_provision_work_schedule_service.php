<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/**
 * Programação de obras (docs/programacao/README.md, "Papéis"): a atividade Programação, que o cadastro do usuário libera em
 * "Atividades liberadas" para quem programa. Entra sem vínculo de contrato nem de usuário, como o Encerramento: a Administração inclui a
 * atividade no contrato da equipe interna e depois em cada programador.
 */
return new class () extends Migration {
    private const SERVICE = 'Programação';

    private const FOLDER = 'programacao';

    public function up(): void
    {
        $service = DB::table('services')->where('folder', self::FOLDER)->first()
            ?? DB::table('services')->where('service', self::SERVICE)->first();

        $attributes = [
            'service'      => self::SERVICE,
            'folder'       => self::FOLDER,
            'status'       => null,
            'project'      => false,
            'construction' => true,
            'icon'         => 'ri-calendar-event-line',
            'canReturn'    => false,
            'updated_at'   => now(),
        ];

        foreach (['post_construction', 'partner_own_stack'] as $column) {
            if (Schema::hasColumn('services', $column)) {
                $attributes[$column] = false;
            }
        }

        if ($service) {
            DB::table('services')->where('id', $service->id)->update($attributes + ($service->uuid ? [] : ['uuid' => (string) Str::uuid()]));

            return;
        }

        DB::table('services')->insert($attributes + ['uuid' => (string) Str::uuid(), 'created_at' => now()]);
    }

    public function down(): void
    {
        // Cadastro de referência: não apagar uma atividade que possa ter recebido vínculos de contrato ou de usuário.
    }
};
