<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Settings\UpdateGeneralSettingRequest;
use App\Http\Requests\Settings\UpdateSecuritySettingRequest;
use App\Http\Requests\Settings\UpdateSystemSettingRequest;
use App\Models\Setting;
use App\Services\Settings\FormatterService;
use App\Services\Settings\ManagementService;
use App\Services\Settings\QueryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
        protected readonly QueryService $query,
        protected readonly FormatterService $formatter,
    ) {}

    /**
     * Display the settings landing page.
     *
     * Accessible to any user who can view at least one settings group. The
     * page uses the 'permissions' prop to decide which group links and tabs
     * to surface.
     *
     * Authorises via the 'viewAny' policy before rendering.
     */
    public function index(Request $request): Response
    {
        $this->authorize(
            'viewAny',
            Setting::class
        );

        return Inertia::render(
            'settings/Index',
            $this->pageData($request)
        );
    }

    /**
     * Display the general settings page.
     *
     * Authorised per page rather than left to the frontend to hide, so a
     * direct GET to a group the user cannot view is rejected server side.
     *
     * Authorises via the 'viewGeneral' policy before rendering.
     */
    public function general(Request $request): Response
    {
        $this->authorize(
            'viewGeneral',
            Setting::class
        );

        return Inertia::render(
            'settings/general',
            $this->pageData($request)
        );
    }

    /**
     * Display the system settings page.
     *
     * Authorises via the 'viewSystem' policy before rendering.
     */
    public function system(Request $request): Response
    {
        $this->authorize(
            'viewSystem',
            Setting::class
        );

        return Inertia::render(
            'settings/system',
            $this->pageData($request)
        );
    }

    /**
     * Display the security settings page.
     *
     * Rendered at 'settings/security-policy' rather than 'settings/security'
     * because the bare settings/security URI already belongs to the starter
     * kit's personal account security page (Settings\SecurityController@edit).
     * Reusing that segment would silently shadow one of the two GET routes
     * depending on registration order, so this group has its own URI and
     * Inertia component name. The PUT endpoint is unaffected.
     *
     * Authorises via the 'viewSecurity' policy before rendering.
     */
    public function securityPolicy(Request $request): Response
    {
        $this->authorize(
            'viewSecurity',
            Setting::class
        );

        return Inertia::render(
            'settings/security-policy',
            $this->pageData($request)
        );
    }

    /**
     * Update the general settings group.
     *
     * Validation and authorisation are handled upstream by
     * UpdateGeneralSettingRequest, which checks the 'updateGeneral' policy
     * ability (backed by the 'edit settings' permission).
     */
    public function updateGeneral(UpdateGeneralSettingRequest $request): JsonResponse|RedirectResponse
    {
        $setting = $this->management->updateGeneral($request);

        if ($request->wantsJson()) {
            return response()->json($this->formatter->format($setting));
        }

        return redirect()
            ->route('settings.general')
            ->with(
                'success',
                'General settings updated.'
            );
    }

    /**
     * Update the system settings group.
     *
     * Validation and authorisation are handled upstream by
     * UpdateSystemSettingRequest, which checks the 'updateSystem' policy
     * ability (backed by the 'edit system settings' permission), distinct
     * from the general 'edit settings' permission.
     */
    public function updateSystem(UpdateSystemSettingRequest $request): JsonResponse|RedirectResponse
    {
        $setting = $this->management->updateSystem($request);

        if ($request->wantsJson()) {
            return response()->json($this->formatter->format($setting));
        }

        return redirect()
            ->route('settings.system')
            ->with(
                'success',
                'System settings updated.'
            );
    }

    /**
     * Update the security settings group.
     *
     * Validation and authorisation are handled upstream by
     * UpdateSecuritySettingRequest, which checks the 'updateSecurity' policy
     * ability (backed by the 'edit security settings' permission), distinct
     * from both the general and system edit permissions.
     */
    public function updateSecurity(UpdateSecuritySettingRequest $request): JsonResponse|RedirectResponse
    {
        $setting = $this->management->updateSecurity($request);

        if ($request->wantsJson()) {
            return response()->json($this->formatter->format($setting));
        }

        return redirect()
            ->route('settings.security-policy')
            ->with(
                'success',
                'Security settings updated.'
            );
    }

    /**
     * Build the shared prop payload for all three settings pages.
     *
     * Every page receives the full permissions set, not just its own group's
     * flags, so a shared tab or nav component can show or hide links to the
     * other groups without a separate request.
     *
     * @return array{setting: array<string, mixed>, permissions: array<string, bool>}
     */
    private function pageData(Request $request): array
    {
        $setting = $this->query->current();
        $permissions = $this->query->getWithPermissions($request->user())['permissions'];

        return [
            'setting' => $this->formatter->format($setting),
            'permissions' => $permissions,
        ];
    }
}
