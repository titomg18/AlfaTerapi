<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PakaiVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'kursi_id' => ['required', 'integer', 'exists:kursis,id'],
            'durasi_opsi' => ['nullable', 'in:30,60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kursi_id.required' => 'Pilih kursi terlebih dahulu.',
            'kursi_id.exists' => 'Kursi tidak ditemukan.',
            'durasi_opsi.in' => 'Pilihan durasi terapi harus 30 menit atau 60 menit (1 jam).',
        ];
    }
}
