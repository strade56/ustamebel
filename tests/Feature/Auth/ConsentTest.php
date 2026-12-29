<?php

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('asks for consent until given, stores time and version, and asks again when the version changes', function () {
    $this->seed(DatabaseSeeder::class);
    $u = User::firstWhere('phone', '998934562108');

    $this->actingAs($u)->get('/hisob')->assertInertia(fn ($p) => $p->where('needsConsent', true));
    $this->post('/rozilik')->assertRedirect();

    $u->refresh();
    expect($u->consent_at)->not->toBeNull()->and($u->consent_version)->toBe(User::CONSENT_VERSION)
        ->and(AuditLog::where('event', 'user.consented')->sole()->meta)->toBe(['version' => User::CONSENT_VERSION]);
    $this->get('/hisob')->assertInertia(fn ($p) => $p->where('needsConsent', false));

    $u->forceFill(['consent_version' => 'eski'])->save();
    $this->get('/hisob')->assertInertia(fn ($p) => $p->where('needsConsent', true));
});

it('does not ask guests and rejects consent from them', function () {
    $this->get('/')->assertInertia(fn ($p) => $p->where('needsConsent', false));
    $this->post('/rozilik')->assertRedirect(route('login'));
});
