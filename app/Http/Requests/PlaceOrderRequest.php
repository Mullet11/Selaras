<?php

namespace App\Http\Requests;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Order::class);
    }

    public function rules(): array
    {
        return [
            'marketplace_id' => ['required', 'integer', Rule::exists('marketplaces', 'id')->where('is_active', true)],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000'],
            // Dibuat di form (UUID) untuk mencegah pesanan ganda saat tombol diklik dua kali
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_id.required' => 'Pilih produk.',
            'items.*.product_id.exists' => 'Produk tidak ditemukan atau sudah diarsipkan.',
            'items.*.qty.min' => 'Jumlah harus lebih dari 0.',
            'items.*.qty.integer' => 'Jumlah harus bilangan bulat.',
        ];
    }

    public function attributes(): array
    {
        return ['marketplace_id' => 'Toko'];
    }
}
