<?php

namespace App\Support\Messaging;

use App\Mail\ShopMail;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\InboxMessage;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\OrderStatus;
use App\Support\Push;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends a campaign (a message written by the shop) to a group of customers or to one customer,
 * through the e-mail, the customer area inbox and the web push channels.
 */
class CustomerMessenger
{
    /**
     * Customers targeted by a campaign.
     *
     * @return Builder<Customer>
     */
    public static function audience(Campaign $campaign): Builder
    {
        $billable = array_map(fn (OrderStatus $status): string => $status->value, OrderStatus::billable());

        return Customer::query()->when(true, fn (Builder $query) => match ($campaign->audience) {
            'with_orders' => $query->whereHas('orders'),
            'no_orders' => $query->whereDoesntHave('orders'),
            'inactive' => $query->whereHas('orders')->whereDoesntHave('orders', fn (Builder $orders) => $orders->where('placed_at', '>=', now()->subDays(max(1, (int) $campaign->audience_days)))->whereIn('status', $billable)),
            'selected' => $query->whereIn('id', (array) $campaign->customer_ids),
            default => $query,
        });
    }

    /**
     * Delivers the campaign now. Returns the number of customers reached, per channel.
     *
     * @return array{recipients: int, mail: int, inbox: int, push: int}
     */
    public static function send(Campaign $campaign): array
    {
        $channels = (array) $campaign->channels;
        $result = ['recipients' => 0, 'mail' => 0, 'inbox' => 0, 'push' => 0];

        self::audience($campaign)->orderBy('id')->chunkById(100, function ($customers) use ($campaign, $channels, &$result): void {
            foreach ($customers as $customer) {
                $result['recipients']++;
                self::deliver($campaign, $customer, $channels, $result);
            }
        });

        $campaign->update(['status' => 'sent', 'sent_at' => now(), 'recipients_count' => $result['recipients'], 'delivered' => $result]);

        return $result;
    }

    /**
     * @param  list<string>  $channels
     * @param  array{recipients: int, mail: int, inbox: int, push: int}  $result
     */
    private static function deliver(Campaign $campaign, Customer $customer, array $channels, array &$result): void
    {
        if (in_array('inbox', $channels, true)) {
            InboxMessage::query()->create([
                'customer_id' => $customer->id,
                'campaign_id' => $campaign->id,
                'subject' => $campaign->subject,
                'body' => $campaign->body,
                'button_label' => $campaign->button_label,
                'url' => $campaign->url,
            ]);
            $result['inbox']++;
        }

        if (in_array('mail', $channels, true) && Setting::get('mail_enabled') && filter_var($customer->email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($customer->email)->send(new ShopMail(
                    mailSubject: $campaign->subject,
                    paragraphs: array_values(array_filter(preg_split('/\R{2,}/', trim($campaign->body)) ?: [])),
                    greeting: 'Bonjour '.explode(' ', trim($customer->name))[0].',',
                    actionLabel: $campaign->url ? ($campaign->button_label ?: 'Voir') : null,
                    actionUrl: $campaign->url ? url($campaign->url) : null,
                ));
                $result['mail']++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if (in_array('push', $channels, true) && Push::enabled()) {
            $subscriptions = PushSubscription::query()
                ->where('audience', '!=', PushSubscription::AUDIENCE_ADMIN)
                ->where(fn (Builder $query) => $query
                    ->when($customer->user_id, fn (Builder $query) => $query->orWhere('user_id', $customer->user_id))
                    ->orWhereIn('order_id', $customer->orders()->select('id')))
                ->get();

            if ($subscriptions->isNotEmpty()) {
                Push::send($subscriptions, Push::message($campaign->subject, mb_substr(strip_tags($campaign->body), 0, 140), $campaign->url ? url($campaign->url) : route('account'), 'campaign-'.$campaign->id));
                $result['push']++;
            }
        }
    }
}
