<?php
/** Fee balances and invoice status (Table 7: critical functions). */
final class FeesTest extends DbTestCase {
    private function invoice(float $amount, string $due): int {
        $this->enrol();
        q("INSERT INTO invoices(enrollment_id,student_id,title,amount,due_date,created_at) VALUES (1,1,'Inst',?,?,NOW())", [$amount, $due]);
        return (int)db()->lastInsertId();
    }
    private function pay(int $inv, float $amt, string $date = '2026-02-01'): void {
        q("INSERT INTO payments(receipt_no,invoice_id,student_id,amount,paid_at) VALUES (?,?,1,?,?)", ['R' . random_int(1000, 999999), $inv, $amt, $date]);
    }
    private function status(int $inv): string { return invoice_status(row(invoice_sql() . ' WHERE i.id=?', [$inv])); }

    public function testUnpaidFutureInvoiceIsDue(): void { $this->assertSame('due', $this->status($this->invoice(10000, date('Y-m-d', strtotime('+10 days'))))); }
    public function testUnpaidPastInvoiceIsOverdue(): void { $this->assertSame('overdue', $this->status($this->invoice(10000, '2020-01-01'))); }
    public function testPartialPaymentIsPartial(): void { $i = $this->invoice(10000, date('Y-m-d', strtotime('+10 days'))); $this->pay($i, 4000); $this->assertSame('partial', $this->status($i)); }
    public function testPartialPaymentAfterDueDateStaysOverdue(): void { $i = $this->invoice(10000, '2020-01-01'); $this->pay($i, 4000); $this->assertSame('overdue', $this->status($i)); }
    public function testTwoPaymentsMakeInvoicePaid(): void { $i = $this->invoice(10000, '2020-01-01'); $this->pay($i, 6000); $this->pay($i, 4000); $this->assertSame('paid', $this->status($i)); $this->assertEqualsWithDelta(10000, invoice_paid($i), 0.001); }
    public function testBalanceIsAmountMinusPaid(): void { $i = $this->invoice(12500.50, '2020-01-01'); $this->pay($i, 2500.25); $r = row(invoice_sql() . ' WHERE i.id=?', [$i]); $this->assertEqualsWithDelta(10000.25, $r['amount'] - $r['paid'], 0.001); }
    public function testOverpaymentCountsAsPaid(): void { $i = $this->invoice(1000, '2020-01-01'); $this->pay($i, 1200); $this->assertSame('paid', $this->status($i)); }
}
