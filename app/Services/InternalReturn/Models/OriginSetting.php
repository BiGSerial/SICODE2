<?php

namespace App\Services\InternalReturn\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuração da atividade de origem: pode abrir RI, prazo de validação (null = sem prazo) e quem acompanha o pedido.
 * O despacho da atividade sempre acompanha; `control` diz se o serviço também (CONTROL_BOTH: cada usuário vê o que pediu em
 * "RIs solicitados") ou não (CONTROL_DISPATCH). CONTROL_REQUESTER só identifica o lado do serviço na consulta, não é gravado.
 */
class OriginSetting extends Model
{
    public const CONTROL_DISPATCH  = 'dispatch';
    public const CONTROL_REQUESTER = 'requester';
    public const CONTROL_BOTH      = 'both';

    /** @var array<string, string> */
    public const CONTROLS = [
        self::CONTROL_BOTH     => 'Despacho e serviço',
        self::CONTROL_DISPATCH => 'Só o despacho',
    ];

    protected $table = 'internal_return_origin_settings';

    protected $guarded = ['id'];

    protected $casts = [
        'enabled'                  => 'boolean',
        'validation_days'          => 'integer',
        'validation_business_days' => 'boolean',
    ];
}
