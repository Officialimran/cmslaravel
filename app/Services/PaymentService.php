<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Enums\PaymentTransactionType;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ReturnRequest;
use App\Notifications\PaymentReceivedNotification;
use App\Notifications\RefundIssuedNotification;
use App\Services\Payments\PaymentCallback;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaymentInitiation;
use App\Services\Pricing\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payment transactions of orders: money received, customer-submitted transfer references
 * waiting for confirmation, and refunds.
 *
 * Every change locks the order row, so two staff members (or a gateway callback and a staff
 * member) cannot both take the same balance. The order's amount_paid, amount_refunded and
 * payment_status are always recalculated from the completed transactions, never adjusted by hand.
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly StoreSettingsService $settings,
        private readonly InvoiceService $invoices,
        private readonly StoreNotifier $notifier,
    ) {}

    /**
     * Active methods, optionally only those that accept an order of this total.
     *
     * @return Collection<int, PaymentMethod>
     */
    public function availableMethods(?string $total = null): Collection
    {
        return PaymentMethod::query()->active()->ordered()->get()
            ->filter(fn (PaymentMethod $method): bool => $total === null || $method->acceptsAmount($total))
            ->values();
    }

    /**
     * What the customer should do next after placing the order.
     */
    public function initiate(Order $order): PaymentInitiation
    {
        $method = $order->payment_method_id !== null ? PaymentMethod::query()->find($order->payment_method_id) : null;

        return $method !== null ? $this->gateways->for($method)->initiate($order, $method) : new PaymentInitiation;
    }

    /**
     * Staff record money received for an order.
     *
     * @param  array{amount: string|int|float, transaction_id?: string|null, note?: string|null, payment_method_id?: int|null}  $data
     *
     * @throws ValidationException when the amount is more than is owed or the order cannot take payments.
     */
    public function record(Order $order, array $data, ?Admin $admin): Payment
    {
        return DB::transaction(function () use ($order, $data, $admin): Payment {
            $locked = $this->lock($order);
            $this->assertAcceptsPayments($locked);
            $amount = $this->amount($data['amount']);
            $this->assertWithinBalance($locked, $amount);

            $method = ! empty($data['payment_method_id'])
                ? PaymentMethod::query()->findOrFail($data['payment_method_id'])
                : PaymentMethod::query()->find($locked->payment_method_id);

            $payment = $locked->payments()->create([
                ...$this->methodAttributes($method, $locked),
                'type' => PaymentTransactionType::Payment,
                'status' => PaymentTransactionStatus::Completed,
                'amount' => $amount,
                'currency' => $locked->currency,
                'transaction_id' => $data['transaction_id'] ?? null,
                'note' => $data['note'] ?? null,
                'admin_id' => $admin?->id,
                'processed_at' => now(),
            ]);

            $this->sync($locked, $order);
            $this->notifier->customer($locked, new PaymentReceivedNotification($locked, $payment));

            return $payment;
        });
    }

    /**
     * A customer reports a transfer they made (for methods that ask for a reference). It waits
     * for staff to confirm it against the bank or wallet statement.
     *
     * @throws ActionNotAllowedException when the order's method does not take references or nothing is owed.
     * @throws ValidationException when the same reference was already submitted.
     */
    public function submitReference(Order $order, string $transactionId, ?string $note = null): Payment
    {
        return DB::transaction(function () use ($order, $transactionId, $note): Payment {
            $locked = $this->lock($order);
            $method = PaymentMethod::query()->find($locked->payment_method_id);

            if ($method === null || ! $method->customer_reference) {
                throw new ActionNotAllowedException('This order\'s payment method does not take payment references.');
            }

            if ($locked->status->isFinal() || bccomp($locked->balanceDue(), '0', 2) <= 0) {
                throw new ActionNotAllowedException('Nothing is owed on this order.');
            }

            if ($locked->payments()->where('transaction_id', $transactionId)->exists()) {
                throw ValidationException::withMessages(['transaction_id' => 'This reference has already been submitted.']);
            }

            if ($locked->payments()->where('status', PaymentTransactionStatus::Pending)->count() >= 3) {
                throw ValidationException::withMessages(['transaction_id' => 'We are still checking your earlier references. Please wait for us to confirm them.']);
            }

            return $locked->payments()->create([
                ...$this->methodAttributes($method, $locked),
                'type' => PaymentTransactionType::Payment,
                'status' => PaymentTransactionStatus::Pending,
                'amount' => $locked->balanceDue(),
                'currency' => $locked->currency,
                'transaction_id' => $transactionId,
                'note' => $note !== null ? mb_substr($note, 0, 500) : null,
            ]);
        });
    }

    /**
     * Staff confirm a pending payment, optionally correcting the amount actually received.
     *
     * @throws ValidationException when the payment is no longer pending or the amount is more than is owed.
     */
    public function confirm(Payment $payment, ?Admin $admin, string|int|float|null $amount = null, ?string $note = null): Payment
    {
        return DB::transaction(function () use ($payment, $admin, $amount, $note): Payment {
            $order = $this->lock($payment->order()->firstOrFail());
            $locked = $this->lockPayment($payment, PaymentTransactionStatus::Pending);
            $this->assertAcceptsPayments($order);

            $amount = $amount !== null ? $this->amount($amount) : (string) $locked->amount;
            $this->assertWithinBalance($order, $amount);

            $locked->update([
                'status' => PaymentTransactionStatus::Completed,
                'amount' => $amount,
                'admin_id' => $admin?->id,
                'note' => $note ?? $locked->note,
                'processed_at' => now(),
            ]);

            $this->sync($order);
            $this->notifier->customer($order, new PaymentReceivedNotification($order, $locked));

            return $payment->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Staff reject a pending payment (the money never arrived).
     */
    public function reject(Payment $payment, ?Admin $admin, ?string $note = null): Payment
    {
        return DB::transaction(function () use ($payment, $admin, $note): Payment {
            $locked = $this->lockPayment($payment, PaymentTransactionStatus::Pending);
            $locked->update([
                'status' => PaymentTransactionStatus::Failed,
                'admin_id' => $admin?->id,
                'note' => $note ?? $locked->note,
                'processed_at' => now(),
            ]);

            return $payment->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Pay money back. Refunds through the gateway when it supports refunds; otherwise records a
     * refund made by hand. Partial refunds are allowed up to what was paid and not yet refunded.
     *
     * When the order has an invoice, a credit note is issued for the refund (listing the returned
     * items when the refund settles a return).
     *
     * @param  array{amount: string|int|float, transaction_id?: string|null, note?: string|null}  $data
     *
     * @throws ValidationException when the amount is more than can be refunded or the gateway refuses.
     */
    public function refund(Order $order, array $data, ?Admin $admin, ?ReturnRequest $return = null): Payment
    {
        return DB::transaction(function () use ($order, $data, $admin, $return): Payment {
            $locked = $this->lock($order);
            $amount = $this->amount($data['amount']);

            if (bccomp($amount, $locked->refundableAmount(), 2) > 0) {
                throw ValidationException::withMessages(['amount' => "At most {$locked->currency} {$locked->refundableAmount()} can be refunded."]);
            }

            /** @var Payment|null $original */
            $original = $locked->payments()
                ->where('type', PaymentTransactionType::Payment)
                ->where('status', PaymentTransactionStatus::Completed)
                ->latest('id')
                ->first();
            $method = $original?->payment_method_id !== null ? PaymentMethod::query()->find($original->payment_method_id) : null;
            $gatewayTransaction = null;

            if ($original !== null && $method !== null && $this->gateways->for($method)->supportsRefunds()) {
                try {
                    $gatewayTransaction = $this->gateways->for($method)->refund($original, $amount, $data['note'] ?? null);
                } catch (PaymentGatewayException $exception) {
                    throw ValidationException::withMessages(['amount' => 'The payment gateway refused the refund: '.$exception->getMessage()]);
                }
            }

            $payment = $locked->payments()->create([
                ...$this->methodAttributes($method, $locked),
                'type' => PaymentTransactionType::Refund,
                'status' => PaymentTransactionStatus::Completed,
                'amount' => $amount,
                'currency' => $locked->currency,
                'transaction_id' => $gatewayTransaction ?? ($data['transaction_id'] ?? null),
                'refunded_payment_id' => $original?->id,
                'note' => $data['note'] ?? null,
                'admin_id' => $admin?->id,
                'processed_at' => now(),
            ]);

            $this->sync($locked, $order);
            $this->invoices->creditNoteFor($locked, $payment, $return, $admin);
            $this->notifier->customer($locked, new RefundIssuedNotification($locked, $payment));

            return $payment;
        });
    }

    /**
     * Cash on delivery: when the order is delivered, the courier has collected the balance.
     * Called inside the status change's transaction (the order row is already locked).
     */
    public function collectOnDelivery(Order $locked, ?Admin $admin): ?Payment
    {
        if (! $this->settings->get('cod_paid_on_delivery') || bccomp($locked->balanceDue(), '0', 2) <= 0) {
            return null;
        }

        $method = PaymentMethod::query()->find($locked->payment_method_id);

        if ($method === null || ! $method->collect_on_delivery) {
            return null;
        }

        $payment = $locked->payments()->create([
            ...$this->methodAttributes($method, $locked),
            'type' => PaymentTransactionType::Payment,
            'status' => PaymentTransactionStatus::Completed,
            'amount' => $locked->balanceDue(),
            'currency' => $locked->currency,
            'note' => 'Collected on delivery.',
            'admin_id' => $admin?->id,
            'processed_at' => now(),
        ]);

        $this->sync($locked);
        $this->notifier->customer($locked, new PaymentReceivedNotification($locked, $payment));

        return $payment;
    }

    /**
     * Apply a verified gateway callback. Repeated callbacks for the same transaction are ignored.
     */
    public function applyCallback(PaymentMethod $method, PaymentCallback $callback): ?Payment
    {
        return DB::transaction(function () use ($method, $callback): ?Payment {
            $order = Order::query()->where('order_number', $callback->orderNumber)->lockForUpdate()->first();

            if ($order === null || $order->payments()->where('transaction_id', $callback->transactionId)->where('type', PaymentTransactionType::Payment)->exists()) {
                return null;
            }

            $amount = $this->amount($callback->amount);
            $status = $callback->status === PaymentTransactionStatus::Completed && bccomp($amount, $order->balanceDue(), 2) > 0
                ? PaymentTransactionStatus::Pending // More than is owed: leave it for staff to check.
                : $callback->status;

            $payment = $order->payments()->create([
                ...$this->methodAttributes($method, $order),
                'type' => PaymentTransactionType::Payment,
                'status' => $status,
                'amount' => $amount,
                'currency' => $order->currency,
                'transaction_id' => $callback->transactionId,
                'gateway_response' => $callback->response,
                'processed_at' => now(),
            ]);

            $this->sync($order);

            if ($status === PaymentTransactionStatus::Completed) {
                $this->notifier->customer($order, new PaymentReceivedNotification($order, $payment));
            }

            return $payment;
        });
    }

    /**
     * Recalculate the order's paid and refunded amounts and its payment status from the
     * completed transactions, and update its invoice to match. The order must be locked by the caller.
     */
    public function sync(Order $locked, ?Order $original = null): void
    {
        $totals = Payment::query()
            ->where('order_id', $locked->id)
            ->where('status', PaymentTransactionStatus::Completed)
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $paid = number_format((float) ($totals[PaymentTransactionType::Payment->value] ?? 0), 2, '.', '');
        $refunded = number_format((float) ($totals[PaymentTransactionType::Refund->value] ?? 0), 2, '.', '');

        $status = match (true) {
            bccomp($refunded, '0', 2) > 0 && bccomp($refunded, $paid, 2) >= 0 => PaymentStatus::Refunded,
            bccomp($refunded, '0', 2) > 0 => PaymentStatus::PartiallyRefunded,
            bccomp($paid, (string) $locked->grand_total, 2) >= 0 && bccomp($paid, '0', 2) > 0 => PaymentStatus::Paid,
            bccomp($paid, '0', 2) > 0 => PaymentStatus::PartiallyPaid,
            $locked->payment_status === PaymentStatus::Failed => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };

        $locked->forceFill(['amount_paid' => $paid, 'amount_refunded' => $refunded, 'payment_status' => $status])->save();

        if ($status === PaymentStatus::Paid) {
            $this->invoices->issueAutomatically($locked, 'payment');
        }

        $this->invoices->syncStatus($locked);
        $original?->setRawAttributes($locked->getAttributes(), true);
    }

    /**
     * Payment method choices (id => name) for the admin panel.
     *
     * @return array<int, string>
     */
    public function methodOptions(): array
    {
        return PaymentMethod::query()->ordered()->pluck('name', 'id')->all();
    }

    /**
     * Code => name for every method, to label orders.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return once(fn (): array => PaymentMethod::query()->pluck('name', 'code')->all());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveMethod(array $data, ?PaymentMethod $method = null): PaymentMethod
    {
        $method ??= new PaymentMethod(['position' => (int) PaymentMethod::query()->max('position') + 1]);
        $method->fill($data)->save();

        return $method;
    }

    private function lock(Order $order): Order
    {
        /** @var Order */
        return Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws ValidationException when the payment is not in the expected status any more.
     */
    private function lockPayment(Payment $payment, PaymentTransactionStatus $expected): Payment
    {
        /** @var Payment $locked */
        $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== $expected || $locked->type !== PaymentTransactionType::Payment) {
            throw ValidationException::withMessages(['payment' => 'This payment has already been processed.']);
        }

        return $locked;
    }

    /**
     * @throws ValidationException
     */
    private function assertAcceptsPayments(Order $order): void
    {
        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Failed, OrderStatus::Refunded], true)) {
            throw ValidationException::withMessages(['amount' => "A {$order->status->label()} order cannot take payments."]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertWithinBalance(Order $order, string $amount): void
    {
        if (bccomp($amount, $order->balanceDue(), 2) > 0) {
            throw ValidationException::withMessages(['amount' => "Only {$order->currency} {$order->balanceDue()} is owed on this order."]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function amount(string|int|float $amount): string
    {
        $amount = Money::fromMinor(Money::toMinor($amount));

        if (bccomp($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => 'The amount must be more than zero.']);
        }

        return $amount;
    }

    /**
     * @return array{payment_method_id: int|null, method_name: string, gateway: string}
     */
    private function methodAttributes(?PaymentMethod $method, Order $order): array
    {
        return [
            'payment_method_id' => $method?->id,
            'method_name' => $method->name ?? self::labels()[$order->payment_method] ?? (string) $order->payment_method,
            'gateway' => $method->gateway ?? 'offline',
        ];
    }
}
