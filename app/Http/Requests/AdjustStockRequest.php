<?php

namespace App\Http\Requests;

use App\Models\Stock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustStockRequest extends FormRequest
{
    /** Pilihan alasan penyesuaian (design.md §8.4). */
    public const REASONS = ['Rusak/kedaluwarsa', 'Hilang', 'Salah hitung', 'Lainnya'];

    public function authorize(): bool
    {
        return $this->user()->can('adjust', Stock::class);
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'reason' => ['required', Rule::in(self::REASONS)],
            'note' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['quantity' => 'Stok baru', 'note' => 'Keterangan'];
    }
}
