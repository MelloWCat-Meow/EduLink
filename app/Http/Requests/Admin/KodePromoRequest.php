<?php

namespace App\Http\Requests\Admin;

use App\Models\KodePromo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Creating a code (with kode) or changing one (without: the code text is
 * fixed once made). Old orders keep the discount fixed on them either way.
 */
class KodePromoRequest extends FormRequest
{
    /**
     * Below 100%: an order always has something left to pay through the
     * payment page (pembayaran.jumlah must be above 0).
     */
    public const PERSEN_MAKS = 99;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('kode')) {
            $this->merge(['kode' => KodePromo::rapikan($this->input('kode'))]);
        }

        if ($this->input('kuota') === '') {
            $this->merge(['kuota' => null]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $aturan = [
            'persentase' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:'.self::PERSEN_MAKS],
            'kuota' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'berlaku_dari' => ['required', 'date_format:Y-m-d'],
            'berlaku_sampai' => ['required', 'date_format:Y-m-d', 'after_or_equal:berlaku_dari'],
        ];

        if ($this->route('promo') === null) {
            $aturan['kode'] = ['required', 'string', 'min:3', 'max:20', 'regex:/^[A-Z0-9]+$/', Rule::unique('kode_promo', 'kode')];
        }

        return $aturan;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var KodePromo|null $promo */
                $promo = $this->route('promo');

                if ($promo === null || $validator->errors()->has('kuota') || $this->input('kuota') === null) {
                    return;
                }

                $terpakai = $promo->jumlahTerpakai();

                if ((int) $this->input('kuota') < $terpakai) {
                    $validator->errors()->add('kuota', "Kuota tidak boleh di bawah pemakaian sekarang ({$terpakai} pesanan).");
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode.required' => 'Isi kode promo.',
            'kode.min' => 'Kode paling sedikit 3 karakter.',
            'kode.max' => 'Kode paling panjang 20 karakter.',
            'kode.regex' => 'Kode hanya boleh berisi huruf dan angka, tanpa spasi atau tanda baca.',
            'kode.unique' => 'Kode ini sudah ada. Pakai kode lain.',
            'persentase.required' => 'Isi persentase potongan.',
            'persentase.numeric' => 'Persentase harus berupa angka, misalnya 10 atau 7.5.',
            'persentase.decimal' => 'Paling banyak dua angka di belakang koma.',
            'persentase.min' => 'Persentase paling rendah 1.',
            'persentase.max' => 'Persentase paling tinggi '.self::PERSEN_MAKS.', supaya pesanan tetap dibayar lewat halaman pembayaran.',
            'kuota.integer' => 'Kuota harus angka bulat.',
            'kuota.min' => 'Kuota paling sedikit 1. Kosongkan untuk tanpa batas.',
            'kuota.max' => 'Kuota terlalu besar. Kosongkan untuk tanpa batas.',
            'berlaku_dari.required' => 'Isi tanggal mulai berlaku.',
            'berlaku_dari.date_format' => 'Tulis tanggal dengan format yang benar.',
            'berlaku_sampai.required' => 'Isi tanggal akhir berlaku.',
            'berlaku_sampai.date_format' => 'Tulis tanggal dengan format yang benar.',
            'berlaku_sampai.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
        ];
    }
}
