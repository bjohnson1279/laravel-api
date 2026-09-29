<?php

namespace App\Domains\Billing\Services;

use Stripe\StripeClient;
use Stripe\Webhook;

class StripeService
{
    protected $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(env('STRIPE_SECRET'));
    }

    public function createCustomer($email, $name)
    {
        return $this->stripe->customers->create([
            'email' => $email,
            'name' => $name,
        ]);
    }

    public function createPaymentIntent($amount, $currency, $customerId)
    {
        return $this->stripe->paymentIntents->create([
            'amount' => $amount,
            'currency' => $currency,
            'customer' => $customerId,
        ]);
    }

    public function constructEvent($payload, $sigHeader)
    {
        return Webhook::constructEvent(
            $payload, $sigHeader, env('STRIPE_WEBHOOK_SECRET')
        );
    }

    public function chargeCustomer($customerId, $amount, $currency = 'usd')
    {
        $paymentMethods = $this->stripe->paymentMethods->all([
            'customer' => $customerId,
            'type' => 'card',
        ]);

        if (count($paymentMethods->data) === 0) {
            throw new \Exception('No payment methods found');
        }

        return $this->stripe->paymentIntents->create([
            'amount' => $amount,
            'currency' => $currency,
            'customer' => $customerId,
            'payment_method' => $paymentMethods->data[0]->id,
            'off_session' => true,
            'confirm' => true,
        ]);
    }
}
