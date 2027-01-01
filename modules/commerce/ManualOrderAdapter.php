<?php

declare(strict_types=1);

namespace Milagu\Modules\Commerce;

/**
 * Default zero-dependency payment adapter (bank transfer / COD / manual verification).
 */
final class ManualOrderAdapter implements PaymentAdapterInterface
{
    public function id(): string
    {
        return 'manual';
    }

    public function initiate(array $order): array
    {
        return [
            'status' => 'pending_payment',
            'reference' => 'MAN-' . (string) ($order['order_number'] ?? ''),
            'paid' => false,
        ];
    }
}
