<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Laporan + ekspor CSV untuk Owner dan Admin Gudang (design.md §8.10). */
class ReportController extends Controller
{
    /** Rentang maksimum agar ekspor tidak terlalu berat. */
    private const MAX_DAYS = 366;

    public function __construct(private ReportService $reports)
    {
    }

    public function index(Request $request): Response
    {
        [$type, $from, $to] = $this->filters($request);

        return Inertia::render('Reports/Index', [
            'types' => collect($this->reports->typesFor($request->user()))->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'filters' => ['type' => $type, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'headers' => $this->reports->headers($type),
            'rows' => $this->reports->preview($type, $from, $to),
            'total' => $this->reports->count($type, $from, $to),
            'previewLimit' => ReportService::PREVIEW_ROWS,
            'usesDateRange' => $type !== 'stock',
            // Laporan Penjualan: ringkasan seluruh rentang + tabel per produk (desain Figma)
            'salesSummary' => $type === 'sales' ? $this->reports->salesSummary($from, $to) : null,
            'productSales' => $type === 'sales'
                ? ['headers' => $this->reports->productSalesHeaders(), 'rows' => $this->reports->productSales($from, $to)]
                : null,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$type, $from, $to] = $this->filters($request);

        // Penjualan bisa diekspor per hari × toko (bawaan) atau per produk (?group=product)
        $group = $request->validate(['group' => ['nullable', 'in:day,product']])['group'] ?? null;
        $byProduct = $type === 'sales' && $group === 'product';
        $name = $byProduct ? 'sales-produk' : $type;

        $filename = sprintf('selaras-%s-%s.csv', $name, $type === 'stock' ? now()->format('Ymd') : $from->format('Ymd').'-'.$to->format('Ymd'));
        $headers = $byProduct ? $this->reports->productSalesHeaders() : $this->reports->headers($type);

        return response()->streamDownload(function () use ($type, $from, $to, $headers, $byProduct) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
            fputcsv($out, $headers, ';');

            $write = function (array $row) use ($out) {
                fputcsv($out, array_map([$this, 'safeCell'], $row), ';');
            };

            if ($byProduct) {
                array_map($write, $this->reports->productSales($from, $to));
            } else {
                $this->reports->each($type, $from, $to, $write);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: string, 1: Carbon, 2: Carbon} */
    private function filters(Request $request): array
    {
        Gate::authorize('view-reports');

        $types = array_keys($this->reports->typesFor($request->user()));

        // Jenis "movements" untuk Admin Gudang ditolak 403, bukan sekadar disembunyikan
        if ($request->filled('type') && ! in_array($request->input('type'), $types, true)
            && in_array($request->input('type'), ['sales', 'movements', 'stock'], true)) {
            abort(403, 'Laporan ini hanya untuk Owner.');
        }

        $data = $request->validate([
            'type' => ['nullable', Rule::in($types)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : $to->copy()->subDays(6)->startOfDay();

        if ($from->diffInDays($to) > self::MAX_DAYS) {
            $from = $to->copy()->subDays(self::MAX_DAYS)->startOfDay();
        }

        return [$data['type'] ?? 'sales', $from, $to];
    }

    /** Cegah CSV injection: teks yang diawali = + - @ dibuka Excel sebagai rumus. */
    public function safeCell(string|int $value): string|int
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
