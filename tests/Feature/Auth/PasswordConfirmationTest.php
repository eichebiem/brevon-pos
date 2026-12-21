<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('password.confirm'));

        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('auth/ConfirmPassword'),
        );
    }

    public function test_the_right_password_confirms_and_opens_the_security_page()
    {
        $user = User::factory()->create(['password' => 'secret-pass']);

        $this->actingAs($user)->get(route('security.edit'))->assertRedirect(route('password.confirm'));

        $this->actingAs($user)
            ->post(route('password.confirm.store'), ['password' => 'secret-pass'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertNotNull(session('auth.password_confirmed_at'));
        $this->actingAs($user)->get(route('security.edit'))->assertOk();
    }

    public function test_a_wrong_password_is_refused()
    {
        $user = User::factory()->create(['password' => 'secret-pass']);

        $this->actingAs($user)
            ->post(route('password.confirm.store'), ['password' => 'wrong-pass'])
            ->assertSessionHasErrors('password');

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_password_confirmation_requires_authentication()
    {
        $response = $this->get(route('password.confirm'));

        $response->assertRedirect(route('login'));
    }
}
