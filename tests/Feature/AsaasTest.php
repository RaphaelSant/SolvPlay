<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Asaas\AsaasBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class AsaasTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    private const TOKEN = 'webhook-token-de-teste-1234567890';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Setting::put('asaas_environment', 'sandbox');
        Setting::put('asaas_api_key', '$aact_teste', true);
        Setting::put('asaas_webhook_token', self::TOKEN, true);
        // Passe 30 dias está fora da vitrine, mas os testes de pagamento único o usam
        Plan::where('kind', 'one_time')->update(['active' => true]);
    }

    private function fakeAsaas(array &$calls): void
    {
        Http::fake(function (Request $r) use (&$calls) {
            $calls[] = $r->method().' '.parse_url($r->url(), PHP_URL_PATH);
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                str_ends_with($path, '/customers') && $r->method() === 'GET' => Http::response(['data' => []]),
                str_ends_with($path, '/customers') => Http::response(['id' => 'cus_1']),
                str_ends_with($path, '/payments') && $r->method() === 'POST' => Http::response([
                    'id' => 'pay_1', 'customer' => 'cus_1', 'status' => 'PENDING', 'billingType' => $r['billingType'],
                    'value' => $r['value'], 'dueDate' => $r['dueDate'], 'externalReference' => $r['externalReference'],
                    'invoiceUrl' => 'https://sandbox.asaas.com/i/1',
                ]),
                str_contains($path, '/payments/pay_1') => Http::response([
                    'id' => 'pay_1', 'customer' => 'cus_1', 'status' => 'RECEIVED', 'billingType' => 'PIX',
                    'value' => 24.9, 'netValue' => 23.91, 'dueDate' => today()->toDateString(), 'paymentDate' => today()->toDateString(),
                ]),
                default => Http::response([], 404),
            };
        });
    }

    private function buyer(): User
    {
        $u = User::factory()->create();
        $u->setDocument('52998224725');
        $u->save();

        return $u;
    }

    public function test_one_time_checkout_is_idempotent(): void
    {
        $calls = [];
        $this->fakeAsaas($calls);
        $plan = Plan::where('kind', 'one_time')->firstOrFail();
        $user = $this->buyer();
        $svc = app(AsaasBillingService::class);

        $p1 = $svc->checkout($user, $plan, 'PIX');
        $p2 = $svc->checkout($user->fresh(), $plan, 'PIX');

        $this->assertSame($p1->id, $p2->id);
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, collect($calls)->filter(fn ($c) => $c === 'POST /v3/payments')->count());
        Http::assertSent(fn (Request $r) => $r->hasHeader('access_token', '$aact_teste'));
    }

    public function test_webhook_rejects_invalid_token(): void
    {
        $body = ['id' => 'evt_1', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_x']];
        $this->postJson('/webhooks/asaas', $body)->assertStatus(401);
        $this->postJson('/webhooks/asaas', $body, ['asaas-access-token' => 'errado'])->assertStatus(401);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_webhook_confirms_payment_grants_plan_and_ignores_duplicates(): void
    {
        $calls = [];
        $this->fakeAsaas($calls);
        $plan = Plan::where('kind', 'one_time')->firstOrFail();
        $user = $this->buyer();
        $payment = app(AsaasBillingService::class)->checkout($user, $plan, 'PIX');

        $body = ['id' => 'evt_2', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'status' => 'RECEIVED']];
        $this->postJson('/webhooks/asaas', $body, ['asaas-access-token' => self::TOKEN])->assertOk();
        $this->postJson('/webhooks/asaas', $body, ['asaas-access-token' => self::TOKEN])->assertOk()->assertJson(['message' => 'duplicate ignored']);

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertSame('received', $payment->fresh()->status->value);
        $user->refresh();
        $this->assertSame($plan->id, $user->plan_id);
        $this->assertTrue($user->plan_expires_at->isFuture());
    }

    public function test_settings_are_encrypted_at_rest(): void
    {
        $raw = \DB::table('settings')->where('key', 'asaas_api_key')->value('value');
        $this->assertNotSame('$aact_teste', $raw);
        $this->assertSame('$aact_teste', Setting::get('asaas_api_key'));
    }
    /** Assinatura: troca de plano só cancela a antiga quando a nova é paga. */
    private function fakeSubscriptions(): void
    {
        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                str_ends_with($path, '/customers') && $r->method() === 'GET' => Http::response(['data' => []]),
                str_ends_with($path, '/customers') => Http::response(['id' => 'cus_1']),
                str_ends_with($path, '/subscriptions') && $r->method() === 'POST' => Http::response(['id' => 'sub_new', 'externalReference' => $r['externalReference']]),
                str_ends_with($path, '/subscriptions/sub_new/payments') => Http::response(['data' => [[
                    'id' => 'pay_new', 'customer' => 'cus_1', 'subscription' => 'sub_new', 'status' => 'PENDING', 'billingType' => 'PIX',
                    'value' => 199, 'dueDate' => today()->toDateString(),
                ]]]),
                str_contains($path, '/payments/pay_new') => Http::response([
                    'id' => 'pay_new', 'customer' => 'cus_1', 'subscription' => 'sub_new', 'status' => 'RECEIVED', 'billingType' => 'PIX',
                    'value' => 199, 'dueDate' => today()->toDateString(), 'paymentDate' => today()->toDateString(),
                ]),
                $r->method() === 'DELETE' => Http::response(['deleted' => true]),
                default => Http::response([], 404),
            };
        });
    }

    public function test_switching_plan_keeps_active_subscription_until_new_one_is_paid(): void
    {
        $this->fakeSubscriptions();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        $other = Plan::where('kind', 'subscription')->where('slug', '<>', 'pro')->firstOrFail();
        $other->update(['active' => true]);
        $user = $this->buyer();
        $active = \App\Models\Subscription::create([
            'user_id' => $user->id, 'plan_id' => $pro->id, 'billing_type' => 'PIX', 'value_cents' => 1990, 'cycle' => 'MONTHLY',
            'status' => 'active', 'next_due_date' => today()->addMonth(), 'environment' => 'sandbox', 'asaas_subscription_id' => 'sub_old',
        ]);

        $payment = app(AsaasBillingService::class)->checkout($user, $other, 'PIX');
        $this->assertSame('active', $active->fresh()->status->value); // desistir não perde o Pro

        $body = ['id' => 'evt_9', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_new', 'status' => 'RECEIVED']];
        $this->postJson('/webhooks/asaas', $body, ['asaas-access-token' => self::TOKEN])->assertOk();

        $this->assertTrue($payment->fresh()->status->isPaid());
        $this->assertSame('cancelled', $active->fresh()->status->value);
        $this->assertSame('Troca de plano', $active->fresh()->cancel_reason);
        $this->assertSame($other->id, $user->fresh()->plan_id);
    }

    public function test_only_free_and_pro_are_listed(): void
    {
        $this->seed(\Database\Seeders\PlanSeeder::class);
        Plan::where('kind', 'one_time')->update(['active' => false]);
        $names = Plan::active()->pluck('name')->all();
        $this->assertSame(['Grátis', 'Pro'], $names);
        $this->assertSame(2, Plan::where('kind', 'free')->first()->limits['max_events_month']);
    }
}
