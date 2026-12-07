<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = ['name', 'description', 'image_path', 'price_cents', 'active'];

    protected $casts = ['active' => 'boolean', 'price_cents' => 'integer'];

    protected $attributes = ['active' => true];

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function imageUrl(): string
    {
        return asset($this->image_path ?: 'img/produtos/sem-foto.svg');
    }
}
