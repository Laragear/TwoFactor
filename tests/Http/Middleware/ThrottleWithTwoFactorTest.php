<?php

namespace Tests\Http\Middleware;

use Illuminate\Support\Facades\Date;
use Laragear\TwoFactor\Http\Controllers\ThrottlesTwoFactorCodeController;
use Laragear\TwoFactor\Http\Middleware\ThrottleWithTwoFactor;
use Tests\CreatesTwoFactorUser;
use Tests\TestCase;

class ThrottleWithTwoFactorTest extends TestCase
{
    use CreatesTwoFactorUser;

    protected function setUp(): void
    {
        $this->afterApplicationCreated([$this, 'createTwoFactorUser']);

        parent::setUp();
    }

    protected function defineEnvironment($app): void
    {
        $app->make('config')->set('two-factor.throttle.enabled', true);
        $app->make('config')->set('two-factor.throttle.tries', [3, 60]);
    }

    protected function defineWebRoutes($router)
    {
        $router->get('login', fn () => 'login')->name('login');
        $router->get('page', fn () => 'ok')->middleware('auth');

        $router->get('throttle', [ThrottlesTwoFactorCodeController::class, 'form'])->name('2fa.throttle');
        $router->post('throttle', [ThrottlesTwoFactorCodeController::class, 'confirm']);
    }

    protected function tearDown(): void
    {
        ThrottleWithTwoFactor::$shouldThrottle = static fn (): bool => true;

        parent::tearDown();
    }

    protected function hitPage(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->get('page')->assertOk();
        }
    }

    public function test_throttle_is_registered_in_the_web_middleware_group(): void
    {
        static::assertContains(
            ThrottleWithTwoFactor::class,
            $this->app->make('router')->getMiddlewareGroups()['web']
        );
    }

    public function test_redirects_to_throttle_route_after_too_many_requests(): void
    {
        $this->actingAs($this->user);

        $this->hitPage(3);

        $this->get('page')->assertRedirect(route('2fa.throttle'));
    }

    public function test_keeps_redirecting_until_the_code_is_confirmed(): void
    {
        $this->actingAs($this->user);

        $this->hitPage(3);

        $this->get('page')->assertRedirect(route('2fa.throttle'));

        // Even after the rate limiter decays, the user must confirm.
        $this->travel(2)->minutes();

        $this->get('page')->assertRedirect(route('2fa.throttle'));
    }

    public function test_doesnt_throttle_users_without_two_factor_enabled(): void
    {
        $this->user->disableTwoFactorAuth();

        $this->actingAs($this->user);

        $this->hitPage(5);
    }

    public function test_throttle_route_is_not_found_if_not_throttled(): void
    {
        $this->actingAs($this->user);

        $this->get('throttle')->assertNotFound();
    }

    public function test_confirming_the_code_bypasses_the_throttle_for_the_lifetime(): void
    {
        $this->travelTo(Date::create(2020, 04, 01, 20, 20));

        $this->actingAs($this->user);

        $this->hitPage(3);

        $this->get('page')->assertRedirect(route('2fa.throttle'));

        $this->get('throttle')->assertOk()->assertViewIs('two-factor::confirm');

        $this->post('throttle', ['2fa_code' => 'invalid'])->assertSessionHasErrors();
        $this->get('page')->assertRedirect(route('2fa.throttle'));

        $this->post('throttle', ['2fa_code' => $this->user->makeTwoFactorCode()])
            ->assertRedirect();

        // The default lifetime is 10 minutes.
        $this->hitPage(10);

        $this->travel(11)->minutes();

        $this->hitPage(3);

        $this->get('page')->assertRedirect(route('2fa.throttle'));
    }

    public function test_confirming_the_code_returns_json(): void
    {
        $this->actingAs($this->user);

        $this->hitPage(3);

        $this->getJson('page')->assertForbidden();

        $this->postJson('throttle', ['2fa_code' => $this->user->makeTwoFactorCode()])
            ->assertOk()
            ->assertJson(['message' => 'The 2FA code has been validated successfully.']);
    }

    public function test_should_throttle_callback_receives_request_and_middleware(): void
    {
        $this->actingAs($this->user);

        ThrottleWithTwoFactor::$shouldThrottle = function ($request, $middleware): bool {
            static::assertInstanceOf(ThrottleWithTwoFactor::class, $middleware);

            return false;
        };

        $this->hitPage(10);
    }

    public function test_enabled_can_set_tries_and_decay_as_string(): void
    {
        $this->app->make('config')->set('two-factor.throttle.enabled', '2,30');

        $this->actingAs($this->user);

        $this->hitPage(2);

        $this->get('page')->assertRedirect(route('2fa.throttle'));
    }
}
