<?php

namespace Tests;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    protected function makeUserWithSubscription(array $attrs = [], ?string $role = null, ?CarbonInterface $endsAt = null): User
    {
        $subscription = $endsAt ?? now()->addMonth();
        unset($attrs['subscription_ends_at']);

        $user = User::factory()->create($attrs);
        $user->forceFill(['subscription_ends_at' => $subscription])->save();

        if ($role !== null) {
            Role::findOrCreate($role, 'web');
            $user->assignRole($role);
        }

        return $user->fresh();
    }

    protected function actingAsApiClient(?User $user = null): User
    {
        $client = $user ?? $this->makeUserWithSubscription(['email' => 'api-'.uniqid().'@simrs.test'], 'client');
        $this->actingAs($client);

        return $client;
    }
}
