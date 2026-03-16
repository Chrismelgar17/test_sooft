<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'client_id'            => 'required|exists:clients,id',
            'sale_date'            => 'nullable|date',
            'items'                => 'required|array|min:1',
            'items.*.item_type'    => 'required|in:product,service',
            'items.*.item_id'      => 'required|integer|min:1',
            'items.*.quantity'     => 'required|integer|min:1',
        ];
    }
}
