<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('access-government', fn (User $user): bool => $user->role === 'pemerintah' && $user->is_active);
        Gate::define('access-job-applications', fn (User $user): bool => $user->role === 'pencari_kerja');
        Gate::define('access-psychological-test', fn (User $user): bool => $user->isJobseeker());
        Gate::define('access-company', fn (User $user): bool => $user->role === 'perusahaan');
    }
}
