<?php

namespace App\Domains\Billing\Controllers;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use App\Domains\Billing\Services\StripeService;

class StripeWebhookController extends Controller
{
    protected $stripeService;

    public function __construct(StripeService $stripeService)
    {
        $this->stripeService = $stripeService;
    }

    public function handleWebhook(Request $request)
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('stripe-signature');

        if (!$sigHeader) {
            return response()->json(['error' => 'Missing signature'], 400);
        }

        try {
            $event = $this->stripeService->constructEvent($payload, $sigHeader);
        } catch (\UnexpectedValueException $e) {
            return response()->json(['error' => 'Invalid payload'], 400);
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        if ($event->type == 'payment_intent.succeeded') {
            $paymentIntent = $event->data->object;
            // Handle successful payment
        } elseif ($event->type == 'payment_intent.payment_failed') {
            $paymentIntent = $event->data->object;
            // Handle failed payment
        }

        return response()->json(['status' => 'success']);
    }
}
