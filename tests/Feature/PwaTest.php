<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putMany(['shop_name' => 'Boutique Test']);
    }

    /**
     * @return array{endpoint: string, keys: array{p256dh: string, auth: string}}
     */
    private function subscription(string $suffix = 'a'): array
    {
        return ['endpoint' => 'https://push.example.com/send/'.$suffix, 'keys' => ['p256dh' => 'BKey'.$suffix, 'auth' => 'auth'.$suffix]];
    }

    public function test_the_manifest_describes_an_installable_app(): void
    {
        $this->getJson(route('pwa.manifest'))->assertOk()
            ->assertJsonPath('name', 'Boutique Test')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('scope', '/')
            ->assertJsonCount(4, 'icons');

        Setting::putMany(['pwa_enabled' => false]);

        $this->get(route('pwa.manifest'))->assertNotFound();
    }

    public function test_the_app_icon_is_a_png_built_from_the_logo(): void
    {
        $response = $this->get(route('pwa.icon', ['size' => 192]))->assertOk();

        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertSame([192, 192], array_slice(getimagesize($response->baseResponse->getFile()->getPathname()), 0, 2));
        $this->get('/pwa/icon/77.png')->assertNotFound();
    }

    public function test_the_storefront_links_the_manifest_and_the_offline_page_renders(): void
    {
        $this->get(route('home'))->assertOk()->assertSee(route('pwa.manifest'), false)->assertSee('window.MK_PWA', false);
        $this->get(route('pwa.offline'))->assertOk()->assertSee('hors connexion');
    }

    public function test_a_customer_enables_notifications_with_the_signed_link_of_the_order(): void
    {
        $order = Order::factory()->create();
        $url = URL::temporarySignedRoute('push.customer', now()->addDay(), ['order' => $order->number]);

        $this->postJson(route('push.customer', ['order' => $order->number]), $this->subscription())->assertForbidden();
        $this->postJson($url, $this->subscription())->assertOk();

        $this->assertDatabaseHas('push_subscriptions', ['audience' => 'customer', 'order_id' => $order->id]);
    }

    public function test_the_confirmation_page_offers_notifications(): void
    {
        $order = Order::factory()->create();

        $this->get(URL::temporarySignedRoute('checkout.show', now()->addDay(), ['order' => $order->number]))
            ->assertOk()->assertSee('data-push-order', false)->assertSee('Activer les notifications');

        Setting::putMany(['push_enabled' => false]);

        $this->get(URL::temporarySignedRoute('checkout.show', now()->addDay(), ['order' => $order->number]))
            ->assertOk()->assertDontSee('data-push-order', false);
    }

    public function test_only_the_team_can_register_for_new_order_alerts(): void
    {
        $this->postJson(route('admin.push.subscribe'), $this->subscription('b'))->assertUnauthorized();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->postJson(route('admin.push.subscribe'), $this->subscription('b'))->assertOk();

        $this->assertDatabaseHas('push_subscriptions', ['audience' => 'admin', 'user_id' => $admin->id]);
    }

    public function test_the_push_key_is_generated_once_and_exposed(): void
    {
        $key = $this->getJson(route('push.key'))->assertOk()->json('key');

        $this->assertNotEmpty($key);
        $this->assertSame($key, Push::publicKey());

        Setting::putMany(['push_enabled' => false]);

        $this->getJson(route('push.key'))->assertNotFound();
    }

    public function test_an_expired_or_unsent_alert_never_breaks_the_order_flow(): void
    {
        PushSubscription::query()->create(['audience' => 'admin', 'endpoint_hash' => hash('sha256', 'x'), 'endpoint' => 'http://127.0.0.1:1/none', 'public_key' => 'bad', 'auth_token' => 'bad']);

        Push::orderPlaced(Order::factory()->create());

        $this->assertTrue(true);
    }

    public function test_the_storefront_keeps_animations_and_shows_the_chat_by_default(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('mk-motion', false)
            ->assertSee('js/motion.js', false)
            ->assertSee('js/assistant.js', false);

        Setting::putMany(['motion_always' => false, 'ai_enabled' => false]);

        $this->get(route('home'))->assertOk()
            ->assertDontSee('class="mk-motion"', false)
            ->assertDontSee('js/assistant.js', false);
    }
}
