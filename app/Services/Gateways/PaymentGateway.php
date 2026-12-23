<?php

namespace App\Services\Gateways;

use App\Models\GatewayPayment;
use App\Models\Invoice;
use App\Models\User;
use RuntimeException;

/**
 * What OnlinePaymentService needs from a payment provider. A gateway never decides whether money arrived:
 * it only reports what the provider's own server-to-server API says, in one common shape (see verify()).
 */
interface PaymentGateway
{
    /** Short key stored on every attempt, also the config key and the callback route prefix. */
    public function key(): string;

    public function label(): string;

    /** Credentials present. */
    public function enabled(): bool;

    public function isSandbox(): bool;

    /**
     * Opens a payment session and returns the https page to send the customer to.
     *
     * @throws RuntimeException when the provider refuses or answers with something unusable
     */
    public function startSession(GatewayPayment $gp, Invoice $invoice, User $customer): string;

    /**
     * Does this callback claim a payment? Returns the reference to verify with ('' when the provider needs none),
     * or null when the callback does not claim a payment (fail, cancel, malformed). A claim proves nothing.
     *
     * @param  array<string, mixed>  $post
     */
    public function reference(string $kind, array $post): ?string;

    /**
     * Asks the provider about the payment. Returns null when the provider could not be asked; otherwise
     * ['status' => 'VALID' or anything else, 'tran_id', 'currency_type', 'currency_amount', 'amount', 'risk_level' (int|null),
     *  'card_type', 'val_id'] (reference to store).
     *
     * @return array<string, mixed>|null
     */
    public function verify(GatewayPayment $gp, string $reference): ?array;

    /**
     * For attempts that never got a callback: asks the provider whether it holds a paid transaction.
     * Returns null when the provider could not be asked, otherwise ['reference' => string|null] (null = no paid transaction).
     *
     * @return array{reference: string|null}|null
     */
    public function lookup(GatewayPayment $gp): ?array;
}
