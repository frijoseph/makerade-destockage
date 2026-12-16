<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCustomerCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_admin_can_add_a_customer(): void
    {
        $this->postJson(route('admin.customers.store'), ['name' => 'Awa Koné', 'phone' => '+2250700000001', 'city' => 'Abidjan'])
            ->assertCreated()
            ->assertJsonPath('message', 'Client « Awa Koné » ajouté.');

        $this->assertDatabaseHas('customers', ['name' => 'Awa Koné', 'phone' => '+2250700000001', 'city' => 'Abidjan']);
    }

    public function test_a_customer_needs_a_name_and_a_new_phone_number(): void
    {
        Customer::factory()->create(['phone' => '+2250700000002']);

        $this->postJson(route('admin.customers.store'), ['name' => '', 'phone' => '+2250700000002'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone']);
    }

    public function test_customer_pages_offer_to_add_a_customer_and_an_order(): void
    {
        $customer = Customer::factory()->create(['name' => 'Moussa Traoré', 'phone' => '+2250700000003']);

        $this->get(route('admin.customers.index'))->assertOk()->assertSee('Ajouter un client')->assertSee(route('admin.orders.create'));
        $this->get(route('admin.customers.show', $customer))->assertOk()->assertSee(route('admin.orders.create', ['customer' => $customer->id]), false);
    }

    public function test_order_form_is_prefilled_from_a_customer(): void
    {
        $customer = Customer::factory()->create(['name' => 'Moussa Traoré', 'city' => 'Bouaké']);

        $this->get(route('admin.orders.create', ['customer' => $customer->id]))
            ->assertOk()
            ->assertSee('Moussa Traoré')
            ->assertSee('Bouaké');
    }
}
