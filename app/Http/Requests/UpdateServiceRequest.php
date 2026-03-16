<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'                  => 'sometimes|required|string|max:255',
            'description'           => 'nullable|string',
            'price'                 => 'sometimes|required|numeric|min:0',
            'is_available'          => 'boolean',
            'depends_on_product_id' => 'nullable|exists:products,id',
        ];
    }
}
