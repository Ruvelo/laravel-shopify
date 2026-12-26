<?php

namespace Osiset\ShopifyApp\Test\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Request;
use Osiset\ShopifyApp\Actions\AuthenticateShop;
use Osiset\ShopifyApp\Actions\DispatchWebhooks;
use Osiset\ShopifyApp\Exceptions\ApiException;
use Osiset\ShopifyApp\Messaging\Events\AppInstalledEvent;
use Osiset\ShopifyApp\Test\Stubs\Api as ApiStub;
use Osiset\ShopifyApp\Test\TestCase;
use Osiset\ShopifyApp\Util;
use PHPUnit\Framework\Attributes\DataProvider;

class AuthenticateShopTest extends TestCase
{
    /**
     * @var \Osiset\ShopifyApp\Actions\AuthenticateShop
     */
    protected $action;

    public function setUp(): void
    {
        parent::setUp();

        $this->action = $this->app->make(AuthenticateShop::class);
    }

    public function testShouldGoToLoginForInvalid(): void
    {
        // Build request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [
                'shop' => 'some-shop.myshopify.com',
            ],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            Request::server()
        );
        Request::swap($newRequest);

        // Run the action
        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertFalse($status);
    }

    public function testShouldGoToAuthRedirectForInvalidHmac(): void
    {
        // Build request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [
                'shop' => 'mystore123.myshopify.com',
                'hmac' => 'badhmac',
                'timestamp' => '1565631587',
                'code' => '123',
                'locale' => 'de',
                'state' => '3.14',
            ],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            Request::server()
        );
        Request::swap($newRequest);

        // Setup API stub
        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        // Run the action
        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertNull($status);
    }

    public function testRuns(): void
    {
        Event::fake();
        // Build request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            $this->signedOAuthCallback([
                'shop' => 'mystore123.myshopify.com',
                'timestamp' => '1565631587',
                'code' => '123',
                'locale' => 'de',
            ]),
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            Request::server()
        );
        Request::swap($newRequest);

        // Setup API stub
        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        // Run the action
        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertTrue($status);
        Event::assertDispatched(AppInstalledEvent::class);
    }

    public function testCompletesInstallWhenWebhookInstallFails(): void
    {
        Event::fake();

        // On the sync queue the installer runs inline, so its exception reaches this action.
        $this->mock(DispatchWebhooks::class, function ($mock) {
            $mock->shouldReceive('__invoke')->once()->andThrow(new ApiException('webhookSubscriptionCreate failed'));
        });
        $this->action = $this->app->make(AuthenticateShop::class);

        // Build request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            $this->signedOAuthCallback([
                'shop' => 'mystore123.myshopify.com',
                'timestamp' => '1565631587',
                'code' => '123',
                'locale' => 'de',
            ]),
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            Request::server()
        );
        Request::swap($newRequest);

        // Setup API stub
        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        // Run the action
        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertTrue($status);
        Event::assertDispatched(AppInstalledEvent::class);
    }

    public function testManagedAppInstall(): void
    {
        Event::fake();
        // Build request
        $currentRequest = Request::instance();
        $newRequest = $currentRequest->duplicate(
            // Query Params
            [
                'shop' => 'mystore123.myshopify.com',
                'host' => 'dfsdf343df3433dd3453453dfdf',
                'id_token' => '3d9768c9cc44b8bd66125cb82b6a59a3d835432f560d19b3f79b9fc696ef6396',
                'locale' => 'de',
            ],
            // Request Params
            null,
            // Attributes
            null,
            // Cookies
            null,
            // Files
            null,
            // Server vars
            Request::server()
        );
        Request::swap($newRequest);

        // Setup API stub
        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        // Run the action
        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertTrue($status);
        Event::assertDispatched(AppInstalledEvent::class);
    }

    public function testVerifiesHmacBeforeSavingTheToken(): void
    {
        $shop = factory($this->model)->create(['name' => 'mystore123.myshopify.com', 'password' => '']);

        $params = $this->signedOAuthCallback([
            'shop' => 'mystore123.myshopify.com',
            'timestamp' => '1565631587',
            'code' => '123',
        ]);
        $params['hmac'] = 'badhmac';
        $newRequest = Request::instance()->duplicate($params, null, null, null, null, Request::server());

        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertNull($status);
        // Nothing was exchanged or saved
        $this->assertSame('', (string) $shop->fresh()->password);
    }

    #[DataProvider('badStateProvider')]
    public function testRejectsCallbackWithBadState(?string $state): void
    {
        Event::fake();

        $params = $this->signedOAuthCallback([
            'shop' => 'mystore123.myshopify.com',
            'timestamp' => '1565631587',
            'code' => '123',
            'state' => $state,
        ]);
        $newRequest = Request::instance()->duplicate($params, null, null, null, null, Request::server());

        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertNull($status);
        Event::assertNotDispatched(AppInstalledEvent::class);
    }

    public static function badStateProvider(): array
    {
        return [
            'missing' => [null],
            'not ours' => ['3.14'],
            'forged' => ['abc.9999999999.deadbeef'],
        ];
    }

    public function testRejectsStateIssuedForAnotherShop(): void
    {
        $newRequest = Request::instance()->duplicate($this->signedOAuthCallback([
            'shop' => 'mystore123.myshopify.com',
            'timestamp' => '1565631587',
            'code' => '123',
            'state' => Util::createOAuthState('other-shop.myshopify.com'),
        ]), null, null, null, null, Request::server());

        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertNull($status);
    }

    public function testRejectsExpiredState(): void
    {
        $state = Util::createOAuthState('mystore123.myshopify.com');
        Carbon::setTestNow(Carbon::now()->addSeconds(601));

        $newRequest = Request::instance()->duplicate($this->signedOAuthCallback([
            'shop' => 'mystore123.myshopify.com',
            'timestamp' => '1565631587',
            'code' => '123',
            'state' => $state,
        ]), null, null, null, null, Request::server());

        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        [, $status] = call_user_func($this->action, $newRequest);
        Carbon::setTestNow();

        $this->assertNull($status);
    }

    public function testRejectsReplayedState(): void
    {
        Event::fake();
        $params = $this->signedOAuthCallback([
            'shop' => 'mystore123.myshopify.com',
            'timestamp' => '1565631587',
            'code' => '123',
        ]);

        $this->setApiStub();
        ApiStub::stubResponses(['access_token', 'access_token']);

        [, $first] = call_user_func($this->action, Request::instance()->duplicate($params, null, null, null, null, Request::server()));
        [, $second] = call_user_func($this->action, Request::instance()->duplicate($params, null, null, null, null, Request::server()));

        $this->assertTrue($first);
        $this->assertNull($second);
    }

    public function testStateCheckCanBeTurnedOff(): void
    {
        Event::fake();
        $this->app['config']->set('shopify-app.oauth_state_ttl', 0);

        $newRequest = Request::instance()->duplicate($this->signedOAuthCallback([
            'shop' => 'mystore123.myshopify.com',
            'timestamp' => '1565631587',
            'code' => '123',
            'state' => '3.14',
        ]), null, null, null, null, Request::server());

        $this->setApiStub();
        ApiStub::stubResponses(['access_token']);

        [, $status] = call_user_func($this->action, $newRequest);

        $this->assertTrue($status);
    }
}
