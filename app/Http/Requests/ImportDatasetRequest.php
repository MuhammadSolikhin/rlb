<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ImportDatasetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // CSV sering terdeteksi sebagai text/plain, sehingga "txt" ikut diizinkan pada mimes,
            // sementara ekstensi file tetap dibatasi xlsx/xls/csv.
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,xls,csv', 'mimes:xlsx,xls,csv,txt'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file dataset terlebih dahulu.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
            'file.extensions' => 'Format file harus .xlsx, .xls, atau .csv.',
            'file.mimes' => 'Isi file tidak sesuai format .xlsx, .xls, atau .csv.',
        ];
    }
}
