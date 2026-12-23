<?php

namespace Tests\Feature;

use App\Mail\ShopMail;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\OrderStatus;
use App\PaymentMethod;
use App\PaymentProofStatus;
use App\PaymentStatus;
use App\Support\OrderPlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class OrderPaymentProofTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::putMany(['shipping_fee' => 0, 'free_shipping_threshold' => 0, 'pay_wave_number' => '0500000001', 'pay_wave_holder' => 'Makerade']);
        Storage::fake('local');
    }

    private function wavOrder(float $price = 100): Order
    {
        $product = Product::factory()->create(['price' => $price, 'stock' => 20]);

        return OrderPlacement::place(['name' => 'Aya Koné', 'phone' => '0700000001'], [$product->id => 1], paymentMethod: PaymentMethod::Wave);
    }

    public function test_the_payment_page_shows_the_merchant_number_and_needs_a_signed_link(): void
    {
        $order = $this->wavOrder();

        $this->get(route('checkout.pay', $order->number))->assertForbidden();
        $this->get($order->payUrl())->assertOk()->assertSee('0500000001')->assertSee('Envoyer ma preuve de paiement');
    }

    public function test_a_customer_declares_his_transfer_with_a_screenshot_and_it_waits_for_the_manager(): void
    {
        $order = $this->wavOrder();

        $this->post(URL::signedRoute('checkout.pay.store', ['order' => $order->number]), [
            'reference' => 'WV123456', 'amount' => 100, 'proof' => UploadedFile::fake()->image('capture.png'),
        ])->assertRedirect();

        $payment = OrderPayment::query()->firstOrFail();
        $this->assertSame(PaymentProofStatus::Pending, $payment->status);
        $this->assertSame($order->id, $payment->order_id);
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertSame(PaymentStatus::Unpaid, $order->fresh()->payment_status);
    }

    public function test_the_reference_is_required_and_the_number_of_waiting_proofs_is_limited(): void
    {
        Setting::putMany(['payment_proof_max_per_order' => 1]);
        $order = $this->wavOrder();
        $url = URL::signedRoute('checkout.pay.store', ['order' => $order->number]);

        $this->post($url, ['amount' => 100])->assertSessionHasErrors('reference');
        $this->post($url, ['reference' => 'AAA111', 'amount' => 100])->assertSessionHasNoErrors();
        $this->post($url, ['reference' => 'BBB222', 'amount' => 100])->assertSessionHasErrors('reference');
        $this->assertSame(1, OrderPayment::query()->count());
    }

    public function test_a_cash_on_delivery_order_does_not_accept_a_payment(): void
    {
        $product = Product::factory()->create(['price' => 100, 'stock' => 5]);
        $order = OrderPlacement::place(['name' => 'Aya', 'phone' => '0700000002'], [$product->id => 1]);

        $this->post(URL::signedRoute('checkout.pay.store', ['order' => $order->number]), ['reference' => 'AAA111', 'amount' => 100])->assertSessionHasErrors('reference');
    }

    public function test_the_manager_confirms_in_part_then_in_full_and_can_reject(): void
    {
        $order = $this->wavOrder();
        $manager = User::factory()->admin()->create();
        $first = OrderPayment::factory()->create(['order_id' => $order->id, 'amount' => 100]);

        $this->actingAs($manager)->patch(route('admin.payments.review', $first), ['decision' => 'confirm', 'confirmed_amount' => 40])->assertRedirect();
        $order->refresh();
        $this->assertSame(PaymentStatus::Partial, $order->payment_status);
        $this->assertSame(40.0, (float) $order->amount_paid);
        $this->assertSame(60.0, $order->amountDue());

        $second = OrderPayment::factory()->create(['order_id' => $order->id, 'amount' => 60]);
        $this->actingAs($manager)->patch(route('admin.payments.review', $second), ['decision' => 'confirm', 'confirmed_amount' => 60]);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertNotNull($order->fresh()->paid_at);

        $third = OrderPayment::factory()->create(['order_id' => $this->wavOrder()->id]);
        $this->actingAs($manager)->patch(route('admin.payments.review', $third), ['decision' => 'reject', 'review_note' => 'Transaction introuvable']);
        $this->assertSame(PaymentProofStatus::Rejected, $third->fresh()->status);
        $this->assertSame(PaymentStatus::Unpaid, $third->order->fresh()->payment_status);
    }

    public function test_a_processed_payment_cannot_be_processed_twice_and_the_screenshot_is_for_the_team_only(): void
    {
        $order = $this->wavOrder();
        $payment = OrderPayment::factory()->create(['order_id' => $order->id, 'proof_path' => 'payment-proofs/x.png']);
        Storage::disk('local')->put('payment-proofs/x.png', 'img');
        $manager = User::factory()->admin()->create();

        $this->get(route('admin.payments.proof', $payment))->assertRedirect();
        $this->actingAs($manager)->get(route('admin.payments.proof', $payment))->assertOk();

        $this->actingAs($manager)->patch(route('admin.payments.review', $payment), ['decision' => 'confirm', 'confirmed_amount' => 50]);
        $this->actingAs($manager)->patch(route('admin.payments.review', $payment), ['decision' => 'confirm', 'confirmed_amount' => 50])->assertStatus(422);
        $this->assertSame(50.0, (float) $order->fresh()->amount_paid);
    }

    public function test_orders_are_found_by_number_alone_by_phone_alone_or_both_without_leaking_details(): void
    {
        $order = $this->wavOrder();
        $other = $this->wavOrder(50);

        $byNumber = $this->postJson(route('track.lookup'), ['number' => $order->number])->assertOk();
        $this->assertCount(1, $byNumber->json('orders'));
        $this->assertNotNull($byNumber->json('orders.0.payment.pay_url'));
        $byNumber->assertJsonMissingPath('orders.0.items')->assertJsonMissing(['shipping_address']);

        $this->postJson(route('track.lookup'), ['phone' => '0700000001'])->assertOk()->assertJsonCount(2, 'orders');
        $this->postJson(route('track.lookup'), ['number' => $other->number, 'phone' => '0700000001'])->assertOk()->assertJsonCount(1, 'orders');
        $this->postJson(route('track.lookup'), [])->assertUnprocessable();
        $this->postJson(route('track.lookup'), ['phone' => '0711111111'])->assertNotFound();
    }

    public function test_a_cancelled_order_shows_nothing_to_pay_and_the_account_offers_to_pay_unsettled_orders(): void
    {
        $order = $this->wavOrder();
        $customer = User::factory()->create();
        $order->update(['user_id' => $customer->id]);

        $this->actingAs($customer)->get(route('account'))->assertOk()->assertSee('à régler', false)->assertSee('Payer');

        OrderPlacement::changeStatus($order, OrderStatus::Cancelled);
        $this->assertSame(0.0, $order->fresh()->amountDue());
        $this->actingAs($customer)->get(route('account'))->assertDontSee('commande à régler', false);
    }

    public function test_the_manager_is_alerted_by_mail_when_a_proof_arrives_unless_the_alert_is_off(): void
    {
        Mail::fake();
        Setting::putMany(['mail_enabled' => true, 'contact_email' => 'gestion@boutique.test']);
        $order = $this->wavOrder();
        $url = URL::signedRoute('checkout.pay.store', ['order' => $order->number]);

        $this->post($url, ['reference' => 'AAA111', 'amount' => 100])->assertSessionHasNoErrors();
        Mail::assertSent(ShopMail::class, fn (ShopMail $mail): bool => $mail->hasTo('gestion@boutique.test') && str_contains($mail->envelope()->subject, $order->number));

        Mail::fake();
        Setting::putMany(['mail_admin_payment_proof' => false]);
        $this->post($url, ['reference' => 'BBB222', 'amount' => 100])->assertSessionHasNoErrors();
        Mail::assertNothingSent();
    }

    public function test_the_customer_is_told_when_his_payment_is_confirmed_or_refused(): void
    {
        Mail::fake();
        Setting::putMany(['mail_enabled' => true]);
        $product = Product::factory()->create(['price' => 100, 'stock' => 20]);
        $order = OrderPlacement::place(['name' => 'Aya Koné', 'phone' => '0700000001', 'email' => 'aya@client.test'], [$product->id => 1], paymentMethod: PaymentMethod::Wave);
        $manager = User::factory()->admin()->create();
        $first = OrderPayment::factory()->create(['order_id' => $order->id, 'amount' => 100]);
        $second = OrderPayment::factory()->create(['order_id' => $order->id, 'amount' => 60]);

        $this->actingAs($manager)->patch(route('admin.payments.review', $first), ['decision' => 'confirm', 'confirmed_amount' => 40]);
        Mail::assertSent(ShopMail::class, fn (ShopMail $mail): bool => $mail->hasTo('aya@client.test') && str_contains($mail->envelope()->subject, 'Paiement reçu'));

        $this->actingAs($manager)->patch(route('admin.payments.review', $second), ['decision' => 'reject', 'review_note' => 'Montant introuvable']);
        Mail::assertSent(ShopMail::class, fn (ShopMail $mail): bool => $mail->hasTo('aya@client.test') && str_contains($mail->envelope()->subject, 'Paiement non validé'));

        Mail::fake();
        Setting::putMany(['mail_customer_payment' => false]);
        $third = OrderPayment::factory()->create(['order_id' => $order->id, 'amount' => 60]);
        $this->actingAs($manager)->patch(route('admin.payments.review', $third), ['decision' => 'reject']);
        Mail::assertNothingSent();
    }

    public function test_the_dashboard_counts_the_proofs_waiting_for_review(): void
    {
        $manager = User::factory()->admin()->create();
        $order = $this->wavOrder();
        $this->actingAs($manager)->get(route('admin.dashboard'))->assertOk()->assertDontSee('preuve de paiement à vérifier');

        OrderPayment::factory()->create(['order_id' => $order->id]);

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('1 preuve de paiement à vérifier');
        $this->get(route('admin.orders.index', ['status' => 'all', 'proof' => 'pending']))->assertOk()->assertSee($order->number);
    }
}
