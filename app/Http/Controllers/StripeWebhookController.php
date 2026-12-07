<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Plans\DunningService;
use App\Services\Plans\StripeSyncService;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;
use Symfony\Component\HttpFoundation\Response;

class StripeWebhookController extends CashierWebhookController
{
    /**
     * Inject the required services into the controller.
     *
     * The parent constructor registers Cashier's webhook signature
     * middleware, so it must always be called.
     */
    public function __construct(
        protected readonly StripeSyncService $stripeSyncService,
        protected readonly DunningService $dunningService,
    ) {
        parent::__construct();
    }

    /**
     * Handle a Stripe 'customer.subscription.created' webhook event.
     *
     * Backfills the local plan_id on the newly created subscription row,
     * since Cashier's own handler has no knowledge of the local Plan model.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionCreated(array $payload): Response
    {
        $response = parent::handleCustomerSubscriptionCreated($payload);

        $this->syncSubscriptionPlan($payload);

        return $response;
    }

    /**
     * Handle a Stripe 'customer.subscription.updated' webhook event.
     *
     * Keeps plan_id in sync when a subscription is swapped to a different
     * price, for example an upgrade or downgrade.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionUpdated(array $payload): Response
    {
        $response = parent::handleCustomerSubscriptionUpdated($payload);

        $this->syncSubscriptionPlan($payload);

        return $response;
    }

    /**
     * Handle a Stripe 'price.updated' webhook event.
     *
     * Keeps the local Plan's price in sync whenever the price is changed on
     * the Stripe dashboard, rather than only locally.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handlePriceUpdated(array $payload): Response
    {
        $this->stripeSyncService->syncPrice($payload['data']['object']);

        return $this->successMethod();
    }

    /**
     * Handle a Stripe 'product.updated' webhook event.
     *
     * Keeps the local Plan's active status in sync whenever the product is
     * changed on the Stripe dashboard, rather than only locally.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleProductUpdated(array $payload): Response
    {
        $this->stripeSyncService->syncActiveStatus($payload['data']['object']);

        return $this->successMethod();
    }

    /**
     * Handle a Stripe 'invoice.payment_failed' webhook event.
     *
     * Hands off to DunningService to flag the local subscription as past
     * due, notify the user and schedule a reminder.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
        $subscription = $this->resolveSubscriptionFromInvoice($payload);

        if ($subscription !== null) {
            $this->dunningService->handlePaymentFailed($subscription);
        }

        return $this->successMethod();
    }

    /**
     * Handle a Stripe 'invoice.payment_succeeded' webhook event.
     *
     * Hands off to DunningService to clear any past-due flag and notify the
     * user that their payment has recovered.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentSucceeded(array $payload): Response
    {
        $subscription = $this->resolveSubscriptionFromInvoice($payload);

        if ($subscription !== null) {
            $this->dunningService->handlePaymentSucceeded($subscription);
        }

        return $this->successMethod();
    }

    /**
     * Resolve the local Subscription matching a Stripe invoice payload's
     * subscription ID, if any.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolveSubscriptionFromInvoice(array $payload): ?Subscription
    {
        $stripeSubscriptionId = $payload['data']['object']['subscription'] ?? null;

        if (! $stripeSubscriptionId) {
            return null;
        }

        return Subscription::where('stripe_id', $stripeSubscriptionId)->first();
    }

    /**
     * Sync the local plan_id on a subscription row from a Stripe
     * subscription payload, matching on the subscription's current price.
     *
     * @param  array<string, mixed>  $payload
     */
    private function syncSubscriptionPlan(array $payload): void
    {
        $priceId = $payload['data']['object']['items']['data'][0]['price']['id'] ?? null;
        $stripeSubscriptionId = $payload['data']['object']['id'] ?? null;

        if (! $priceId || ! $stripeSubscriptionId) {
            return;
        }

        $plan = Plan::where('stripe_price_id', $priceId)->first();

        if (! $plan) {
            return;
        }

        Subscription::where('stripe_id', $stripeSubscriptionId)
            ->update(['plan_id' => $plan->id]);
    }
}
