<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    protected $fillable = ['name', 'cause', 'description', 'image_path', 'asaas_wallet_id', 'goal_cents', 'active'];

    protected $casts = ['active' => 'boolean', 'goal_cents' => 'integer'];

    protected $attributes = ['active' => true];

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function imageUrl(): string
    {
        return asset($this->image_path ?: 'img/produtos/sem-foto.svg');
    }

    public function raisedCents(): int
    {
        return (int) $this->orders()->where('status', 'approved')->sum('total_cents');
    }
}
