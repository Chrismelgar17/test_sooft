<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    use HasFactory;

    protected $fillable = ['sale_id', 'item_type', 'item_id', 'quantity', 'unit_price'];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function itemable(): \Illuminate\Database\Eloquent\Relations\MorphTo
    {
        return $this->morphTo(name: 'item', type: 'item_type', id: 'item_id');
    }
}
