<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\Popup;
use App\Models\Setting;
use App\Models\WheelSpin;
use App\Support\Analytics\VisitTracker;
use App\Support\CartResolver;
use App\Support\Money;
use App\Support\OrderPlacement;
use App\Support\Phone;
use App\Support\Promotions;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Storefront promotion endpoints: cart price preview, pop-up statistics and the spin-to-win wheel.
 */
class PromoController extends Controller
{
    /**
     * Preview of the cart total with a promo code (or the best automatic promotion). Nothing is stored.
     */
    public function coupon(Request $request): JsonResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'), $request->input('phone_country'))]);

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'regex:/^\+\d{8,15}$/'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['integer', 'min:1', 'max:99'],
        ]);

        try {
            ['subtotal' => $subtotal, 'deal' => $deal, 'offers' => $offers, 'code_base' => $codeBase] = CartResolver::pricing($data['items']);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        try {
            $promotion = Promotions::resolveWithOffers($codeBase, $offers['amount'], CartResolver::hasPack($data['items']), $data['code'] ?? null, $data['phone'] ?? null);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        $discount = min($promotion['discount'] + $offers['amount'] + $deal['amount'], $subtotal);
        $shipping = $promotion['free_shipping'] || $deal['free_shipping'] ? 0.0 : OrderPlacement::shippingFeeFor($subtotal, $data['city'] ?? null);
        $coupon = $promotion['coupon'];

        return response()->json([
            'subtotal' => $subtotal,
            'discount' => $discount,
            'offers' => $offers['applied'],
            'promotions' => $deal['applied'],
            'gifts' => array_map(fn (array $line): array => [
                'name' => trim($line['product']->name.($line['variant'] ? " ({$line['variant']->name})" : '')),
                'qty' => $line['quantity'],
                'image' => $line['variant']?->image_url ?: $line['product']->image_url,
            ], $deal['gifts']),
            'hints' => $deal['hints'],
            'free_shipping' => $promotion['free_shipping'] || $deal['free_shipping'],
            'shipping' => $shipping,
            'total' => $subtotal - $discount + $shipping,
            'coupon' => $coupon ? [
                'code' => $coupon->code,
                'label' => $coupon->label ?: $coupon->benefit(),
                'benefit' => $coupon->benefit(),
                'auto' => $promotion['auto'],
            ] : null,
            'formatted' => ['discount' => Money::format($discount)],
        ]);
    }

    /**
     * Counts a pop-up impression or click.
     */
    public function event(Request $request, Popup $popup): JsonResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(['impression', 'click'])]])['type'];

        $popup->increment($type === 'click' ? 'clicks' : 'impressions');

        return response()->json(['ok' => true]);
    }

    /**
     * One spin per e-mail and wheel. The prize is drawn here, never in the browser.
     */
    public function spin(Request $request): JsonResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone'), $request->input('phone_country'))]);

        $data = $request->validate([
            'popup_id' => ['required', 'integer'],
            'phone' => ['nullable', 'string', 'regex:/^\+\d{8,15}$/', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:phone'],
        ], ['phone.required_without' => 'Indiquez votre numéro de téléphone pour jouer.', 'phone.regex' => 'Numéro de téléphone invalide.', 'email.required_without' => 'Indiquez votre numéro de téléphone pour jouer.']);

        $popup = Popup::query()->live()->where('kind', 'wheel')->find($data['popup_id']);
        $segments = collect((array) $popup?->segments)->values();

        if (! $popup || $segments->isEmpty()) {
            return response()->json(['message' => 'Cette animation n’est plus disponible.'], 404);
        }

        $phone = $data['phone'] ?? null;
        $email = isset($data['email']) ? mb_strtolower($data['email']) : null;

        $already = response()->json(['message' => 'Vous avez déjà tenté votre chance avec ce numéro. Un seul tour par personne !'], 422);

        $maxPerIp = (int) Setting::get('wheel_max_per_ip_day');

        if ($request->cookie('mk_spun_'.$popup->id) || ($maxPerIp > 0 && WheelSpin::query()->where('ip', $request->ip())->where('created_at', '>=', now()->subDay())->count() >= $maxPerIp)) {
            return response()->json(['message' => 'Vous avez déjà joué depuis cet appareil ou cette connexion. Revenez demain, ou profitez de nos autres offres !'], 429);
        }

        // two requests at the same time for the same person must not both play
        $lock = Cache::lock('wheel-spin:'.$popup->id.':'.sha1((string) ($phone ?: $email)), 15);

        if (! $lock->get()) {
            return $already;
        }

        try {
            $alreadyPlayed = WheelSpin::query()->where('popup_id', $popup->id)
                ->where(fn ($query) => $query
                    ->when($phone, fn ($query) => $query->orWhere('phone', $phone))
                    ->when($email, fn ($query) => $query->orWhere('email', $email)))
                ->exists();

            if ($alreadyPlayed) {
                return $already;
            }

            $index = $this->drawSegment($segments->all());
            $segment = $segments[$index];
            $code = $this->personalPrize($segment, $phone ?: '');

            try {
                WheelSpin::query()->create([
                    'popup_id' => $popup->id,
                    'phone' => $phone,
                    'email' => $email,
                    'prize' => (string) ($segment['label'] ?? ''),
                    'coupon_code' => $code ?: null,
                    'ip' => $request->ip(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return $already;
            }
        } finally {
            $lock->release();
        }

        Cookie::queue(Cookie::make('mk_spun_'.$popup->id, '1', 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));
        VisitTracker::event($request, 'wheel_spin', (string) ($segment['label'] ?? ''));
        NewsletterSubscriber::subscribe($phone, $email);
        $popup->increment('clicks');

        return response()->json([
            'index' => $index,
            'label' => (string) ($segment['label'] ?? ''),
            'code' => $code ?: null,
            'won' => $code !== '',
        ]);
    }

    /**
     * The code won on a segment: a personal, single-use copy of the prize coupon reserved to the winner's phone number
     * (a coupon without a phone number is given as is). Empty when the segment gives nothing or the prize stock is gone.
     *
     * @param  array<string, mixed>  $segment
     */
    private function personalPrize(array $segment, string $phone): string
    {
        $code = Coupon::normalize($segment['coupon_code'] ?? '');

        if ($code === '') {
            return '';
        }

        return DB::transaction(function () use ($code, $phone): string {
            $template = Coupon::query()->usable()->where('code', $code)->lockForUpdate()->first();

            if (! $template) {
                return '';
            }

            if ($phone === '') {
                return $template->code;
            }

            $template->increment('used_count');

            return Coupon::issuePersonal($template, $phone, (int) Setting::get('wheel_code_days'))?->code ?? '';
        });
    }

    /**
     * Weighted random draw among the prizes that can still be given: a sector whose code is expired, disabled or
     * out of stock never comes up, so the wheel does not announce a prize and then give nothing. Segments with a
     * zero weight never win unless every available weight is zero.
     *
     * @param  list<array<string, mixed>>  $segments
     */
    private function drawSegment(array $segments): int
    {
        $codes = array_values(array_filter(array_map(fn (array $segment): string => Coupon::normalize($segment['coupon_code'] ?? ''), $segments)));
        $usable = Coupon::query()->usable()->whereIn('code', $codes)->pluck('code')->all();
        $available = array_keys(array_filter($segments, function (array $segment) use ($usable): bool {
            $code = Coupon::normalize($segment['coupon_code'] ?? '');

            return $code === '' || in_array($code, $usable, true);
        }));

        if ($available === []) {
            $available = array_keys($segments);
        }

        $weights = [];

        foreach ($available as $index) {
            $weights[$index] = max(0, (int) ($segments[$index]['weight'] ?? 0));
        }

        $total = array_sum($weights);

        if ($total === 0) {
            return $available[random_int(0, count($available) - 1)];
        }

        $pick = random_int(1, $total);

        foreach ($weights as $index => $weight) {
            $pick -= $weight;

            if ($pick <= 0) {
                return $index;
            }
        }

        return array_key_last($weights);
    }
}
