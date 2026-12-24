<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\OrderChannel;
use App\OrderStatus;
use App\PaymentMethod;
use App\PaymentProofStatus;
use App\PaymentStatus;
use App\Support\Mail\Notifier;
use App\Support\Money;
use App\Support\OrderPayments;
use App\Support\OrderPlacement;
use App\Support\Push;
use App\Support\SalesReport;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = $this->activeStatus($request);

        $orders = Order::query()
            ->with('customer')
            ->withSum('items as units', 'quantity')
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($request->query('payment'), fn ($query, $payment) => $query->where('payment_status', $payment))
            ->when($request->query('proof') === 'pending', fn ($query) => $query->whereHas('payments', fn ($payments) => $payments->where('status', PaymentProofStatus::Pending)))
            ->when($request->query('channel'), fn ($query, $channel) => $query->where('channel', $channel))
            ->when($request->query('method'), fn ($query, $method) => $query->where('payment_method', $method))
            ->when($this->placedBetween($request), fn ($query, array $range) => $query->whereBetween('placed_at', $range))
            ->when($request->query('q'), function ($query, $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($query) => $query
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%"));
                });
            })
            ->when($status === 'all', fn ($query) => $query->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [OrderStatus::Pending->value]))
            ->latest('placed_at')
            ->paginate(20)
            ->withQueryString();

        $statusCounts = Order::query()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return view('admin.orders.index', compact('orders', 'statusCounts', 'status'));
    }

    /**
     * Status tab shown: `pending` by default (orders to handle first), `all` to list everything.
     */
    private function activeStatus(Request $request): string
    {
        $status = (string) $request->query('status');

        if ($status === 'all' || OrderStatus::tryFrom($status) !== null) {
            return $status;
        }

        return OrderStatus::Pending->value;
    }

    /**
     * Date range of the period filter (quick period or from / to dates), or null for no restriction.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}|null
     */
    private function placedBetween(Request $request): ?array
    {
        $from = $request->query('from');
        $to = $request->query('to');

        if ($from || $to) {
            $report = SalesReport::fromRequest(null, $from ? (string) $from : null, $to ? (string) $to : null);

            return [$report->from, $report->to];
        }

        $period = (string) $request->query('period');

        if (! array_key_exists($period, SalesReport::PERIODS) || $period === 'custom') {
            return null;
        }

        $report = new SalesReport($period);

        return [$report->from, $report->to];
    }

    public function create(Request $request): View
    {
        return view('admin.orders.create', [
            'customer' => Customer::query()->find($request->integer('customer')),
            'products' => Product::query()->active()->with(['brand', 'variants'])->orderBy('name')->get(),
        ]);
    }

    public function store(StoreOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $lines = collect($data['items'])->mapWithKeys(fn (array $item): array => [$item['product_id'] => (int) $item['quantity']])->all();

        try {
            $order = OrderPlacement::place(
                $data['customer'],
                $lines,
                OrderChannel::from($data['channel']),
                PaymentMethod::from($data['payment_method']),
                $data['notes'] ?? null,
                $request->user(),
                (float) ($data['discount'] ?? 0),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['items' => $exception->getMessage()]);
        }

        return redirect()->route('admin.orders.show', $order)->with('status', "Commande {$order->number} créée.");
    }

    public function show(Order $order): View
    {
        $order->load(['customer', 'items.product', 'stockMovements', 'payments.reviewer', 'shippingFeeSetter']);

        return view('admin.orders.show', compact('order'));
    }

    /**
     * Compact order summary shown in a modal from the orders list.
     */
    public function preview(Order $order): View
    {
        $order->load(['customer', 'items']);

        return view('admin.orders.partials.quick', compact('order'));
    }

    /**
     * Printable delivery note, receipt or thermal ticket.
     */
    public function print(Request $request, Order $order, string $document): View
    {
        $order->load(['customer', 'items']);

        return view('documents.order', [
            'order' => $order,
            'mode' => $document,
            'auto' => $request->boolean('auto'),
            'back' => route('admin.orders.show', $order),
            'switch' => collect(['delivery' => 'Bon de livraison', 'receipt' => 'Reçu', 'ticket' => 'Ticket'])
                ->map(fn (string $label, string $key): array => ['label' => $label, 'url' => route('admin.orders.print', [$order, $key]), 'on' => $key === $document])
                ->values()->all(),
        ]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::enum(OrderStatus::class)]]);

        try {
            $previous = $order->status;
            OrderPlacement::changeStatus($order, OrderStatus::from($validated['status']), $request->user());
        } catch (DomainException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        if ($order->status !== $previous) {
            Notifier::orderStatusChanged($order);
            Push::orderStatusChanged($order);
        }

        $refundNote = $order->status === OrderStatus::Cancelled && $previous !== OrderStatus::Cancelled && $order->payment_status === PaymentStatus::Paid
            ? ' Cette commande était déjà payée : pensez à rembourser le client, puis passez son paiement sur « Remboursée ».'
            : '';

        return back()->with('status', 'Statut mis à jour : '.$order->status->label().'.'.$refundNote);
    }

    /**
     * Delivery fee agreed with the customer. The customer is not notified: the team tells them the new total.
     */
    public function updateShipping(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate(
            ['shipping_fee' => ['required', 'numeric', 'min:0', 'max:1000000']],
            attributes: ['shipping_fee' => 'frais de livraison'],
        );

        $paidBefore = (float) $order->amount_paid;

        try {
            OrderPlacement::changeShippingFee($order, (float) $validated['shipping_fee'], $request->user());
        } catch (DomainException $exception) {
            return back()->withErrors(['shipping_fee' => $exception->getMessage()]);
        }

        $overpayment = $paidBefore - (float) $order->total;
        $refundNote = $overpayment > 0 && $order->payment_status !== PaymentStatus::Refunded ? ' Le client a payé '.Money::format($overpayment).' de trop : pensez à le rembourser.' : '';

        return back()->with('status', 'Livraison mise à jour : '.$order->shippingLabel().', total '.Money::format($order->total).'. Le client n’est pas prévenu automatiquement.'.$refundNote);
    }

    /**
     * Confirms (fully or partly) or rejects a payment declared by the customer.
     */
    public function reviewPayment(Request $request, OrderPayment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['confirm', 'reject'])],
            'confirmed_amount' => ['nullable', 'numeric', 'min:0'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        abort_unless($payment->status === PaymentProofStatus::Pending, 422, 'Ce paiement a déjà été traité.');

        $payment = OrderPayments::review($payment, $validated['decision'] === 'confirm', isset($validated['confirmed_amount']) ? (float) $validated['confirmed_amount'] : null, $validated['review_note'] ?? null, $request->user());
        $order = $payment->order->refresh();

        Notifier::paymentReviewed($order, $payment);
        Push::paymentReviewed($order, $payment);

        return back()->with('status', $payment->status === PaymentProofStatus::Confirmed
            ? 'Paiement confirmé : '.$order->payment_status->label().' ('.number_format((float) $order->amount_paid, 0, ',', ' ').' sur '.number_format((float) $order->total, 0, ',', ' ').').'
            : 'Paiement refusé.');
    }

    /**
     * The screenshot sent by the customer (kept on the private disk, shown to the team only).
     */
    public function proof(OrderPayment $payment): BinaryFileResponse
    {
        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

        return response()->file(Storage::disk('local')->path($payment->proof_path));
    }

    public function updatePayment(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'payment_status' => ['required', Rule::enum(PaymentStatus::class)],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
        ]);

        $order->payment_method = PaymentMethod::from($validated['payment_method']);
        OrderPlacement::changePaymentStatus($order, PaymentStatus::from($validated['payment_status']));

        return back()->with('status', 'Paiement mis à jour.');
    }
}
