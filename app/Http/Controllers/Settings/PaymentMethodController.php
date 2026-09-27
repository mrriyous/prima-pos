<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StorePaymentMethodRequest;
use App\Http\Requests\Settings\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Services\Business\PaymentMethodService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    public function __construct(private readonly PaymentMethodService $paymentMethods) {}

    public function index(): Response
    {
        return Inertia::render('settings/PaymentMethods', [
            'methods' => $this->paymentMethods->forSettings(),
        ]);
    }

    public function store(StorePaymentMethodRequest $request): RedirectResponse
    {
        /** @var array{name: string, code?: string|null, is_active?: bool, sort_order?: int, fields?: list<array{label: string, required?: bool, key?: string|null}>} $data */
        $data = $request->validated();
        $this->paymentMethods->create($request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Metode pembayaran berhasil ditambahkan.']);

        return to_route('payment-methods.index');
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        /** @var array{name: string, is_active: bool, sort_order?: int, fields?: list<array{label: string, required?: bool, key?: string|null}>} $data */
        $data = $request->validated();
        $this->paymentMethods->update($request->user(), $paymentMethod, $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Metode pembayaran berhasil disimpan.']);

        return to_route('payment-methods.index');
    }

    public function destroy(PaymentMethod $paymentMethod): RedirectResponse
    {
        $this->paymentMethods->delete(request()->user(), $paymentMethod);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Metode pembayaran berhasil dihapus.']);

        return to_route('payment-methods.index');
    }
}
