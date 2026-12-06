<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Companies\ImportCompanyRequest;
use App\Http\Requests\Companies\StoreCompanyRequest;
use App\Http\Requests\Companies\UpdateCompanyRequest;
use App\Models\Activity;
use App\Models\Company;
use App\Services\Activities\PolicyAuthorisationService as ActivityPolicyAuthorisationService;
use App\Services\Companies\DuplicateDetectionService;
use App\Services\Companies\ManagementService;
use App\Services\Companies\MergeService;
use App\Services\Companies\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly DuplicateDetectionService $duplicateDetection,
        protected readonly MergeService $mergeService,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * Passes paginated companies to the Companies/Index Inertia page.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            Company::class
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
            'Companies/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new company.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Company::class
        );

        $data = $this->query->getFormData();

        return Inertia::render(
            'Companies/Create',
            $data
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation is handled upstream by StoreCompanyRequest.
     *
     * After storing, an audit log entry is written against the
     * authenticated user.
     */
    public function store(StoreCompanyRequest $request): JsonResponse|RedirectResponse
    {
        $company = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($company, 201);
        }

        return redirect()
            ->route(
                'companies.show',
                $company->id
            );
    }

    /**
     * Display the specified resource.
     *
     * Passes a single company to the Companies/Show Inertia page.
     *
     * Authorises via the 'view' and 'access' policies before rendering.
     */
    public function show(
        Company $company,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $company
        );

        $data = $this->query->getById(
            $request->user(),
            $company
        );

        $data['activity_permissions_meta'] = [
            'can_create' => $request->user()->can('create', Activity::class),
            'can_export' => app(ActivityPolicyAuthorisationService::class)->canExport($request->user(), $company->id),
        ];

        $data['interaction_log_permissions_meta'] = [
            'can_create' => $request->user()->can('create interaction logs'),
        ];

        $data = array_merge(
            $data,
            $this->query->getRelatedSummaries($company)
        );

        return Inertia::render(
            'Companies/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing company.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Company $company,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $company
        );

        $data = $this->query->getById(
            $request->user(),
            $company
        );

        return Inertia::render(
            'Companies/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation is handled upstream by UpdateCompanyRequest, which also
     * implicitly authorises the operation via its authorize() method.
     *
     * After updating, an audit log entry is written against the authenticated
     * user.
     */
    public function update(
        UpdateCompanyRequest $request,
        Company $company
    ): JsonResponse|RedirectResponse {
        $company = $this->management->update(
            $request,
            $company
        );

        if ($request->wantsJson()) {
            return response()->json($company);
        }

        return redirect()
            ->route(
                'companies.show',
                $company->id
            );
    }

    /**
     * Remove the specified resource from storage.
     *
     * Authorises via the 'delete' policy before proceeding.
     *
     * The audit log entry is written before the deletion so that the
     * company instance is still fully accessible during logging.
     */
    public function destroy(
        Request $request,
        Company $company
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $company
        );

        $this->management->destroy(
            $company,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('companies.index');
    }

    /**
     * Restore a soft-deleted company.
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
        $company = Company::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $company
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('companies.index');
    }

    /**
     * Permanently delete a soft-deleted company.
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
        $company = Company::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $company
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if (request()->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()->route('companies.index');
    }

    /**
     * Bulk soft-delete multiple companies.
     *
     * Authorises each company individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Company::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Company $company) => $this->authorize('delete', $company)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('companies.index');
    }

    /**
     * Bulk restore multiple soft-deleted companies.
     *
     * Authorises each company individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Company::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Company $company) => $this->authorize('restore', $company)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('companies.index');
    }

    /**
     * Import companies from an uploaded CSV file.
     *
     * Authorisation is handled by ImportCompanyRequest::authorize().
     */
    public function import(ImportCompanyRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('companies.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export companies matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        $this->authorize(
            'export',
            Company::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
            ])
        );
    }

    /**
     * Display likely duplicate company pairs for review.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function duplicates(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            Company::class
        );

        $candidates = $this->duplicateDetection->findCandidates()
            ->map(fn (array $pair) => [
                'company' => [
                    'id' => $pair['company']->id,
                    'name' => $pair['company']->name,
                    'email' => $pair['company']->email,
                    'phone' => $pair['company']->phone,
                ],
                'duplicate' => [
                    'id' => $pair['duplicate']->id,
                    'name' => $pair['duplicate']->name,
                    'email' => $pair['duplicate']->email,
                    'phone' => $pair['duplicate']->phone,
                ],
                'reason' => $pair['reason'],
            ]);

        return Inertia::render('Companies/Duplicates', [
            'candidates' => $candidates,
            'permissions_meta' => [
                'can_merge' => $request->user()->can('merge companies'),
            ],
        ]);
    }

    /**
     * Merge the duplicate company into the given survivor.
     *
     * Authorises via the 'merge' policy on both records before
     * proceeding.
     */
    public function merge(
        Company $company,
        Company $duplicate,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'merge',
            $company
        );
        $this->authorize(
            'merge',
            $duplicate
        );

        $survivor = $this->mergeService->merge(
            $company,
            $duplicate,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($survivor);
        }

        return redirect()
            ->route(
                'companies.show',
                $survivor->id
            );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportCompanyRequest::authorize().
     */
    public function importPreview(ImportCompanyRequest $request): JsonResponse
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
                $request->user()->id
            ),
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
            Company::class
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
