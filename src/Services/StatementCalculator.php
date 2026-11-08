<?php

declare(strict_types=1);

namespace NGCA\Services;

use RuntimeException;

final class StatementCalculator
{
    /**
     * Calculate statement totals for each apartment.
     *
     * All calculations use integer pence.
     */
    public function calculate(array $apartments): array
    {
        $statements = [];

        foreach ($apartments as $apt => $data) {
            $income = $data['income'] ?? [];
            $invoices = $data['invoices'] ?? [];
            $futureBookings = $data['future_bookings'] ?? [];
            $balances = $data['balances'] ?? [];

            $grossIncome = 0;
            $agencyCommission = 0;
            $invoiceNet = 0;
            $invoiceVat = 0;
            $invoiceGross = 0;
            $futureIncome = 0;
            $balanceBroughtForward = 0;

            foreach ($balances as $balance) {
                $balanceBroughtForward += $this->toPence(
                    $balance['amount'] ?? null,
                    "apartment {$apt}, carried-forward balance"
                );
            }

            foreach ($income as $booking) {
                $grossIncome += $this->toPence(
                    $booking['amount'] ?? null,
                    "apartment {$apt}, rental income"
                );
            }

            foreach ($invoices as $invoice) {
                $net = $this->toPence(
                    $invoice['net'] ?? null,
                    "apartment {$apt}, invoice net"
                );

                $vat = $this->toPence(
                    $invoice['vat'] ?? null,
                    "apartment {$apt}, invoice VAT"
                );

                $gross = $this->toPence(
                    $invoice['gross'] ?? null,
                    "apartment {$apt}, invoice gross"
                );

                if (abs(($net + $vat) - $gross) > 1) {
                    throw new RuntimeException(
                        "Invoice totals do not reconcile for apartment {$apt}."
                    );
                }

                $invoiceNet += $net;
                $invoiceVat += $vat;
                $invoiceGross += $gross;

                $description = trim(
                    (string) ($invoice['description'] ?? '')
                );

                if (preg_match(
                    '/3rd\s+party\s+agency\s+comm/i',
                    $description
                )) {
                    $agencyCommission += $gross;
                }
            }

            foreach ($futureBookings as $booking) {
                $futureIncome += $this->toPence(
                    $booking['amount'] ?? null,
                    "apartment {$apt}, future income"
                );
            }

            $commissionableIncome =
                $grossIncome - $agencyCommission;

            // NGCA commission is 12% of commissionable income.
            $ngcaCommission = (int) round(
                $commissionableIncome * 0.12,
                0,
                PHP_ROUND_HALF_UP
            );

            // VAT is 20% of NGCA commission.
            $commissionVat = (int) round(
                $ngcaCommission * 0.20,
                0,
                PHP_ROUND_HALF_UP
            );

            // Agency commission is already included in invoices.
            $baseDeductions =
                $invoiceGross +
                $ngcaCommission +
                $commissionVat;

            // Payment before carried-forward balances.
            $currentNetPayment =
                $grossIncome - $baseDeductions;

            // Signed balances adjust total deductions.
            // Negative balances reduce deductions.
            // Positive balances increase deductions.
            $totalDeductions =
                $baseDeductions + $balanceBroughtForward;

            // Final payment due to the owner.
            $netPayment =
                $grossIncome - $totalDeductions;

            $statements[$apt] = [
                'apartment' => $apt,
                'details' => $data['details'] ?? [],
                'income' => $income,
                'invoices' => $invoices,
                'future_bookings' => $futureBookings,
                'balances' => $balances,

                'totals' => [
                    'gross_rental_income' => $grossIncome / 100,
                    'agency_commission' => $agencyCommission / 100,
                    'commissionable_income' => $commissionableIncome / 100,
                    'ngca_commission' => $ngcaCommission / 100,
                    'commission_vat' => $commissionVat / 100,
                    'invoice_net' => $invoiceNet / 100,
                    'invoice_vat' => $invoiceVat / 100,
                    'invoice_gross' => $invoiceGross / 100,
                    'future_income' => $futureIncome / 100,
                    'total_deductions' => $totalDeductions / 100,
                    'net_payment_before_balance' => $currentNetPayment / 100,
                    'balance_brought_forward' => $balanceBroughtForward / 100,
                    'net_payment_due' => $netPayment / 100,
                ],

                'counts' => [
                    'bookings' => count($income),
                    'invoices' => count($invoices),
                    'future_bookings' => count($futureBookings),
                    'balances' => count($balances),
                ],
            ];
        }

        return $statements;
    }

    /**
     * Convert a monetary value into integer pence.
     *
     * Context helps identify invalid spreadsheet values.
     */
    private function toPence(
        mixed $value,
        string $context = ''
    ): int {
        if (!is_numeric($value)) {
            throw new RuntimeException(
                'Invalid financial amount in ' . $context .
                ' (type: ' . get_debug_type($value) . ').'
            );
        }

        $amount = (float) $value;

        if (
            !is_finite($amount) ||
            abs($amount) > PHP_INT_MAX / 100
        ) {
            throw new RuntimeException(
                'Financial amount outside supported range in ' .
                $context . '.'
            );
        }

        return (int) round(
            $amount * 100,
            0,
            PHP_ROUND_HALF_UP
        );
    }
}
