<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderPayment;
use App\PaymentMethod;
use App\PaymentProofStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderPayment>
 */
class OrderPaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'method' => PaymentMethod::Wave,
            'amount' => 50,
            'reference' => strtoupper(fake()->bothify('??########')),
            'sender_phone' => '+2250700000001',
            'status' => PaymentProofStatus::Pending,
        ];
    }
}
