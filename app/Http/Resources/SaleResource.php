<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'sale_date'             => $this->sale_date->toDateString(),
            'daily_client_sequence' => $this->daily_client_sequence,
            'total'                 => $this->total,
            'client'                => new ClientResource($this->whenLoaded('client')),
            'items'                 => SaleItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
