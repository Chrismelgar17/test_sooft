<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'name'                  => $this->name,
            'description'           => $this->description,
            'price'                 => $this->price,
            'is_available'          => $this->is_available,
            'depends_on_product_id' => $this->depends_on_product_id,
            'depends_on_product'    => $this->whenLoaded(
                'dependsOnProduct',
                fn () => $this->dependsOnProduct ? new ProductResource($this->dependsOnProduct) : null,
            ),
            'created_at'            => $this->created_at,
            'updated_at'            => $this->updated_at,
        ];
    }
}
