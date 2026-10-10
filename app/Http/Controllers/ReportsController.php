<?php

namespace App\Http\Controllers;

use App\Contracts\Reports\ReportContract;
use App\Data\ReportMaster;
use App\Http\Requests\ReportRequest;
use App\Http\Resources\LocationOptionResource;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('reports/Index', [
            'reports' => array_map(fn (array $report): array => Arr::except($report, 'service'), ReportMaster::all()),
            'categories' => ReportMaster::categories(),
        ]);
    }

    public function show(ReportRequest $request, string $reportSlug): Response
    {
        $definition = ReportMaster::find($reportSlug);
        abort_if($definition === null, 404);

        $filters = $request->reportFilters();
        $service = app($definition['service']);
        abort_unless($service instanceof ReportContract, 500);

        return Inertia::render('reports/Show', [
            'report' => Arr::except($definition, 'service'),
            'filters' => Arr::except($filters, ['location_ids', 'location_label']),
            'locations' => LocationOptionResource::collection($request->locations())->resolve($request),
            'payload' => $service->run($filters),
        ]);
    }

    public function export(ReportRequest $request, string $reportSlug): StreamedResponse
    {
        $definition = ReportMaster::find($reportSlug);
        abort_if($definition === null, 404);

        $filters = $request->reportFilters();
        $service = app($definition['service']);
        abort_unless($service instanceof ReportContract, 500);
        $payload = $service->run($filters);
        $filename = $reportSlug.'-'.$filters['from'].'-'.$filters['to'].'.csv';

        return response()->streamDownload(function () use ($payload): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            $columns = $payload['table']['columns'];
            fputcsv($output, array_column($columns, 'label'), ',', '"', '\\');
            foreach ($payload['table']['rows'] as $row) {
                fputcsv($output, array_map(fn (array $column): string => (string) ($row[$column['key']] ?? ''), $columns), ',', '"', '\\');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
