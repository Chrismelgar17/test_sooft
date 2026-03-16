<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'item_type'  => $this->item_type,
            'item_id'    => $this->item_id,
            'name'       => $this->itemable?->name,
            'quantity'   => $this->quantity,
            'unit_price' => $this->unit_price,
            'subtotal'   => $this->quantity * $this->unit_price,
        ];
    }
}
