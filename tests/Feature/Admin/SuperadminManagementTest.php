<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Platform\Notifications\SuperadminInvitation;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

it('lists only the platform administrators', function () {
    $me = superadmin();
    $other = superadmin();
    tenantUser();

    $this->actingAs($me)
        ->get(route('admin.superadmins.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/superadmins/index')
            ->has('admins', 2)
            ->where('admins', fn ($admins) => collect($admins)->pluck('id')->sort()->values()->all() === collect([$me->id, $other->id])->sort()->values()->all()
                && collect($admins)->firstWhere('id', $me->id)['is_current'] === true));
});

it('creates another administrator and emails the invitation', function () {
    Notification::fake();
    $me = superadmin();

    $this->actingAs($me)
        ->post(route('admin.superadmins.store'), ['name' => 'Carla Ruiz', 'email' => ' Carla@Mister.com.py '])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $created = User::query()->where('email', 'carla@mister.com.py')->sole();

    expect($created->is_superadmin)->toBeTrue()
        ->and($created->tenant_id)->toBeNull()
        ->and($created->name)->toBe('Carla Ruiz')
        ->and(AuditLog::on(TenantContext::ADMIN_CONNECTION)->where('action', 'superadmin.created')->value('user_id'))->toBe($me->id);

    Notification::assertSentTo($created, SuperadminInvitation::class);

    // The new administrator opens the panel like the first one.
    $this->actingAs($created)->get(route('admin.tenants.index'))->assertOk();
});

it('rejects an email that already has an account', function () {
    $existing = tenantUser();

    $this->actingAs(superadmin())
        ->post(route('admin.superadmins.store'), ['name' => 'X', 'email' => strtoupper($existing->email)])
        ->assertSessionHasErrors('email');

    expect(User::query()->where('is_superadmin', true)->count())->toBe(1);
});

it('updates an administrator', function () {
    $other = superadmin();

    $this->actingAs(superadmin())
        ->put(route('admin.superadmins.update', $other), ['name' => 'Nombre Nuevo', 'email' => 'nuevo@mister.com.py'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($other->refresh()->only(['name', 'email']))->toBe(['name' => 'Nombre Nuevo', 'email' => 'nuevo@mister.com.py'])
        ->and($other->is_superadmin)->toBeTrue();
});

it('removes another administrator, who loses the panel', function () {
    $me = superadmin();
    $other = superadmin();

    $this->actingAs($me)->delete(route('admin.superadmins.destroy', $other))->assertRedirect();

    expect(User::query()->find($other->id))->toBeNull()
        ->and(User::withTrashed()->find($other->id)?->trashed())->toBeTrue()
        ->and(AuditLog::on(TenantContext::ADMIN_CONNECTION)->where('action', 'superadmin.deleted')->exists())->toBeTrue();
});

it('never lets an administrator remove themselves', function () {
    $me = superadmin();

    $this->actingAs($me)->delete(route('admin.superadmins.destroy', $me))->assertRedirect();

    expect(User::query()->find($me->id))->not->toBeNull();
});

it('does not manage company users from this section', function () {
    $member = tenantUser();

    $this->actingAs(superadmin())
        ->put(route('admin.superadmins.update', $member), ['name' => 'X', 'email' => 'x@example.com'])
        ->assertNotFound();
    $this->actingAs(superadmin())->delete(route('admin.superadmins.destroy', $member))->assertNotFound();

    expect($member->refresh()->is_superadmin)->toBeFalse()
        ->and($member->trashed())->toBeFalse();
});

it('is closed to company users', function () {
    $member = tenantUser();

    $this->actingAs($member)->get(route('admin.superadmins.index'))->assertForbidden();
    $this->actingAs($member)->post(route('admin.superadmins.store'), ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();

    expect(User::query()->where('email', 'x@example.com')->exists())->toBeFalse();
});
