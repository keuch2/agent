<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\AuditLogger;
use App\Domain\Platform\Actions\InviteSuperadmin;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SuperadminRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Platform administrators (Mister Co.): the accounts that open this panel.
 * Any of them can add, edit or remove the others, never themselves, so there
 * is always at least one left.
 */
class SuperadminController extends Controller
{
    public function index(Request $request): Response
    {
        $admins = User::query()
            ->where('is_superadmin', true)
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                // By id: the signed-in user was loaded on another connection, so is() would say no.
                'is_current' => $user->id === $request->user()->id,
                'created_at' => $user->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/superadmins/index', ['admins' => $admins]);
    }

    public function store(SuperadminRequest $request, InviteSuperadmin $invite, AuditLogger $audit): RedirectResponse
    {
        $user = $invite->handle($request->validated('name'), $request->validated('email'));

        $audit->record('superadmin.created', $user, new: $user->only(['name', 'email']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Administrador creado. Enviamos el acceso a {$user->email}."]);

        return back();
    }

    public function update(SuperadminRequest $request, User $superadmin, AuditLogger $audit): RedirectResponse
    {
        $this->ensureSuperadmin($superadmin);

        $superadmin->update($request->safe()->only(['name', 'email']));
        $audit->recordChanges('superadmin.updated', $superadmin);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Administrador actualizado.']);

        return back();
    }

    public function destroy(Request $request, User $superadmin, AuditLogger $audit): RedirectResponse
    {
        $this->ensureSuperadmin($superadmin);

        if ($superadmin->id === $request->user()->id) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'No podés quitarte a vos: pedíselo a otro administrador.']);

            return back();
        }

        $superadmin->delete();
        $audit->record('superadmin.deleted', $superadmin, old: $superadmin->only(['name', 'email']));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Administrador eliminado.']);

        return back();
    }

    /**
     * The {superadmin} binding is a plain user: company users are not managed here.
     */
    private function ensureSuperadmin(User $user): void
    {
        abort_unless($user->is_superadmin, HttpResponse::HTTP_NOT_FOUND);
    }
}
