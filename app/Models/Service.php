<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'description', 'price', 'is_available', 'depends_on_product_id'];

    protected $casts = [
        'is_available' => 'boolean',
    ];

    /**
     * Optional product that controls this service's availability.
     */
    public function dependsOnProduct()
    {
        return $this->belongsTo(Product::class, 'depends_on_product_id');
    }

    /**
     * A service is sellable when:
     *  - its own is_available flag is true, AND
     *  - if it depends on a product, that product has stock > 0.
     */
    public function isAvailable(): bool
    {
        if (!$this->is_available) {
            return false;
        }

        if ($this->depends_on_product_id !== null) {
            $product = $this->dependsOnProduct;
            if (!$product || $product->stock <= 0) {
                return false;
            }
        }

        return true;
    }
}
