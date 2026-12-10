<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\DriverFinanceData;
use App\Domains\Finance\Application\Data\DriverPaymentHistoryData;
use App\Domains\Finance\Application\Data\DriverPaymentHistoryPageData;
use App\Domains\Finance\Application\Data\DriverSubscriptionFinanceData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Finance\Domain\Models\Payment;

/** Construit les gains, soldes et paiements visibles dans « Mes revenus ». */
final class BuildDriverFinanceOverview
{
    public function __construct(private readonly ComputeDriverSubscriptionRevenue $subscriptionRevenue) {}

    public function __invoke(Driver $driver, int $page = 1): DriverFinanceData
    {
        $completedBookings = Booking::query()
            ->where('driver_id', $driver->id)
            ->where('status', 'completed')
            ->with('parentBooking')
            ->get();
        $uniqueEarnings = (float) $completedBookings
            ->reject(fn (Booking $booking) => $booking->is_subscription_parent || $booking->is_subscription_child)
            ->sum('driver_earning');

        $commissionDue = (float) Commission::query()
            ->where('driver_id', $driver->id)
            ->where('status', 'active')
            ->sum('amount');
        $commissionPaid = (float) Payment::query()
            ->where('driver_id', $driver->id)
            ->where('payment_type', 'commission')
            ->where('status', 'completed')
            ->sum('amount');

        $subscriptions = ($this->subscriptionRevenue)($driver->id);
        $payments = Payment::query()
            ->where('driver_id', $driver->id)
            ->whereIn('payment_type', ['commission', 'subscription_revenue'])
            ->where('status', 'completed')
            ->with('subscriptionBooking:id,booking_number')
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at')
            ->paginate(20, ['*'], 'page', max(1, $page));

        return new DriverFinanceData(
            uniqueBookingEarnings: $uniqueEarnings,
            commissionDue: $commissionDue,
            commissionPaid: $commissionPaid,
            commissionBalance: $commissionDue - $commissionPaid,
            subscriptionDue: (float) $subscriptions['total_due'],
            subscriptionPaid: (float) $subscriptions['total_paid'],
            subscriptionBalance: (float) $subscriptions['balance_due'],
            unallocatedSubscriptionPaid: (float) $subscriptions['unallocated_paid'],
            subscriptions: $subscriptions['subscriptions']->map(fn (array $subscription) => new DriverSubscriptionFinanceData(
                subscriptionId: $subscription['subscription_id'],
                bookingNumber: $subscription['booking_number'],
                bookingsCount: $subscription['bookings_count'],
                amount: (float) $subscription['amount'],
                paid: (float) $subscription['paid'],
                balanceDue: (float) $subscription['balance_due'],
            ))->all(),
            paymentHistory: new DriverPaymentHistoryPageData(
                data: $payments->getCollection()->map(fn (Payment $payment) => new DriverPaymentHistoryData(
                    id: $payment->id,
                    paymentType: $payment->payment_type,
                    amount: (float) $payment->amount,
                    paymentDate: $payment->payment_date->toDateString(),
                    paymentMethod: $payment->payment_method,
                    subscriptionBookingNumber: $payment->subscriptionBooking?->booking_number,
                    referenceNumber: $payment->reference_number,
                ))->all(),
                currentPage: $payments->currentPage(),
                lastPage: $payments->lastPage(),
                perPage: $payments->perPage(),
                total: $payments->total(),
            ),
        );
    }
}
