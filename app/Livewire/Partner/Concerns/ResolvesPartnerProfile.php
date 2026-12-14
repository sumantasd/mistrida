<?php

namespace App\Livewire\Partner\Concerns;

use App\Models\MistriProfile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

trait ResolvesPartnerProfile
{
    protected function partnerUser(): User
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        abort_unless($user !== null && $user->hasRole('mistri'), 403);

        return $user;
    }

    protected function partnerProfile(): MistriProfile
    {
        $user = $this->partnerUser();
        $profile = MistriProfile::query()->where('user_id', $user->id)->first();
        abort_if($profile === null, 404, 'Partner profile not found.');

        return $profile;
    }
}
