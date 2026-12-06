<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Contacts\ImportContactRequest;
use App\Http\Requests\Contacts\StoreContactRequest;
use App\Http\Requests\Contacts\UpdateContactRequest;
use App\Models\Activity;
use App\Models\Contact;
use App\Services\Activities\PolicyAuthorisationService as ActivityPolicyAuthorisationService;
use App\Services\Contacts\DuplicateDetectionService;
use App\Services\Contacts\ManagementService;
use App\Services\Contacts\MergeService;
use App\Services\Contacts\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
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
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            Contact::class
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
            'Contacts/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new contact.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Contact::class
        );

        return Inertia::render(
            'Contacts/Create',
            $this->query->getFormData()
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreContactRequest.
     */
    public function store(StoreContactRequest $request): JsonResponse|RedirectResponse
    {
        $contact = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($contact, 201);
        }

        return redirect()
            ->route(
                'contacts.show',
                $contact->id
            )
            ->with(
                'success',
                'Contact created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Passes a single contact to the Contacts/Show Inertia page.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Contact $contact,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $contact
        );

        $data = $this->query->getById(
            $request->user(),
            $contact
        );

        return Inertia::render(
            'Contacts/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing contact.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Contact $contact,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $contact
        );

        $data = $this->query->getById(
            $request->user(),
            $contact
        );

        return Inertia::render(
            'Contacts/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateContactRequest.
     */
    public function update(
        UpdateContactRequest $request,
        Contact $contact
    ): JsonResponse|RedirectResponse {
        $contact = $this->management->update(
            $request,
            $contact
        );

        if ($request->wantsJson()) {
            return response()->json($contact);
        }

        return redirect()
            ->route(
                'contacts.show',
                $contact->id
            )
            ->with(
                'success',
                'Contact updated.'
            );
    }

    /**
     * Soft delete a contact.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Contact $contact
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $contact
        );

        $this->management->destroy(
            $contact,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contacts.index')
            ->with(
                'success',
                'Contact deleted.'
            );
    }

    /**
     * Restore a soft-deleted contact.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $contact = Contact::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $contact
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contacts.index')
            ->with(
                'success',
                'Contact restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted contact.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $contact = Contact::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $contact
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('contacts.index')
            ->with(
                'success',
                'Contact permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple contacts.
     *
     * Authorises each contact individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Contact::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Contact $contact) => $this->authorize('delete', $contact)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contacts.index')
            ->with(
                'success',
                count($result['deleted']).' contacts deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted contacts.
     *
     * Authorises each contact individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Contact::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Contact $contact) => $this->authorize('restore', $contact)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contacts.index')
            ->with(
                'success',
                count($result['restored']).' contacts restored.'
            );
    }

    /**
     * Get the list of selectable "owner" options for a given contactable type.
     *
     * Authorises via the 'create' policy, as the options are only needed
     * when building a contact. The type is cast to a string so an array
     * query parameter cannot reach the QueryService.
     */
    public function contactableOptions(Request $request): JsonResponse
    {
        $this->authorize(
            'create',
            Contact::class
        );

        $options = $this->query->getContactableOptions(
            $request->string('type')->toString()
        );

        return response()->json($options);
    }

    /**
     * Display likely duplicate contact pairs for review.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function duplicates(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            Contact::class
        );

        $candidates = $this->duplicateDetection->findCandidates()
            ->map(fn (array $pair) => [
                'contact' => [
                    'id' => $pair['contact']->id,
                    'contactable_name' => data_get($pair['contact'], 'contactable.name'),
                    'email' => $pair['contact']->email,
                    'phone' => $pair['contact']->phone,
                ],
                'duplicate' => [
                    'id' => $pair['duplicate']->id,
                    'contactable_name' => data_get($pair['duplicate'], 'contactable.name'),
                    'email' => $pair['duplicate']->email,
                    'phone' => $pair['duplicate']->phone,
                ],
                'reason' => $pair['reason'],
            ]);

        return Inertia::render(
            'Contacts/Duplicates',
            [
                'candidates' => $candidates,
                'permissions_meta' => [
                    'can_merge' => $request->user()->can('merge contacts'),
                ],
            ]
        );
    }

    /**
     * Merge the duplicate contact into the given survivor.
     *
     * Authorises via the 'merge' policy on both records before
     * proceeding.
     */
    public function merge(
        Contact $contact,
        Contact $duplicate,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'merge',
            $contact
        );

        $this->authorize(
            'merge',
            $duplicate
        );

        $survivor = $this->mergeService->merge(
            $contact,
            $duplicate,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json($survivor);
        }

        return redirect()
            ->route(
                'contacts.show',
                $survivor->id
            )
            ->with(
                'success',
                'Contacts merged.'
            );
    }

    /**
     * Import contacts from an uploaded CSV file.
     *
     * Authorisation is handled by ImportContactRequest::authorize().
     */
    public function import(ImportContactRequest $request): JsonResponse|RedirectResponse
    {
        $result = $this->management->import($request);

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('contacts.index')
            ->with(
                'import_result',
                $result
            );
    }

    /**
     * Export contacts matching the current filters as a CSV download.
     *
     * Authorises via the 'export' policy before proceeding.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize(
            'export',
            Contact::class
        );

        return $this->management->export(
            $request->only([
                'search',
                'trashed',
            ])
        );
    }

    /**
     * Parse and validate an uploaded CSV, returning a per-row preview
     * without persisting anything.
     *
     * Authorisation is handled by ImportContactRequest::authorize().
     */
    public function importPreview(ImportContactRequest $request): JsonResponse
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
            Contact::class
        );

        $request->validate([
            'token' => [
                'required',
                'uuid',
            ],
        ]);

        try {
            $result = $this->management->importer()->commit(
                $request->input('token'),
                $request->user()->id
            );
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()
            ->json($result);
    }
}