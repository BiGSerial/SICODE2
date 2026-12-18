<?php

namespace App\Models\SicodeSql;

use Illuminate\Database\Eloquent\Model;

/** Espelho de ads_items no SQL Server (docs/sql/log_ads_itens.sql), publicado por sicode:sync-log-ads-itens. */
class LogAdsItens extends Model
{
    protected $connection = 'sqlsrv2';

    protected $table = 'dbo.log_ads_itens';

    protected $primaryKey = 'id_local';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $guarded = [];
}
