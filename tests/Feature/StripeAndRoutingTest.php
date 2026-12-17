<?php

namespace Tests\Feature;

use App\Domains\Billing\Controllers\StripeWebhookController;
use App\Domains\Billing\Services\StripeService;
use App\Domains\Dispatch\Services\RoutingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** StripeService and its webhook (no network: the Stripe client is swapped out), and OSRM routing. */
class StripeAndRoutingTest extends TestCase
{
    private const WEBHOOK_SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('STRIPE_SECRET=sk_test_unit');
        putenv('STRIPE_WEBHOOK_SECRET='.self::WEBHOOK_SECRET);
    }

    protected function tearDown(): void
    {
        putenv('STRIPE_SECRET');
        putenv('STRIPE_WEBHOOK_SECRET');
        putenv('OSRM_BASE_URL');
        parent::tearDown();
    }

    /** A StripeService whose client records calls and answers from $answers. */
    private function stripe(array $answers, array &$calls): StripeService
    {
        $service = new StripeService();
        $client = new class($answers, $calls) {
            public function __construct(private array $answers, private array &$calls) {}
            public function __get($resource)
            {
                $answers = $this->answers;
                $calls = &$this->calls;
                return new class($resource, $answers, $calls) {
                    public function __construct(private string $resource, private array $answers, private array &$calls) {}
                    public function __call($method, $args)
                    {
                        $this->calls[] = ["{$this->resource}.{$method}", $args[0]];
                        return $this->answers["{$this->resource}.{$method}"] ?? (object) ['id' => 'obj_1'];
                    }
                };
            }
        };
        (fn () => $this->stripe = $client)->call($service);
        return $service;
    }

    public function test_customer_and_payment_intent_calls(): void
    {
        $calls = [];
        $stripe = $this->stripe([], $calls);
        $stripe->createCustomer('pat@example.com', 'Pat');
        $stripe->createPaymentIntent(4999, 'usd', 'cus_1');
        $this->assertSame([
            ['customers.create', ['email' => 'pat@example.com', 'name' => 'Pat']],
            ['paymentIntents.create', ['amount' => 4999, 'currency' => 'usd', 'customer' => 'cus_1']],
        ], $calls);
    }

    public function test_charge_customer_confirms_off_session_with_the_first_card(): void
    {
        $calls = [];
        $stripe = $this->stripe(['paymentMethods.all' => (object) ['data' => [(object) ['id' => 'pm_1'], (object) ['id' => 'pm_2']]]], $calls);
        $stripe->chargeCustomer('cus_1', 2500);
        $this->assertEquals(['payment_method' => 'pm_1', 'off_session' => true, 'confirm' => true, 'currency' => 'usd'], array_intersect_key($calls[1][1], array_flip(['payment_method', 'off_session', 'confirm', 'currency'])));

        $none = $this->stripe(['paymentMethods.all' => (object) ['data' => []]], $calls);
        $this->expectExceptionMessage('No payment methods found');
        $none->chargeCustomer('cus_2', 2500);
    }

    private function signed(string $payload, string $secret = self::WEBHOOK_SECRET): Request
    {
        $time = time();
        $request = Request::create('/api/v1/webhooks/stripe', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $payload);
        $request->headers->set('stripe-signature', "t=$time,v1=".hash_hmac('sha256', "$time.$payload", $secret));
        return $request;
    }

    public function test_webhook_verifies_the_signature_before_acting(): void
    {
        $controller = new StripeWebhookController(new StripeService());
        foreach (['payment_intent.succeeded', 'payment_intent.payment_failed', 'customer.created'] as $type) {
            $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => ['id' => 'pi_1', 'object' => 'payment_intent']]]);
            $this->assertSame(['status' => 'success'], $controller->handleWebhook($this->signed($payload))->getData(true), $type);
        }

        $this->assertSame(['error' => 'Missing signature'], $controller->handleWebhook(Request::create('/', 'POST', [], [], [], [], '{}'))->getData(true));
        $this->assertSame(['error' => 'Invalid signature'], $controller->handleWebhook($this->signed('{"type":"x"}', 'whsec_other'))->getData(true));
        $bad = $controller->handleWebhook($this->signed('not json'));
        $this->assertSame([400, ['error' => 'Invalid payload']], [$bad->getStatusCode(), $bad->getData(true)]);
    }

    public function test_routing_orders_waypoints_from_osrm(): void
    {
        putenv('OSRM_BASE_URL=http://osrm.test');
        Http::fake(['osrm.test/*' => Http::response([
            'code' => 'Ok',
            'waypoints' => [['name' => 'B', 'waypoint_index' => 2], ['name' => 'A', 'waypoint_index' => 0], ['name' => 'C', 'waypoint_index' => 1]],
            'trips' => [['duration' => 900.5, 'distance' => 12000, 'geometry' => 'abc']],
        ])]);

        $route = (new RoutingService())->optimizeRoute([[-111.85, 40.39], [-111.70, 40.30], [-111.65, 40.23]]);
        $this->assertSame(['A', 'C', 'B'], array_column($route['sequence'], 'name'));
        $this->assertSame([900.5, 12000, 'abc'], [$route['duration'], $route['distance'], $route['geometry']]);
        Http::assertSent(fn ($r) => $r->url() === 'http://osrm.test/trip/v1/driving/-111.85,40.39;-111.7,40.3;-111.65,40.23?source=first&destination=last&roundtrip=false');
    }

    public function test_routing_errors(): void
    {
        putenv('OSRM_BASE_URL=http://osrm.test');
        Http::fakeSequence('osrm.test/*')->push(['code' => 'NoTrips'])->push('down', 502);
        $routing = new RoutingService();
        try {
            $routing->optimizeRoute([[0, 0], [1, 1]]);
            $this->fail('Expected NoTrips to throw');
        } catch (\Exception $e) {
            $this->assertSame('OSRM routing failed: NoTrips', $e->getMessage());
        }
        $this->expectExceptionMessage('OSRM API error: 502');
        $routing->optimizeRoute([[0, 0], [1, 1]]);
    }
}
