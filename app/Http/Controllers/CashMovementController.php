<?php

namespace App\Http\Controllers;

use App\Http\Requests\CashMovementIndexRequest;
use App\Http\Resources\CashMovementListResource;
use App\Http\Resources\LocationOptionResource;
use App\Http\Resources\Paginated;
use App\Models\CashMovement;
use Inertia\Inertia;
use Inertia\Response;

class CashMovementController extends Controller
{
    public function index(CashMovementIndexRequest $request): Response
    {
        $filters = $request->filters();
        $paginator = CashMovement::query()
            ->with('shift')
            ->atLocation($filters['location_id'])
            ->ofType($filters['type'])
            ->search($filters['search'])
            ->occurredBetweenLocalDays($filters['from'], $filters['to'])
            ->orderByDesc('occurred_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('cash-movements/Index', [
            'movements' => Paginated::make($paginator, CashMovementListResource::class),
            'filters' => $filters,
            'locations' => LocationOptionResource::collection($request->locations())->resolve($request),
        ]);
    }
}
