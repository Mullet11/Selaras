<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Product::class);
    }

    /** SKU dirapikan dulu: tanpa spasi di ujung, huruf besar. */
    protected function prepareForValidation(): void
    {
        $this->merge(['sku' => strtoupper(trim((string) $this->input('sku')))]);
    }

    public function rules(): array
    {
        return [
            // unique memeriksa semua baris, termasuk produk yang sudah diarsipkan
            'sku' => ['required', 'string', 'regex:/^[A-Z0-9-]{3,30}$/', Rule::unique('products', 'sku')],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:50'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:10000'],
            'initial_stock' => ['required', 'integer', 'min:0', 'max:10000'],
            'marketplaces' => ['array'],
            'marketplaces.*' => ['integer', Rule::exists('marketplaces', 'id')],
            // Foto opsional: hanya JPG/PNG/WebP (tanpa SVG/GIF), maks 2 MB dan 4000×4000 px
            'image' => [
                'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
                'max:2048', 'dimensions:max_width=4000,max_height=4000',
            ],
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
        return ['initial_stock' => 'Stok awal', 'marketplaces' => 'Toko', 'image' => 'Foto produk'];
    }
}
