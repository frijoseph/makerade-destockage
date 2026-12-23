<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Customer;
use App\Models\InboxMessage;
use App\Models\Order;
use App\Models\User;
use App\Support\Messaging\CustomerMessenger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sends_a_message_to_a_group_and_customers_find_it_in_their_inbox(): void
    {
        $admin = User::factory()->admin()->create();
        $buyer = Customer::factory()->create();
        Order::factory()->create(['customer_id' => $buyer->id]);
        $newcomer = Customer::factory()->create();

        $this->actingAs($admin)->post(route('admin.campaigns.store'), [
            'subject' => 'Promos de fin d’année', 'body' => "Jusqu’à -71 %.\n\nProfitez-en.", 'audience' => 'with_orders', 'channels' => ['inbox'], 'url' => '/offres/promos-fin-annee',
        ])->assertRedirect();

        $campaign = Campaign::query()->firstOrFail();
        $this->assertSame('sent', $campaign->status);
        $this->assertSame(1, $campaign->recipients_count);
        $this->assertDatabaseHas('inbox_messages', ['customer_id' => $buyer->id, 'campaign_id' => $campaign->id]);
        $this->assertDatabaseMissing('inbox_messages', ['customer_id' => $newcomer->id]);
    }

    public function test_a_message_can_be_scheduled_and_is_sent_by_the_command_when_due(): void
    {
        $admin = User::factory()->admin()->create();
        Customer::factory()->count(2)->create();

        $this->actingAs($admin)->post(route('admin.campaigns.store'), [
            'subject' => 'Bientôt', 'body' => 'Message', 'audience' => 'all', 'channels' => ['inbox'], 'scheduled_at' => now()->addHour()->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $campaign = Campaign::query()->firstOrFail();
        $this->assertSame('scheduled', $campaign->status);
        $this->artisan('campaigns:dispatch')->assertSuccessful();
        $this->assertSame(0, InboxMessage::query()->count());

        $campaign->update(['scheduled_at' => now()->subMinute()]);
        $this->artisan('campaigns:dispatch')->assertSuccessful();
        $this->artisan('campaigns:dispatch')->assertSuccessful();

        $this->assertSame(2, InboxMessage::query()->count());
        $this->assertSame('sent', $campaign->fresh()->status);
    }

    public function test_selected_and_inactive_audiences(): void
    {
        $one = Customer::factory()->create();
        Customer::factory()->create();
        $old = Customer::factory()->create();
        Order::factory()->create(['customer_id' => $old->id, 'status' => 'delivered', 'placed_at' => now()->subDays(90)]);

        $selected = Campaign::factory()->create(['audience' => 'selected', 'customer_ids' => [$one->id]]);
        $inactive = Campaign::factory()->create(['audience' => 'inactive', 'audience_days' => 60]);

        $this->assertSame([$one->id], CustomerMessenger::audience($selected)->pluck('id')->all());
        $this->assertSame([$old->id], CustomerMessenger::audience($inactive)->pluck('id')->all());
    }

    public function test_customer_reads_only_own_messages(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $mine = InboxMessage::factory()->create(['customer_id' => $customer->id, 'subject' => 'Pour vous']);
        $other = InboxMessage::factory()->create();

        $this->actingAs($user)->get(route('account'))->assertOk()->assertSee('Pour vous');
        $this->actingAs($user)->post(route('account.inbox.read', $mine))->assertRedirect();
        $this->assertNotNull($mine->fresh()->read_at);
        $this->actingAs($user)->post(route('account.inbox.read', $other))->assertNotFound();
    }

    public function test_validation_requires_a_channel_and_audience_details(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.campaigns.store'), ['subject' => 'x', 'body' => 'y', 'audience' => 'selected'])
            ->assertSessionHasErrors(['channels', 'customer_ids']);
    }
}
