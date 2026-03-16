<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'description', 'price', 'stock'];

    /**
     * Services that depend on the availability of this product.
     */
    public function dependentServices()
    {
        return $this->hasMany(Service::class, 'depends_on_product_id');
    }

    /**
     * Check whether this product is available for sale (has stock).
     */
    public function isAvailable(): bool
    {
        return $this->stock > 0;
    }
}
