<?php

namespace App\Http\Controllers;

use App\Http\Resources\LocationOptionResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\PosMachineOptionResource;
use App\Http\Resources\SaleDetailResource;
use App\Http\Resources\SaleListResource;
use App\Models\PosMachine;
use App\Models\Sale;
use App\Models\SaleReturnItem;
use App\Services\Business\PaymentMethodService;
use App\Services\Business\ReceiptTemplateService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function __construct(
        private readonly PaymentMethodService $paymentMethods,
        private readonly ReceiptTemplateService $receiptTemplates,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'location_id' => ['nullable', 'integer'],
            'pos_machine_id' => ['nullable', 'integer'],
        ]);
        $locations = $request->user()->accessibleLocations();
        $locationId = isset($filters['location_id']) ? (int) $filters['location_id'] : null;
        if ($locationId !== null && ! $locations->contains('id', $locationId)) {
            $locationId = null;
        }
        $filters['location_id'] = $locationId;

        $machines = PosMachine::query()->atLocations($locations->modelKeys())->orderBy('name')->get();
        $machineId = isset($filters['pos_machine_id']) ? (int) $filters['pos_machine_id'] : null;
        if ($machineId !== null && ! $machines->contains(fn (PosMachine $machine): bool => $machine->id === $machineId && $machine->location_id === $locationId)) {
            $machineId = null;
        }
        $filters['pos_machine_id'] = $machineId;

        $paginator = Sale::query()
            ->withHistoryDetails()
            ->search($filters['search'] ?? null)
            ->localDateBetween('completed_at', $filters['from'] ?? null, $filters['to'] ?? null)
            ->paidWith($filters['payment_method'] ?? null)
            ->atLocation($locationId)
            ->onMachine($machineId)
            ->latest('completed_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('sales/Index', [
            'sales' => Paginated::make($paginator, SaleListResource::class),
            'filters' => $filters,
            'locations' => LocationOptionResource::collection($locations)->resolve($request),
            'machines' => PosMachineOptionResource::collection($machines)->resolve($request),
            'payment_method_options' => $this->paymentMethods->filterOptions(),
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        $sale->load(['items.returnItems', 'cashier', 'location', 'payments', 'shift', 'firstReceipt', 'returns.processor', 'returns.items.saleItem']);

        return Inertia::render('sales/Show', [
            'dispositionOptions' => SaleReturnItem::dispositionOptions(),
            'receipt' => $this->receiptTemplates->resolve($sale->location),
            'sale' => SaleDetailResource::make($sale)->resolve($request),
        ]);
    }
}
