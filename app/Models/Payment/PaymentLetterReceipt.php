<?php

namespace App\Models\Payment;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recebimento da carta de pagamento pela parceira: um registro por download, com a declaração aceita, o nome completo digitado,
 * o usuário logado e a assinatura (sha256) do conjunto. Gravado só pelo `PaymentLetterService`; nunca é alterado.
 */
class PaymentLetterReceipt extends Model
{
    protected $fillable = [
        'payment_letter_id',
        'user_id',
        'company_id',
        'signed_name',
        'statement_text',
        'statement_version',
        'file_sha256',
        'integrity_ok',
        'ip',
        'user_agent',
        'accepted_at',
        'signature',
        'signature_payload',
    ];

    protected $casts = [
        'accepted_at'       => 'datetime',
        'integrity_ok'      => 'boolean',
        'signature_payload' => 'array',
    ];

    public function Letter(): BelongsTo
    {
        return $this->belongsTo(PaymentLetter::class, 'payment_letter_id');
    }

    public function User(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
