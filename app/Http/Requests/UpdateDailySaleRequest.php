<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDailySaleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date', Rule::unique('daily_sales', 'date')->ignore($this->route('daily_sale'))],
            'total_portions' => 'required|integer|min:0',   // X1
            'total_customers' => 'required|integer|min:0',  // X2
            'total_sales' => 'nullable|numeric|min:0',      // informasi (Rp)
        ];
    }
}
