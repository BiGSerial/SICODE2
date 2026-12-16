<?php

namespace App\Services\InternalReturn\Models;

use Illuminate\Database\Eloquent\Model;

/** Rota permitida: a origem pode devolver para o serviço. */
class RouteRule extends Model
{
    protected $table = 'internal_return_routes';

    protected $guarded = ['id'];
}
