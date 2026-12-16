<?php

namespace App\Models;

use App\Support\Catalog\CatalogException;
use App\Support\Conclusions\{ConclusionDefaults, Conclusions};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Opção de conclusão. `value` é o que vai para `analises.conclusion` e nunca muda depois de criado (histórico, relatórios e
 * regras dependem dele); `name` é o texto mostrado e pode mudar à vontade.
 */
class ActivityConclusion extends Model
{
    protected $fillable = ['conclusion_list_id', 'value', 'name', 'active', 'display_order'];

    protected $casts = ['active' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            // "10 - EM CONTATO" grava só "EM CONTATO": o código do SAP é do texto, não do valor.
            $model->value ??= mb_strtoupper(trim((string) preg_replace('/^\(?\d+\)?\s*(-\s*)?/u', '', (string) $model->name)));

            if ($model->value === '') {
                throw new CatalogException('Use um texto além do código.');
            }

            if (self::query()->where('conclusion_list_id', $model->conclusion_list_id)->where('value', $model->value)->exists()) {
                throw new CatalogException('Já existe uma conclusão que grava "' . $model->value . '" nesta lista. Edite o texto dela ou ative-a.');
            }
        });

        static::updating(function (self $model) {
            $model->value = $model->getOriginal('value');
        });

        $forget = fn () => app(Conclusions::class)->forget();
        static::saved($forget);
        static::deleted($forget);
    }

    public function ConclusionList(): BelongsTo
    {
        return $this->belongsTo(ConclusionList::class);
    }

    public function rule(): ?string
    {
        return ConclusionDefaults::rule($this->ConclusionList->slug, $this->value);
    }

    public function isUsed(): bool
    {
        return Analise::query()->where('conclusion', $this->value)->exists();
    }
}
