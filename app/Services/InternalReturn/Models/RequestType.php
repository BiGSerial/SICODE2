<?php

namespace App\Services\InternalReturn\Models;

use Illuminate\Database\Eloquent\Model;

/** Tipo de solicitação aceito por um destino (ex.: Anexar PDF, Finalizar EO, Corrigir algo). */
class RequestType extends Model
{
    protected $table = 'internal_return_request_types';

    protected $guarded = ['id'];

    protected $casts = [
        'requires_file'    => 'boolean',
        'requires_comment' => 'boolean',
        'active'           => 'boolean',
        'sort'             => 'integer',
    ];
}
