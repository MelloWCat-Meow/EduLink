<?php

namespace App\Http\Requests\Ortu;

use App\Enums\StatusPembayaran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KonfirmasiPembayaranRequest extends FormRequest
{
    /**
     * Ownership is checked by the route's "can:view,pembayaran".
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'hasil' => ['required', Rule::in([StatusPembayaran::Berhasil->value, StatusPembayaran::Gagal->value])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hasil.required' => 'Pilih konfirmasi atau gagalkan pembayaran.',
            'hasil.in' => 'Pilih konfirmasi atau gagalkan pembayaran.',
        ];
    }
}
