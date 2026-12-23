<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnifiedLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_unified_and_legacy_login_urls_redirect_to_single_login_page(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertViewIs('auth.login')
            ->assertSeeText('Masuk ke SIkERJA')
            ->assertSee(route('login.submit'));

        $this->get(route('jobseeker.login'))->assertRedirect(route('login'));
        $this->get(route('company.login'))->assertRedirect(route('login'));
    }

    public function test_all_active_roles_can_sign_in_from_single_login_page_and_are_routed_to_their_portal(): void
    {
        $cases = [
            ['pencari_kerja', 'pencari@sikerja.id', route('jobseeker.profile.index')],
            ['perusahaan', 'perusahaan@sikerja.id', route('company.profile.index')],
            ['pemerintah', 'pemerintah@sikerja.id', route('government.workforce-statistics.index')],
        ];

        foreach ($cases as [$role, $email, $expectedRedirect]) {
            $user = User::factory()->create([
                'email' => $email,
                'password' => 'password123',
                'role' => $role,
                'is_active' => true,
            ]);

            $this->post(route('login.submit'), [
                'email' => $email,
                'password' => 'password123',
            ])->assertRedirect($expectedRedirect);

            $this->assertAuthenticatedAs($user);

            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_inactive_account_and_wrong_credentials_cannot_sign_in(): void
    {
        User::factory()->create([
            'email' => 'nonaktif@sikerja.id',
            'password' => 'password123',
            'role' => 'pemerintah',
            'is_active' => false,
        ]);

        $this->from(route('login'))
            ->post(route('login.submit'), [
                'email' => 'nonaktif@sikerja.id',
                'password' => 'password123',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->from(route('login'))
            ->post(route('login.submit'), [
                'email' => 'nonaktif@sikerja.id',
                'password' => 'salah-banget',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
