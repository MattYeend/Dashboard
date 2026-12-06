<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TokenAbility;
use App\Http\Requests\ApiTokens\StoreApiTokenRequest;
use App\Http\Requests\ApiTokens\UpdateApiTokenRequest;
use App\Services\ApiTokens\ManagementService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

class ApiTokenController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
    ) {}

    /**
     * Display the authenticated user's tokens.
     *
     * Authorises via the 'viewAny' policy before returning data.
     */
    public function index(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            PersonalAccessToken::class
        );

        return Inertia::render(
            'ApiTokens/Index',
            [
                'tokens' => $this->management->forUser($request->user()),
                'abilities' => TokenAbility::labels(),
            ]
        );
    }

    /**
     * Store a newly created token and flash its plain-text value once.
     *
     * Validation is handled upstream by StoreApiTokenRequest.
     */
    public function store(StoreApiTokenRequest $request): RedirectResponse
    {
        $this->authorize(
            'create',
            PersonalAccessToken::class
        );

        $newToken = $this->management->create(
            $request->user(),
            $request->validated('name'),
            $request->validated('abilities'),
            $request->validated('expires_at'),
        );

        return redirect()
            ->route('api-tokens.index')
            ->with(
                'plainTextToken',
                $newToken->plainTextToken
            );
    }

    /**
     * Update an existing token's name, abilities, or expiry.
     *
     * Authorises via the 'update' policy before proceeding.
     */
    public function update(
        UpdateApiTokenRequest $request,
        PersonalAccessToken $apiToken
    ): RedirectResponse {
        $this->authorize(
            'update',
            $apiToken
        );

        $this->management->update(
            $apiToken,
            $request->validated()
        );

        return redirect()
            ->route('api-tokens.index')
            ->with(
                'success',
                'API token updated.'
            );
    }

    /**
     * Revoke an existing token.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        PersonalAccessToken $apiToken
    ): RedirectResponse {
        $this->authorize(
            'delete',
            $apiToken
        );

        $this->management->delete($apiToken);

        return redirect()
            ->route('api-tokens.index')
            ->with(
                'success',
                'API token revoked.'
            );
    }
}
