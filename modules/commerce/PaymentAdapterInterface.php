<?php

declare(strict_types=1);

namespace Milagu\Modules\Commerce;

/**
 * Pluggable payment gateway contract (Stripe, Razorpay, PayPal, or Manual).
 */
interface PaymentAdapterInterface
{
    public function id(): string;

    /**
     * @param array<string, mixed> $order
     * @return array{status: string, reference: string, paid: bool, redirectUrl?: string}
     */
    public function initiate(array $order): array;
}
