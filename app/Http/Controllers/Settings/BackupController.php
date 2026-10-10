<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\DatabaseBackupResource;
use App\Http\Resources\Paginated;
use App\Models\DatabaseBackup;
use App\Services\Business\DatabaseBackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function __construct(private readonly DatabaseBackupService $backups) {}

    public function index(): Response
    {
        return Inertia::render('settings/Backup', [
            'backups' => Paginated::make(
                DatabaseBackup::query()->with('creator')->latest('id')->paginate(10),
                DatabaseBackupResource::class,
            ),
            'unavailableReason' => $this->backups->unavailableReason(),
        ]);
    }

    public function download(Request $request): StreamedResponse|RedirectResponse
    {
        $reason = $this->backups->unavailableReason();
        if ($reason !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $reason]);

            return to_route('backup.index');
        }

        $backup = $this->backups->start($request->user());

        return response()->streamDownload(
            fn () => $this->backups->stream($backup, function (string $sql): void {
                echo $sql;
            }),
            $backup->file_name,
            ['Content-Type' => 'application/sql; charset=UTF-8'],
        );
    }
}
