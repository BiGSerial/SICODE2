<?php

namespace App\Services\InternalReturn\Models;

use App\Models\{File, User};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, MorphToMany};

/** Mensagem do chat do RI, inclusive o texto do pedido, complementos, entregas e devoluções (`kind`). */
class Message extends Model
{
    public const KIND_MESSAGE    = 'message';
    public const KIND_REQUEST    = 'request';
    public const KIND_COMPLEMENT = 'complement';
    public const KIND_DELIVERY   = 'delivery';
    public const KIND_RETURN     = 'return';

    protected $table = 'internal_return_messages';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function files(): MorphToMany
    {
        return $this->morphToMany(File::class, 'fileable')->withTimestamps();
    }
}
