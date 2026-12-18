<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Ubah data produk. Stok sengaja tidak ada di sini: stok hanya berubah lewat Stok Pusat atau pesanan. */
class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['sku' => strtoupper(trim((string) $this->input('sku')))]);
    }

    public function rules(): array
    {
        return [
            'sku' => [
                'required', 'string', 'regex:/^[A-Z0-9-]{3,30}$/',
                Rule::unique('products', 'sku')->ignore($this->route('product')),
            ],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:50'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:10000'],
            'marketplaces' => ['array'],
            'marketplaces.*' => ['integer', Rule::exists('marketplaces', 'id')],
            // Foto opsional: hanya JPG/PNG/WebP (tanpa SVG/GIF), maks 2 MB dan 4000×4000 px
            'image' => [
                'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
                'max:2048', 'dimensions:max_width=4000,max_height=4000',
            ],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.regex' => 'SKU hanya boleh huruf besar, angka, dan tanda -, panjang 3–30 karakter.',
            'image.mimes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'image.mimetypes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            'image.max' => 'Ukuran foto maksimal 2 MB.',
            'image.dimensions' => 'Ukuran foto maksimal 4000 × 4000 piksel.',
        ];
    }

    public function attributes(): array
    {
        return ['marketplaces' => 'Toko', 'image' => 'Foto produk'];
    }
}
