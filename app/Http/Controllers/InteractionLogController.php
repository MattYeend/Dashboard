<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\InteractionLogs\StoreInteractionLogRequest;
use App\Http\Requests\InteractionLogs\UpdateInteractionLogRequest;
use App\Models\InteractionLog;
use App\Services\InteractionLogs\ManagementService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InteractionLogController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
    ) {}

    /**
     * Store a newly created interaction log in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreInteractionLogRequest.
     */
    public function store(
        StoreInteractionLogRequest $request
    ): JsonResponse|RedirectResponse {
        $formattedLog = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Interaction logged successfully.',
                'interaction_log' => $formattedLog,
            ], 201);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Interaction logged successfully.'
            );
    }

    /**
     * Update the specified interaction log in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateInteractionLogRequest.
     */
    public function update(
        UpdateInteractionLogRequest $request,
        InteractionLog $interactionLog
    ): JsonResponse|RedirectResponse {
        $formattedLog = $this->management->update(
            $request,
            $interactionLog
        );

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Interaction log updated successfully.',
                'interaction_log' => $formattedLog,
            ]);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Interaction log updated successfully.'
            );
    }

    /**
     * Soft delete an interaction log.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        InteractionLog $interactionLog
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $interactionLog
        );

        $this->management->delete(
            $interactionLog,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Interaction log deleted successfully.',
            ]);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Interaction log deleted successfully.'
            );
    }

    /**
     * Permanently delete a soft-deleted interaction log.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function forceDelete(
        Request $request,
        int $id
    ): JsonResponse|RedirectResponse {
        $interactionLog = InteractionLog::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $interactionLog
        );

        $this->management->forceDelete(
            $interactionLog,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Interaction log permanently deleted.',
            ]);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Interaction log permanently deleted.'
            );
    }
}
