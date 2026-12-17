<?php

declare(strict_types=1);

use App\Actions\Invoicing\CreditInvoice;
use App\Actions\Invoicing\IssueInvoice;
use App\Actions\Invoicing\RegisterPayment;
use App\Actions\Invoicing\SaveCustomer;
use App\Actions\Invoicing\SaveDraftInvoice;
use App\Domain\Accounting\LedgerVerifier;
use App\Domain\Accounting\Reports\LedgerQuery;
use App\Domain\Accounting\Reports\LedgerReports;
use App\Domain\Company\AccountingMethod;
use App\Domain\Invoicing\InvoiceStatus;
use App\Models\FiscalYear;
use App\Models\Invoice;
use App\Models\Voucher;
use App\Support\Money\Money;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Database\Factories\CompanyFactory;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\Support\Bookkeeping;

/*
 * WT-QA-003: one synthetic customer's invoice lifecycle, from draft to
 * settlement, reconciled against the ledger in integer öre.
 * The same control figures apply to both methods at final settlement.
 */
it('reconciles an invoice, part payment, partial credit and final payment under both accounting methods', function (AccountingMethod $method) {
    $this->travelTo(CarbonImmutable::parse('2026-03-02 10:00:00'));
    Mail::fake();
    [$owner, $company] = Bookkeeping::company();
    $company->forceFill(['accounting_method' => $method])->save();
    CurrentCompany::set($company);
    $this->actingAs($owner);

    $year = FiscalYear::query()->whereDate('start_date', '2026-01-01')->sole();
    $query = LedgerQuery::forYear($year);
    $reports = app(LedgerReports::class);
    $balances = fn () => collect($reports->trialBalance($query)['rows'])->pluck('closing', 'number');
    $open = fn (): int => (int) Invoice::query()
        ->where('status', InvoiceStatus::Issued->value)
        ->get()->sum(fn (Invoice $invoice): int => $invoice->remaining()->ore);
    $accrual = $method === AccountingMethod::Fakturametoden;

    $customer = app(SaveCustomer::class)($owner, $company, [
        'name' => 'WT QA Testkund AB',
        'org_number' => CompanyFactory::organisationNumber()->formatted(),
        'payment_terms_days' => 30,
        'address_line1' => 'Testgatan 1',
        'postal_code' => '123 45',
        'city' => 'Teststad',
    ]);

    $draft = app(SaveDraftInvoice::class)($owner, $company, [
        'customer_id' => $customer->id,
        'invoice_date' => '2026-03-02',
        'rows' => [['description' => 'Synthetic service', 'quantity' => '1', 'price' => '1 000', 'vat_rate' => 2500]],
    ]);

    expect($balances()->get(1510, 0))->toBe(0)
        ->and($balances()->get(3001, 0))->toBe(0);

    // 1 000 kr net + 250 kr VAT = 1 250 kr receivable.
    $invoice = app(IssueInvoice::class)($owner, $draft);
    expect($invoice->total_ore->ore)->toBe(125_000)
        ->and($invoice->status)->toBe(InvoiceStatus::Issued)
        ->and($open())->toBe(125_000)
        ->and($balances()->get(1510, 0))->toBe($accrual ? 125_000 : 0)
        ->and($balances()->get(3001, 0))->toBe($accrual ? -100_000 : 0)
        ->and($balances()->get(2611, 0))->toBe($accrual ? -25_000 : 0);

    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00:00'));
    app(RegisterPayment::class)($owner, $invoice->fresh(), CarbonImmutable::today(), Money::ofOre(50_000));

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Issued)
        ->and($open())->toBe(75_000)
        ->and($balances()->get(1930, 0))->toBe(50_000)
        ->and($balances()->get(1510, 0))->toBe($accrual ? 75_000 : 0)
        ->and($balances()->get(3001, 0))->toBe($accrual ? -100_000 : -40_000)
        ->and($balances()->get(2611, 0))->toBe($accrual ? -25_000 : -10_000);

    // Credit 200 kr net + 50 kr VAT against the unpaid amount.
    $this->travelTo(CarbonImmutable::parse('2026-03-12 10:00:00'));
    $creditDraft = app(CreditInvoice::class)($owner, $invoice->fresh());
    $creditDraft = app(SaveDraftInvoice::class)($owner, $company, [
        'customer_id' => $customer->id,
        'invoice_date' => '2026-03-12',
        'due_date' => '2026-03-12',
        'tax_reduction' => $invoice->tax_reduction,
        'property_designation' => $invoice->property_designation,
        'rows' => [['description' => 'Synthetic service', 'quantity' => '1', 'price' => '200', 'vat_rate' => 2500]],
    ], $creditDraft);
    $credit = app(IssueInvoice::class)($owner, $creditDraft);
    $invoice->refresh();

    expect($credit->total_ore->ore)->toBe(-25_000)
        ->and($credit->status)->toBe(InvoiceStatus::Paid)
        ->and($credit->remaining()->ore)->toBe(0)
        ->and($invoice->credited_ore->ore)->toBe(25_000)
        ->and($invoice->remaining()->ore)->toBe(50_000)
        ->and($open())->toBe(50_000)
        ->and($balances()->get(1510, 0))->toBe($accrual ? 50_000 : 0)
        ->and($balances()->get(3001, 0))->toBe($accrual ? -80_000 : -40_000)
        ->and($balances()->get(2611, 0))->toBe($accrual ? -20_000 : -10_000)
        ->and($balances()->get(1930, 0))->toBe(50_000);

    // Refuse an overpayment of one öre without creating any payment or voucher.
    $this->travelTo(CarbonImmutable::parse('2026-03-20 10:00:00'));
    $before = $reports->trialBalance($query);
    $voucherCount = Voucher::query()->count();
    expect(fn () => app(RegisterPayment::class)($owner, $invoice->fresh(), CarbonImmutable::today(), Money::ofOre(50_001)))
        ->toThrow(ValidationException::class, 'Beloppet är större än det som återstår')
        ->and($invoice->payments()->count())->toBe(1)
        ->and($open())->toBe(50_000)
        ->and(Voucher::query()->count())->toBe($voucherCount)
        ->and($reports->trialBalance($query))->toBe($before);

    app(RegisterPayment::class)($owner, $invoice->fresh(), CarbonImmutable::today(), Money::ofOre(50_000));

    $trial = $reports->trialBalance($query);
    $closing = collect($trial['rows'])->pluck('closing', 'number');
    $income = $reports->incomeStatement($query);
    $sheet = $reports->balanceSheet($query);

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->fresh()->remaining()->ore)->toBe(0)
        ->and($invoice->payments()->count())->toBe(2)
        ->and($open())->toBe(0)
        ->and(Voucher::query()->count())->toBe($accrual ? 4 : 2)
        ->and($closing->get(1510, 0))->toBe(0)
        ->and($closing->get(1930, 0))->toBe(100_000)
        ->and($closing->get(3001, 0))->toBe(-80_000)
        ->and($closing->get(2611, 0))->toBe(-20_000)
        ->and($trial['totals']['closing'])->toBe(0)
        ->and($trial['totals']['debit'])->toBe($trial['totals']['credit'])
        ->and($income['result'])->toBe(80_000)
        ->and($sheet['sides']['assets']['closing'])->toBe(100_000)
        ->and($sheet['sides']['equity']['closing'])->toBe(100_000)
        ->and(app(LedgerVerifier::class)->verify($company)['ok'])->toBeTrue();
})->with([
    'fakturametoden' => [AccountingMethod::Fakturametoden],
    'kontantmetoden' => [AccountingMethod::Kontantmetoden],
]);
