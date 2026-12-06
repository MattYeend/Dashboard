<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Backups\CreateBackupRequest;
use App\Http\Requests\Backups\ImportBackupRequest;
use App\Services\Backups\BackupManagementService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly BackupManagementService $backups,
    ) {}

    /**
     * Display a listing of available backups.
     *
     * Authorises via the 'view backups' permission before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize('view backups');

        $user = $request->user();

        return Inertia::render(
            'Backups/Index',
            [
                'backups' => $this->backups->list(),
                'permissions' => [
                    'can_create' => $user->can('create backups'),
                    'can_restore' => $user->can('restore backups'),
                    'can_delete' => $user->can('delete backups'),
                    'can_import' => $user->can('import backups'),
                    'can_export' => $user->can('export backups'),
                ],
            ]
        );
    }

    /**
     * Trigger a new backup run.
     *
     * Validation and authorisation are handled upstream by
     * CreateBackupRequest.
     */
    public function store(CreateBackupRequest $request): RedirectResponse
    {
        $this->backups->create(
            $request->user(),
            (bool) $request->validated('only_db', false)
        );

        return back()
            ->with(
                'success',
                'Backup started.'
            );
    }

    /**
     * Upload a zip file to be stored as a backup.
     *
     * Validation and authorisation are handled upstream by
     * ImportBackupRequest.
     */
    public function upload(ImportBackupRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->backups->import(
            $request->user(),
            $request->file('file')
        );

        if ($request->wantsJson()) {
            return response()->json($result, 201);
        }

        return back()
            ->with(
                'success',
                'Backup imported.'
            );
    }

    /**
     * Download a backup.
     *
     * Authorises via the 'export backups' permission before proceeding.
     */
    public function download(
        Request $request,
        string $filename
    ): StreamedResponse {
        $this->authorize('export backups');

        return $this->backups->export(
            $request->user(),
            $this->disk(),
            $filename
        );
    }

    /**
     * Restore the database from a backup.
     *
     * Authorises via the 'restore backups' permission before proceeding.
     */
    public function restore(
        Request $request,
        string $filename
    ): RedirectResponse {
        $this->authorize('restore backups');

        $this->backups->restore(
            $request->user(),
            $this->disk(),
            $filename
        );

        return back()
            ->with(
                'success',
                'Database restored from backup.'
            );
    }

    /**
     * Delete a backup.
     *
     * Authorises via the 'delete backups' permission before proceeding.
     */
    public function destroy(
        Request $request,
        string $filename
    ): RedirectResponse {
        $this->authorize('delete backups');

        $this->backups->delete(
            $request->user(),
            $this->disk(),
            $filename
        );

        return redirect()
            ->route('backups.index')
            ->with(
                'success',
                'Backup deleted.'
            );
    }

    /**
     * Resolve the primary disk that backups are stored on.
     */
    private function disk(): string
    {
        return config('backup.backup.destination.disks')[0];
    }
}
