<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkIdsRequest;
use App\Http\Requests\Organisations\BulkInviteOrganisationMembersRequest;
use App\Http\Requests\Organisations\InviteOrganisationMemberRequest;
use App\Http\Requests\Organisations\RequestOrganisationDeletionRequest;
use App\Http\Requests\Organisations\StoreOrganisationRequest;
use App\Http\Requests\Organisations\UpdateOrganisationRequest;
use App\Http\Requests\Organisations\UpdateOrganisationSettingsRequest;
use App\Models\Organisation;
use App\Models\OrganisationDataExport;
use App\Models\User;
use App\Services\Organisations\InvitationService;
use App\Services\Organisations\ManagementService;
use App\Services\Organisations\PolicyAuthorisationService;
use App\Services\Organisations\QueryService;
use App\Services\Plans\FormatterService;
use App\Services\Plans\SeatCalculatorService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganisationController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly InvitationService $invitations,
        protected readonly SeatCalculatorService $seatCalculator,
        protected readonly FormatterService $formatter,
        protected readonly PolicyAuthorisationService $authorisation,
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
            Organisation::class
        );

        $data = $this->query->getPaginated(
            $request->user(),
            $request->only([
                'search',
                'trashed',
                'sort_by',
                'sort_direction',
                'per_page',
            ])
        );

        return Inertia::render(
            'Organisations/Index',
            $data
        );
    }

    /**
     * Show the form for creating a new organisation.
     *
     * Authorises via the 'create' policy before rendering.
     */
    public function create(): Response
    {
        $this->authorize(
            'create',
            Organisation::class
        );

        return Inertia::render('Organisations/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * StoreOrganisationRequest.
     */
    public function store(StoreOrganisationRequest $request): JsonResponse|RedirectResponse
    {
        $organisation = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($organisation, 201);
        }

        return redirect()
            ->route(
                'organisations.show',
                $organisation->id
            )
            ->with(
                'success',
                'Organisation created.'
            );
    }

    /**
     * Display the specified resource.
     *
     * Authorises via the 'view' policy before rendering.
     */
    public function show(
        Organisation $organisation,
        Request $request
    ): Response {
        $this->authorize(
            'view',
            $organisation
        );

        $data = array_merge(
            $this->query->getById(
                $request->user(),
                $organisation
            ),
            [
                'canEdit' => $request->user()->can('update', $organisation),
                'can_switch' => $request->user()->can('switch', $organisation),
                'can_remove_member' => $request->user()->can('removeMember', $organisation),
                'can_view_billing' => $request->user()->can('viewBilling', $organisation),
                'can_invite' => $request->user()->can('invite', $organisation),
                'assignable_roles' => $this->authorisation->assignableRolesFor(
                    $request->user(),
                    $organisation
                ),
            ],
        );

        return Inertia::render(
            'Organisations/Show',
            $data
        );
    }

    /**
     * Show the form for editing an existing organisation.
     *
     * Authorises via the 'update' policy before rendering.
     */
    public function edit(
        Organisation $organisation,
        Request $request
    ): Response {
        $this->authorize(
            'update',
            $organisation
        );

        $data = $this->query->getById(
            $request->user(),
            $organisation
        );

        return Inertia::render(
            'Organisations/Edit',
            $data
        );
    }

    /**
     * Update the specified resource in storage.
     *
     * Validation and authorisation are handled upstream by
     * UpdateOrganisationRequest.
     */
    public function update(
        UpdateOrganisationRequest $request,
        Organisation $organisation
    ): JsonResponse|RedirectResponse {
        $organisation = $this->management->update(
            $request,
            $organisation
        );

        if ($request->wantsJson()) {
            return response()->json($organisation);
        }

        return redirect()
            ->route(
                'organisations.show',
                $organisation->id
            )
            ->with(
                'success',
                'Organisation updated.'
            );
    }

    /**
     * Display the organisation's settings page.
     *
     * Authorises via the 'manageSettings' policy before rendering.
     */
    public function settings(Organisation $organisation): Response
    {
        $this->authorize(
            'manageSettings',
            $organisation
        );

        $logo = $organisation->logoAttachment();

        return Inertia::render(
            'Organisations/Settings',
            [
                'organisation' => $organisation,
                'logo_download_url' => $logo ? route('attachments.download', $logo) : null,
            ]
        );
    }

    /**
     * Update the organisation's settings.
     *
     * Validation and authorisation are handled upstream by
     * UpdateOrganisationSettingsRequest.
     */
    public function updateSettings(
        UpdateOrganisationSettingsRequest $request,
        Organisation $organisation
    ): JsonResponse|RedirectResponse {
        $organisation = $this->management->updateSettings(
            $request,
            $organisation
        );

        if ($request->wantsJson()) {
            return response()->json($organisation);
        }

        return redirect()
            ->route(
                'organisations.settings',
                $organisation->id
            )
            ->with(
                'success',
                'Settings updated.'
            );
    }

    /**
     * Display the organisation's billing page: current plan, active seat
     * count, and the resulting total based on price_per_user_per_month.
     *
     * Authorises via the 'viewBilling' policy before rendering.
     */
    public function billing(Organisation $organisation): Response
    {
        $this->authorize(
            'viewBilling',
            $organisation
        );

        $subscription = $organisation->subscriptions()->active()->first();
        $plan = $subscription?->plan;
        $seats = $this->seatCalculator->currentSeatCount($organisation);

        return Inertia::render(
            'Organisations/Billing',
            [
                'organisation' => $organisation,
                'plan' => $plan ? $this->formatter->format($plan) : null,
                'seats' => $seats,
                'total' => $plan ? $this->seatCalculator->calculateTotal($plan, $seats) : null,
            ]
        );
    }

    /**
     * Soft delete an organisation.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Organisation $organisation
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $organisation
        );

        $this->management->destroy(
            $organisation,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('organisations.index')
            ->with(
                'success',
                'Organisation deleted.'
            );
    }

    /**
     * Restore a soft-deleted organisation.
     *
     * Resolves the trashed model manually since route model binding
     * excludes soft-deleted records by default.
     */
    public function restore(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $organisation = Organisation::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'restore',
            $organisation
        );

        $this->management->restore(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('organisations.index')
            ->with(
                'success',
                'Organisation restored.'
            );
    }

    /**
     * Permanently delete a soft-deleted organisation.
     *
     * Only records that are already soft-deleted can be force deleted.
     */
    public function forceDelete(
        int $id,
        Request $request
    ): JsonResponse|RedirectResponse {
        $organisation = Organisation::onlyTrashed()->findOrFail($id);

        $this->authorize(
            'forceDelete',
            $organisation
        );

        $this->management->forceDelete(
            $id,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('organisations.index')
            ->with(
                'success',
                'Organisation permanently deleted.'
            );
    }

    /**
     * Bulk soft-delete multiple organisations.
     *
     * Authorises each organisation individually via the 'delete' policy.
     */
    public function bulkDelete(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkDelete',
            Organisation::class
        );

        $result = $this->management->bulkDelete(
            $request->validated('ids'),
            $request->user(),
            fn (Organisation $organisation) => $this->authorize('delete', $organisation)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('organisations.index')
            ->with(
                'success',
                count($result['deleted']).' organisations deleted.'
            );
    }

    /**
     * Bulk restore multiple soft-deleted organisations.
     *
     * Authorises each organisation individually via the 'restore' policy.
     */
    public function bulkRestore(BulkIdsRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize(
            'bulkRestore',
            Organisation::class
        );

        $result = $this->management->bulkRestore(
            $request->validated('ids'),
            $request->user(),
            fn (Organisation $organisation) => $this->authorize('restore', $organisation)
        );

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return redirect()
            ->route('organisations.index')
            ->with(
                'success',
                count($result['restored']).' organisations restored.'
            );
    }

    /**
     * Invite a user, by email, to join the organisation.
     *
     * Authorises via the 'inviteWithRole' policy for the requested role.
     */
    public function invite(
        InviteOrganisationMemberRequest $request,
        Organisation $organisation
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'inviteWithRole',
            [$organisation, $request->validated('invited_role')]
        );

        $this->invitations->invite(
            $organisation,
            $request->validated('email'),
            $request->user(),
            $request->validated('invited_role')
        );

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Invitation sent.',
            ]);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Invitation sent.'
            );
    }

    /**
     * Accept an organisation invitation via a signed link.
     *
     * The 'signed' route middleware rejects the request before this
     * method runs if the URL has been tampered with or has expired.
     */
    public function acceptInvitation(
        Request $request,
        string $token
    ): RedirectResponse {
        $membership = $this->invitations->accept(
            $token,
            $request->user()
        );

        return redirect()
            ->route(
                'organisations.show',
                $membership->organisation_id
            )
            ->with(
                'success',
                'You have joined the organisation.'
            );
    }

    /**
     * Remove a member from the organisation.
     *
     * Authorises via the 'removeMember' policy before proceeding.
     */
    public function removeMember(
        Organisation $organisation,
        User $user,
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'removeMember',
            $organisation
        );

        $this->invitations->removeMember(
            $organisation,
            $user,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Member removed.',
            ]);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Member removed.'
            );
    }

    /**
     * Preview a bulk invitation batch: classify each email as invited,
     * skipped, or invalid without persisting anything, and surface the
     * seat-count impact if the organisation has an active subscription.
     *
     * Authorises via the 'inviteWithRole' policy for the requested role.
     */
    public function previewBulkInvite(
        BulkInviteOrganisationMembersRequest $request,
        Organisation $organisation
    ): JsonResponse {
        $this->authorize(
            'inviteWithRole',
            [$organisation, $request->validated('invited_role')]
        );

        $result = $this->invitations->previewBulk(
            $organisation,
            collect($request->validated('emails'))
        );

        return response()->json([
            ...$result,
            'seat_impact' => $this->seatImpactFor(
                $organisation,
                count($result['invited'])
            ),
        ]);
    }

    /**
     * Commit a bulk invitation batch.
     *
     * Authorises via the 'inviteWithRole' policy for the requested role.
     */
    public function inviteBulk(
        BulkInviteOrganisationMembersRequest $request,
        Organisation $organisation
    ): JsonResponse {
        $this->authorize(
            'inviteWithRole',
            [$organisation, $request->validated('invited_role')]
        );

        $result = $this->invitations->inviteBulk(
            $organisation,
            collect($request->validated('emails')),
            $request->validated('invited_role'),
            $request->user()
        );

        return response()->json($result);
    }

    /**
     * Show the organisation's data privacy page: GDPR-style export and
     * deletion request actions.
     *
     * Authorises via the 'exportData' policy before rendering.
     */
    public function dataPrivacy(
        Organisation $organisation,
        Request $request
    ): Response {
        $this->authorize(
            'exportData',
            $organisation
        );

        return Inertia::render(
            'Organisations/DataPrivacy',
            [
                'organisation' => [
                    'id' => $organisation->id,
                    'name' => $organisation->name,
                ],
                'permissions' => [
                    'can_export' => $request->user()->can('exportData', $organisation),
                    'can_delete' => $request->user()->can('requestDeletion', $organisation),
                ],
            ]
        );
    }

    /**
     * Request a full data export for the organisation, run as a queued job.
     *
     * Authorises via the 'exportData' policy before proceeding.
     */
    public function exportData(
        Request $request,
        Organisation $organisation
    ): RedirectResponse {
        $this->authorize(
            'exportData',
            $organisation
        );

        $this->management->requestDataExport(
            $organisation,
            $request->user()
        );

        return back()
            ->with(
                'success',
                'Your data export has been requested. You will be notified when it is ready to download.'
            );
    }

    /**
     * Request permanent deletion of the organisation, subject to the
     * type-the-organisation-name confirmation.
     *
     * Validation and authorisation are handled upstream by
     * RequestOrganisationDeletionRequest.
     */
    public function requestDeletion(
        RequestOrganisationDeletionRequest $request,
        Organisation $organisation
    ): RedirectResponse {
        $this->management->requestDeletion(
            $organisation,
            $request->user()
        );

        return redirect()
            ->route('organisations.index')
            ->with(
                'success',
                "{$organisation->name} has been scheduled for deletion."
            );
    }

    /**
     * Download a previously generated data export archive.
     *
     * The export must belong to the organisation in the URL, otherwise
     * a 404 is returned.
     */
    public function downloadExport(
        Organisation $organisation,
        OrganisationDataExport $export
    ): StreamedResponse {
        $this->authorize(
            'exportData',
            $organisation
        );

        abort_unless(
            $export->organisation_id === $organisation->id,
            404
        );

        return $this->management->downloadExport(
            $organisation,
            $export
        );
    }

    /**
     * Work out the seat-count and cost impact of adding the given number
     * of new members, if the organisation has an active subscription.
     *
     * @return array{current_seats: int, projected_seats: int, current_total: int, projected_total: int}|null
     */
    private function seatImpactFor(
        Organisation $organisation,
        int $additionalMembers
    ): ?array {
        $subscription = $organisation->subscriptions()->active()->first();

        if ($subscription?->plan === null) {
            return null;
        }

        $currentSeats = $this->seatCalculator->currentSeatCount($organisation);
        $projectedSeats = $currentSeats + $additionalMembers;

        return [
            'current_seats' => $currentSeats,
            'projected_seats' => $projectedSeats,
            'current_total' => $this->seatCalculator->calculateTotal(
                $subscription->plan,
                $currentSeats
            ),
            'projected_total' => $this->seatCalculator->calculateTotal(
                $subscription->plan,
                $projectedSeats
            ),
        ];
    }
}
