<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Deals\ImportDealRequest;
use App\Http\Requests\Deals\StoreDealRequest;
use App\Http\Requests\Deals\UpdateDealRequest;
use App\Http\Requests\DealStages\UpdateDealStageRequest;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Services\Activities\PolicyAuthorisationService as ActivityPolicyAuthorisationService;
use App\Services\Deals\FormatterService;
use App\Services\Deals\ManagementService;
use App\Services\Deals\PipelineStageUpdaterService;
use App\Services\Deals\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DealController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly PipelineStageUpdaterService $pipelineStageUpdaterService,
        protected readonly FormatterService $formatterService,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * Passes paginated deals to the Deal/Index Inertia page.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            Deal::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'sort_by',
                'sort_direction',
                'trashed',
                'per_page',
            ])
        );

        return Inertia::render(
            'Deals/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new deal.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Deal::class
        );

        $data = $this->query->getFormData();

        return Inertia::render(
            'Deals/Create',
            $data
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation is handled upstream by StoreIndustryRequest.
     *
     * After storing, an audit log entry is written against the
     * authenticated user.
     */
    public function store(StoreDealRequest $request): JsonResponse|RedirectResponse
    {
        $deal = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($deal, 201);
        }

        return redirect()
            ->route(
                'deals.show',
                $deal->id
            );
    }

    /**
     * Display the specified resource.
     *
     * Passes a single deal to the Deal/Show Inertia page.
     *
     * Authorises via the 'view' and 'access' policies before rendering.
     */
    public function show(
        Deal $deal,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $deal
        );

        $data = $this->query->getById(
            $request->user(),
            $deal
        );

        $data['activity_permissions_meta'] = [
            'can_create' => $request->user()->can('create', Activity::class),
            'can_export' => app(ActivityPolicyAuthorisationService::class)->canExport($request->user(), $deal->id),
        ];

        $data['interaction_log_permissions_meta'] = [
            'can_create' => $request->user()->can('create interaction logs'),
        ];

        return Inertia::render(
            'Deals/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing deal.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Deal $deal,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $deal
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $deal
            ),
            $this->query->getFormData()
        );

        return Inertia::render(
            'Deals/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation is handled upstream by UpdateIndustryRequest, which also
     * implicitly authorises the operation via its authorize() method.
     *
     * After updating, an audit log entry is written against the authenticated
     * user.
     */
    public function update(
        UpdateDealRequest $request,
        Deal $deal
    ): JsonResponse|RedirectResponse {
        $deal = $this->management->update(
            $request,
            $deal
        );

        if ($request->wantsJson()) {
            return response()->json($deal);
        }

        return redirect()
            ->route(
                'deals.show',
                $deal->id
            );
    }

    /**
     * Remove the specified resource from storage.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * The audit log entry is written before the deletion so that the
     * deal instance is still fully accessible during logging.
     */
    public function destroy(
        Request $request,
        Deal $deal
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $deal
        );

        $this->management->destroy(
            $deal,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('deals.index');
    }

    /**
     * Restore a soft-deleted deal.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     *
     * Authorises via the 'restore' policy before proceeding.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $deal = Deal::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $deal
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('deals.index');
    }

    /**
     * Permanently delete a soft-deleted deal.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     *
     * Authorises via the 'forceDelete' policy before proceeding.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $deal = Deal::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $deal
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('deals.index');
    }

    /**
     * Bulk soft-delete multiple deals.
     *
     * Authorises each deal individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Deal::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Deal $deal) => $this->authorize('delete', $deal)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('deals.index');
    }

    /**
     * Bulk restore multiple soft-deleted deals.
     *
     * Authorises each deal individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Deal::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Deal $deal) => $this->authorize('restore', $deal)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('deals.index');
    }

    /**
     * Import deals from an uploaded CSV file.
     *
     * Authorisation is handled by ImportDealRequest::authorize().
     */
    public function import(ImportDealRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('deals.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export deals matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Deal::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
            ])
        );
    }

    /**
     * Display the Kanban board for the deal's pipeline.
     */
    public function board(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            Deal::class
        );

        $pipelineId = $request->integer('pipeline_id') ?: Pipeline::query()->value('id');

        $pipeline = Pipeline::query()
            ->with(array_map(
                static fn (string $relation): string => 'stages.deals.'.$relation,
                FormatterService::RELATIONS,
            ))
            ->findOrFail($pipelineId);

        $stages = $pipeline->stages->map(fn (PipelineStage $stage) => [
            'id' => $stage->id,
            'title' => $stage->title,
            'deals' => $stage->deals->map(
                fn (Deal $deal) => $this->formatterService->format($deal)
            ),
        ]);

        return Inertia::render('Deals/Board', [
            'pipelineId' => $pipeline->id,
            'pipelineName' => $pipeline->title,
            'stages' => $stages,
        ]);
    }

    /**
     * Move the deal to a different pipeline stage.
     */
    public function updateStage(
        UpdateDealStageRequest $request,
        Deal $deal
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'updateStage',
            $deal
        );

        $deal = $this->pipelineStageUpdaterService->move(
            $deal,
            $request->validated('stage_id'),
            $request->user()->id
        );

        if ($request->wantsJson()) {
            return response()->json(
                $this->formatterService->format(
                    $deal->loadMissing(FormatterService::RELATIONS)
                )
            );
        }

        return redirect()
            ->route('deals.board')
            ->with(
                'success',
                'Deal stage updated.'
            );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportDealRequest::authorize().
     */
    public function importPreview(ImportDealRequest $request): JsonResponse
    {
        $importer = $this->management->importer();
        $token = $importer->storeUpload(
            $request->file('file'),
            $request->user()->id
        );

        return response()->json([
            'token' => $token,
            ...$importer->preview(
                $token,
                $request->user()->id),
        ]);
    }

    /**
     * Commit a previously previewed import, persisting valid rows only.
     *
     * Authorises via the 'import' policy before proceeding.
     */
    public function importCommit(Request $request): JsonResponse
    {
        $this->authorize(
            'import',
            Deal::class
        );

        $request->validate([
            'token' => [
                'required',
                'uuid',
            ],
        ]);

        return response()->json(
            $this->management->importer()->commit(
                $request->input('token'),
                $request->user()->id
            )
        );
    }
}
