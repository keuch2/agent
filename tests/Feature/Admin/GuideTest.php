<?php

use App\Http\Controllers\Admin\GuideController;

it('shows the onboarding guide to a superadmin, with its index and links', function () {
    $this->actingAs(superadmin())
        ->get(route('admin.guide'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/guide')
            ->where('title', 'Alta de un cliente nuevo')
            ->where('toc', fn ($toc) => collect($toc)->contains('id', 'enlaces')
                && collect($toc)->contains(fn ($e) => str_starts_with($e['title'], '3. WhatsApp del cliente'))
                && collect($toc)->every(fn ($e) => in_array($e['level'], [2, 3], true)))
            ->where('html', fn (string $html) => str_contains($html, '<h2 id="enlaces">')
                // Other sites open in a new tab; this portal's own pages do not, and follow this installation's address.
                && str_contains($html, 'href="https://agentic.codexpy.com/workflow/EntradaWhatsApp1"')
                && preg_match('/<a[^>]*target="_blank"[^>]*href="https:\/\/business\.facebook\.com\/settings"/', $html) === 1
                && str_contains($html, '<a href="'.rtrim(config('app.url'), '/').'/admin/tenants">')
                && ! str_contains($html, 'https://agent.codexpy.com/admin')
                && str_contains($html, '<table>')));
});

it('keeps the guide away from company users', function () {
    $this->actingAs(tenantUser())->get(route('admin.guide'))->assertForbidden();
});

it('is the same guide as the one in the n8n project', function () {
    $original = collect(['../agentic', '../n8n'])
        ->map(fn (string $dir) => base_path($dir.'/docs/alta-de-cliente.md'))
        ->first(fn (string $path) => is_file($path));

    if ($original === null) {
        $this->markTestSkipped('El proyecto de n8n no está en esta máquina.');
    }

    expect(file_get_contents(resource_path(GuideController::FILE)))->toBe(file_get_contents($original));
});
