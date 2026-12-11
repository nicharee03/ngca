<?php

declare(strict_types=1);

namespace NGCA\Tests\Unit;

use NGCA\Services\StatementCalculator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StatementCalculatorTest extends TestCase
{
    private StatementCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new StatementCalculator();
    }

    public function testApartmentWithNoTransactions(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'details' => [],
                'income' => [],
                'invoices' => [],
                'future_bookings' => [],
                'balances' => [],
            ],
        ]);

        self::assertArrayHasKey('023', $result);

        self::assertEquals(
            0.0,
            $result['023']['totals']['net_payment_due']
        );
    }

    public function testCommissionAndVatCalculation(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => 1000.00],
                ],
                'invoices' => [],
                'balances' => [],
            ],
        ]);

        $totals = $result['023']['totals'];

        self::assertEquals(
            120.0,
            $totals['ngca_commission']
        );

        self::assertEquals(
            24.0,
            $totals['commission_vat']
        );

        self::assertEquals(
            856.0,
            $totals['net_payment_due']
        );
    }

    public function testNegativeBalanceIncreasesPayment(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => 1000.00],
                ],
                'invoices' => [],
                'balances' => [
                    ['amount' => -100.00],
                ],
            ],
        ]);

        self::assertEquals(
            956.0,
            $result['023']['totals']['net_payment_due']
        );
    }

    public function testInvalidFinancialAmountIsRejected(): void
    {
        $this->expectException(RuntimeException::class);

        $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => 'invalid'],
                ],
            ],
        ]);
    }

    public function testInvalidAmountErrorNamesApartmentAndField(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('apartment 023, rental income');

        $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => null],
                ],
            ],
        ]);
    }

    public function testAgencyCommissionIsExcludedFromNgcaCommission(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => 1000.00],
                ],
                'invoices' => [
                    [
                        'description' => '3rd Party Agency Commission',
                        'net' => 150.00,
                        'vat' => 0,
                        'gross' => 150.00,
                    ],
                    [
                        'description' => 'Cleaning',
                        'net' => 50.00,
                        'vat' => 10.00,
                        'gross' => 60.00,
                    ],
                ],
            ],
        ]);

        $totals = $result['023']['totals'];

        // 12% of (1000 - 150) = 102.00; VAT 20% = 20.40.
        self::assertEquals(150.0, $totals['agency_commission']);
        self::assertEquals(850.0, $totals['commissionable_income']);
        self::assertEquals(102.0, $totals['ngca_commission']);
        self::assertSame(20.4, $totals['commission_vat']);
        self::assertEquals(210.0, $totals['invoice_gross']);

        // 1000 - (210 + 102 + 20.40) = 667.60
        self::assertSame(667.6, $totals['net_payment_due']);
        self::assertSame(2, $result['023']['counts']['invoices']);
    }

    public function testInvoiceThatDoesNotReconcileIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Invoice totals do not reconcile for apartment 023.'
        );

        $this->calculator->calculate([
            '023' => [
                'invoices' => [
                    ['net' => 50.00, 'vat' => 10.00, 'gross' => 60.02],
                ],
            ],
        ]);
    }

    public function testInvoiceOnePennyRoundingDifferenceIsAccepted(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'invoices' => [
                    ['net' => 50.00, 'vat' => 10.00, 'gross' => 60.01],
                ],
            ],
        ]);

        self::assertSame(60.01, $result['023']['totals']['invoice_gross']);
    }

    public function testPositiveBalanceReducesPayment(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => 1000.00],
                ],
                'balances' => [
                    ['amount' => 100.00],
                ],
            ],
        ]);

        $totals = $result['023']['totals'];

        self::assertEquals(856.0, $totals['net_payment_before_balance']);
        self::assertEquals(244.0, $totals['total_deductions']);
        self::assertEquals(756.0, $totals['net_payment_due']);
    }

    public function testFutureIncomeIsReportedButNotPaid(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => 1000.00],
                ],
                'future_bookings' => [
                    ['amount' => 500.00],
                ],
            ],
        ]);

        $totals = $result['023']['totals'];

        self::assertEquals(500.0, $totals['future_income']);
        self::assertEquals(856.0, $totals['net_payment_due']);
    }

    public function testCommissionAndVatRoundHalfUpToThePenny(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => 1.08],
                ],
            ],
        ]);

        $totals = $result['023']['totals'];

        // 108p x 12% = 12.96p -> 13p; 13p x 20% = 2.6p -> 3p.
        self::assertSame(0.13, $totals['ngca_commission']);
        self::assertSame(0.03, $totals['commission_vat']);
        self::assertSame(0.92, $totals['net_payment_due']);
    }

    public function testAmountsAreSummedInPenceWithoutFloatDrift(): void
    {
        $result = $this->calculator->calculate([
            '023' => [
                'income' => [
                    ['amount' => 0.1],
                    ['amount' => 0.2],
                ],
            ],
        ]);

        // 0.1 + 0.2 in floats is 0.30000000000000004.
        self::assertSame(
            0.3,
            $result['023']['totals']['gross_rental_income']
        );
    }
}
