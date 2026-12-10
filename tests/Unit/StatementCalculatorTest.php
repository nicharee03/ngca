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
}
