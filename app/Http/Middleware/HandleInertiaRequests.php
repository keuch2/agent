<?php

namespace App\Http\Middleware;

use App\Domain\Agents\AgentAccess;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Modules\Catalog;
use App\Domain\Modules\FollowUps;
use App\Domain\Modules\ModuleStore;
use App\Domain\Modules\Orders;
use App\Domain\Modules\ProfileFields;
use App\Domain\Modules\Routing;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\SupportMode;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    private function auth(Request $request): array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ['user' => null, 'tenant' => null, 'support' => null, 'can' => []];
        }

        $tenant = $request->attributes->get('tenant');

        return [
            'user' => $user->only(['id', 'name', 'email', 'is_superadmin', 'email_verified_at', 'created_at', 'updated_at'])
                + ['two_factor_enabled' => $user->hasConfirmedTwoFactor()],
            'tenant' => $tenant instanceof Tenant ? $tenant->only(['id', 'name']) : null,
            'support' => $user->is_superadmin ? app(SupportMode::class)->current($request) : null,
            'can' => $tenant instanceof Tenant ? $this->portalAbilities($user, $tenant) : [],
        ];
    }

    /**
     * Sections of the portal the user can open: at least one agent with each
     * ability. Only on tenant routes, where the tenant context is active.
     *
     * @return array<string, bool>
     */
    private function portalAbilities(User $user, Tenant $tenant): array
    {
        $access = app(AgentAccess::class);
        $admin = $user->can('viewAny', User::class);
        $conversations = $access->grantsWith($user, AgentAbility::ViewConversations)->isNotEmpty();
        $enabled = $admin || $conversations ? app(ModuleStore::class)->enabled($tenant) : [];
        $modules = $admin ? $enabled : [];

        return [
            'manageUsers' => $admin,
            'manageCatalog' => in_array(Catalog::MODULE, $modules, true),
            'manageLeadFields' => in_array(ProfileFields::MODULE, $modules, true),
            'manageSellers' => in_array(Routing::MODULE, $modules, true),
            'manageTopics' => in_array(Routing::TOPICS_MODULE, $modules, true),
            'manageFollowUps' => in_array(FollowUps::MODULE, $modules, true),
            'manageRepurchases' => in_array(FollowUps::REPURCHASE_MODULE, $modules, true),
            'viewStats' => $access->grantsWith($user, AgentAbility::ViewStats)->isNotEmpty(),
            'viewConversations' => $conversations,
            'viewOrders' => $conversations && in_array(Orders::MODULE, $enabled, true),
            'manageBroadcasts' => $access->grantsWith($user, AgentAbility::ManageBroadcasts)->isNotEmpty(),
            'viewActions' => $access->grantsWith($user, AgentAbility::ViewActions)->isNotEmpty(),
        ];
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => fn () => $this->auth($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
