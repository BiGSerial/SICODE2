<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
    ];

    public function Subcategories()
    {
        return $this->hasMany(Subcategory::class);
    }

    /** Atividades (quem recebe o RI) em que a categoria vale; nenhuma marcada = todas. */
    public function Services()
    {
        return $this->belongsToMany(Service::class, 'category_service', 'category_id', 'service_id', 'id', 'uuid');
    }

    public function scopeForActivity($query, string $serviceId)
    {
        return $query->where(fn ($q) => $q->whereDoesntHave('Services')->orWhereHas('Services', fn ($s) => $s->where('services.uuid', $serviceId)));
    }

}
