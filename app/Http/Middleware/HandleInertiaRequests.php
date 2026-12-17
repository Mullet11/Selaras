<?php

namespace App\Http\Middleware;

use App\Models\Order;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Data yang dikirim ke setiap halaman.
     * Hanya kirim yang perlu: tanpa email, password, atau token (tech.md §8.1, S14).
     * Flag `can` hanya untuk menyembunyikan menu; pengamanan tetap di Policy server.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                ] : null,
                'can' => $user ? [
                    'manageProducts' => $user->can('create', Product::class),
                    'manageStock' => $user->can('restock', Stock::class),
                    'cancelOrders' => $user->can('cancel', Order::class),
                    'viewAudit' => $user->can('viewAny', StockMovement::class),
                    'manageUsers' => $user->can('viewAny', User::class),
                    'viewReports' => $user->can('view-reports'),
                    'oversellTest' => $user->can('oversell-test'),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
