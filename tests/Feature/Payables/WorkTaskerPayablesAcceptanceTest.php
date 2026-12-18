<?php

declare(strict_types=1);

use App\Actions\Banking\BankReconciliations;
use App\Actions\Invoicing\BookIncomingPayments;
use App\Actions\Invoicing\ImportBankFile;
use App\Actions\Invoicing\IssueInvoice;
use App\Actions\Invoicing\SaveCustomer;
use App\Actions\Invoicing\SaveDraftInvoice;
use App\Actions\Payables\ApprovePaymentBatch;
use App\Actions\Payables\ApproveSupplierInvoice;
use App\Actions\Payables\CreatePaymentBatch;
use App\Actions\Payables\ImportPaymentResponseFile;
use App\Actions\Payables\PaySupplierInvoice;
use App\Actions\Payables\RegisterSupplierInvoice;
use App\Actions\Payables\SavePaymentBankSettings;
use App\Actions\Payables\SaveSupplier;
use App\Actions\Payables\SaveSupplierInvoice;
use App\Domain\Accounting\LedgerVerifier;
use App\Domain\Accounting\Reports\LedgerQuery;
use App\Domain\Accounting\Reports\LedgerReports;
use App\Domain\Closing\LedgerReconciliation;
use App\Domain\Company\AccountingMethod;
use App\Domain\Invoicing\InvoiceStatus;
use App\Domain\Payables\PaymentBatchStatus;
use App\Domain\Payables\SupplierInvoiceStatus;
use App\Domain\Vat\EskdFile;
use App\Domain\Vat\VatReturn;
use App\Livewire\Accounting\LedgerReport;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\FiscalYear;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentBatchItem;
use App\Models\Voucher;
use App\Support\Money\Money;
use App\Support\Pain001\CreditTransferFile;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Bookkeeping;

/*
 * WT-QA-006: connected invoice, approval, bank-file and reconciliation
 * lifecycle, with hand-calculated balances in integer öre. The banking
 * details are the repository's existing synthetic test fixtures. Files
 * stay on fake local storage: never upload a payment file to any bank.
 */
it('reconciles supplier and customer invoices through bank responses and payments', function (AccountingMethod $method) {
    Storage::fake('local');
    Mail::fake();
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-03-10 10:00:00'));
    [$owner, $company] = Bookkeeping::company();
    $company->forceFill(['accounting_method' => $method, 'separate_supplier_approval' => true])->save();
    CurrentCompany::set($company);
    $this->actingAs($owner);
    $bookkeeper = Bookkeeping::member($company, 'bookkeeper');
    $approver = Bookkeeping::member($company, 'approver');
    $auditor = Bookkeeping::member($company, 'auditor');
    $accrual = $method === AccountingMethod::Fakturametoden;
    $year = FiscalYear::query()->whereDate('start_date', '2026-01-01')->sole();
    $query = LedgerQuery::forYear($year);
    $reports = app(LedgerReports::class);
    $balance = fn () => collect($reports->trialBalance($query)['rows'])->pluck('closing', 'number');
    $ledger = function (string $side, string $date, int $open) use ($accrual): void {
        $report = LedgerReconciliation::on($side, CarbonImmutable::parse($date));
        expect($report['account'])->toBe($side === LedgerReconciliation::CUSTOMERS ? 1510 : 2440)
            ->and($report['ledger'])->toBe($open)
            ->and($report['balance'])->toBe($accrual ? $open : 0)
            ->and($report['difference'])->toBe($accrual ? 0 : $open);
    };

    // Opening bank 25 000 kr; customer sale 1 000 + 250 kr VAT.
    Bookkeeping::postRows($owner, $company, '2026-03-01', [1930 => 2_500_000, 2081 => -2_500_000]);
    $customer = app(SaveCustomer::class)($owner, $company, [
        'name' => 'WT QA Testkund AB', 'payment_terms_days' => 30,
        'address_line1' => 'Testgatan 1', 'postal_code' => '123 45', 'city' => 'Teststad',
    ]);
    $sale = app(IssueInvoice::class)($owner, app(SaveDraftInvoice::class)($owner, $company, [
        'customer_id' => $customer->id, 'invoice_date' => '2026-03-02',
        'rows' => [['description' => 'Synthetic service', 'quantity' => '1', 'price' => '1000', 'vat_rate' => 2500]],
    ]))->fresh();
    expect($sale->total_ore->ore)->toBe(125_000);

    // Two supplier invoices: 500 + 125 and 200 + 50 kr VAT.
    $supplier = app(SaveSupplier::class)($owner, $company, [
        'name' => 'WT QA Testleverantör AB', 'bankgiro' => '5050-1055',
        'payment_terms_days' => 30, 'default_account' => 4010,
    ]);
    $draftA = app(SaveSupplierInvoice::class)($bookkeeper, $company, [
        'supplier_id' => $supplier->id, 'invoice_number' => 'WT-QA-A', 'invoice_date' => '2026-03-03',
        'total' => '625', 'vat' => '125', 'rows' => [['account' => '4010', 'amount' => '500']],
    ], file: UploadedFile::fake()->createWithContent('wt-test-underlag.pdf', "%PDF-1.4\n%%EOF"));
    $draftB = app(SaveSupplierInvoice::class)($bookkeeper, $company, [
        'supplier_id' => $supplier->id, 'invoice_number' => 'WT-QA-B', 'invoice_date' => '2026-03-03',
        'total' => '250', 'vat' => '50', 'rows' => [['account' => '4010', 'amount' => '200']],
    ]);
    $ledger(LedgerReconciliation::SUPPLIERS, '2026-03-10', 0);
    $invoiceA = app(RegisterSupplierInvoice::class)($bookkeeper, $draftA)->fresh();
    $invoiceB = app(RegisterSupplierInvoice::class)($bookkeeper, $draftB)->fresh();
    expect($invoiceA->status)->toBe(SupplierInvoiceStatus::Registered)
        ->and($invoiceA->voucher_id !== null)->toBe($accrual)
        ->and($invoiceB->voucher_id !== null)->toBe($accrual)
        ->and($balance()->get(2440, 0))->toBe($accrual ? -87_500 : 0)
        ->and($balance()->get(2641, 0))->toBe($accrual ? 17_500 : 0);
    $ledger(LedgerReconciliation::CUSTOMERS, '2026-03-10', 125_000);
    $ledger(LedgerReconciliation::SUPPLIERS, '2026-03-10', 87_500);

    // The preparer cannot self-approve; unauthorised or premature payment is blocked.
    expect(fn () => app(ApproveSupplierInvoice::class)($bookkeeper, $invoiceA))->toThrow(ValidationException::class)
        ->and(fn () => app(ApproveSupplierInvoice::class)($auditor, $invoiceA))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PaySupplierInvoice::class)($owner, $invoiceA, CarbonImmutable::today(), Money::ofOre(62_500)))->toThrow(AuthorizationException::class);
    $invoiceA = app(ApproveSupplierInvoice::class)($approver, $invoiceA)->fresh();
    $invoiceB = app(ApproveSupplierInvoice::class)($approver, $invoiceB)->fresh();
    expect($invoiceA->approved_by)->toBe($approver->id)
        ->and($invoiceB->status)->toBe(SupplierInvoiceStatus::Approved);

    app(SavePaymentBankSettings::class)($owner, $company, ['payment_bank' => 'HANDELSBANKEN', 'iban' => 'SE4550000000058398257466', 'bank_agreement_id' => 'WT-QA-ONLY']);
    $company->refresh();
    $batch = app(CreatePaymentBatch::class)($owner, $company, [$invoiceA->id, $invoiceB->id], CarbonImmutable::parse('2026-03-12'), true);
    expect($batch->isApproved())->toBeFalse()
        ->and(fn () => app(ApprovePaymentBatch::class)($owner, $batch))->toThrow(ValidationException::class);
    $this->get(route('payables.batches.file', $batch))->assertRedirect(route('payables.batches.index'));
    $batch = app(ApprovePaymentBatch::class)($approver, $batch)->fresh();
    $xml = Storage::disk('local')->get($batch->file_path);
    $document = new DOMDocument;
    $document->loadXML($xml, LIBXML_NONET);
    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('p', CreditTransferFile::NAMESPACE);
    expect($batch->total_ore->ore)->toBe(87_500)
        ->and($xpath->evaluate('string(//p:GrpHdr/p:CtrlSum)'))->toBe('875.00')
        ->and($xpath->evaluate('string(//p:GrpHdr/p:NbOfTxs)'))->toBe('2')
        ->and(hash('sha256', $xml))->toBe($batch->file_sha256)
        ->and(SupplierPayment::query()->count())->toBe(0);
    $this->get(route('payables.batches.file', $batch))->assertOk()->assertDownload('betalfil-1-2026-03-12.xml');
    $itemA = $batch->items()->where('supplier_invoice_id', $invoiceA->id)->sole();
    $itemB = $batch->items()->where('supplier_invoice_id', $invoiceB->id)->sole();

    $this->travelTo(CarbonImmutable::parse('2026-03-12 18:00:00'));
    $response = fn (string $contents) => app(ImportPaymentResponseFile::class)($owner, $company, UploadedFile::fake()->createWithContent('synthetic-response.xml', $contents));
    $status = <<<XML
        <Document xmlns="urn:iso:std:iso:20022:tech:xsd:pain.002.001.03"><CstmrPmtStsRpt>
        <GrpHdr><MsgId>WT-QA-STATUS</MsgId></GrpHdr>
        <OrgnlGrpInfAndSts><OrgnlMsgId>{$batch->message_id}</OrgnlMsgId><GrpSts>PART</GrpSts></OrgnlGrpInfAndSts>
        <OrgnlPmtInfAndSts><OrgnlPmtInfId>{$batch->message_id}</OrgnlPmtInfId>
        <TxInfAndSts><OrgnlEndToEndId>{$itemA->end_to_end_id}</OrgnlEndToEndId><TxSts>ACCP</TxSts></TxInfAndSts>
        <TxInfAndSts><OrgnlEndToEndId>{$itemB->end_to_end_id}</OrgnlEndToEndId><TxSts>RJCT</TxSts><StsRsnInf><Rsn><Cd>AC03</Cd></Rsn></StsRsnInf></TxInfAndSts>
        </OrgnlPmtInfAndSts></CstmrPmtStsRpt></Document>
        XML;
    expect($response($status)['applied'])->toBe(2)
        ->and($itemB->fresh()->isRejected())->toBeTrue()
        ->and(SupplierPayment::query()->count())->toBe(0);
    $ledger(LedgerReconciliation::SUPPLIERS, '2026-03-12', 87_500);

    // File receipt and bank acceptance do not book money; only a booked debit does.
    $debit = function (SupplierPaymentBatchItem $item, string $message, string $amount, string $date, string $reference, bool $statement = false): string {
        $root = $statement ? 'BkToCstmrStmt' : 'BkToCstmrDbtCdtNtfctn';
        $container = $statement ? 'Stmt' : 'Ntfctn';
        $format = $statement ? 'camt.053' : 'camt.054';

        return <<<XML
            <Document xmlns="urn:iso:std:iso:20022:tech:xsd:{$format}.001.02"><{$root}>
            <GrpHdr><MsgId>{$reference}</MsgId></GrpHdr><{$container}><Id>WT-QA</Id>
            <Ntry><Amt Ccy="SEK">{$amount}</Amt><CdtDbtInd>DBIT</CdtDbtInd><Sts>BOOK</Sts><BookgDt><Dt>{$date}</Dt></BookgDt><AcctSvcrRef>{$reference}</AcctSvcrRef>
            <NtryDtls><TxDtls><Refs><MsgId>{$message}</MsgId><EndToEndId>{$item->end_to_end_id}</EndToEndId></Refs>
            <AmtDtls><TxAmt><Amt Ccy="SEK">{$amount}</Amt></TxAmt></AmtDtls></TxDtls></NtryDtls></Ntry>
            </{$container}></{$root}></Document>
            XML;
    };
    $debitA = $debit($itemA, $batch->message_id, '625.00', '2026-03-12', 'WT-QA-DEBIT-A');
    expect($response($debitA)['applied'])->toBe(1)
        ->and($invoiceA->fresh()->status)->toBe(SupplierInvoiceStatus::Paid)
        ->and($invoiceB->fresh()->status)->toBe(SupplierInvoiceStatus::Approved)
        ->and($batch->fresh()->status)->toBe(PaymentBatchStatus::Confirmed);
    $ledger(LedgerReconciliation::SUPPLIERS, '2026-03-12', 25_000);
    $count = Voucher::query()->count();
    expect(fn () => $response($debitA))->toThrow(ValidationException::class, 'redan inläst');
    $duplicate = $response($debit($itemA, $batch->message_id, '625.00', '2026-03-12', 'WT-QA-STMT-A', true));
    expect($duplicate['import']->format)->toBe('camt.053')
        ->and(SupplierPayment::query()->count())->toBe(1)
        ->and(Voucher::query()->count())->toBe($count);

    // The rejected invoice is still payable, in a new approved file.
    $retry = app(CreatePaymentBatch::class)($owner, $company, [$invoiceB->id], CarbonImmutable::parse('2026-03-13'), true);
    $retry = app(ApprovePaymentBatch::class)($approver, $retry)->fresh();
    $this->travelTo(CarbonImmutable::parse('2026-03-13 18:00:00'));
    expect($response($debit($retry->items()->sole(), $retry->message_id, '250.00', '2026-03-13', 'WT-QA-STMT-B', true))['applied'])->toBe(1)
        ->and($invoiceB->fresh()->status)->toBe(SupplierInvoiceStatus::Paid)
        ->and(SupplierPayment::query()->count())->toBe(2);
    $ledger(LedgerReconciliation::SUPPLIERS, '2026-03-13', 0);
    expect($balance()->get(1930))->toBe(2_412_500);

    // Two actual imported customer credits. Re-import and re-book are idempotent.
    $credit = function (string $amount, string $date, string $ref) use ($sale): string {
        return <<<XML
            <Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.054.001.02"><BkToCstmrDbtCdtNtfctn>
            <GrpHdr><MsgId>{$ref}</MsgId></GrpHdr><Ntfctn><Id>WT-QA</Id>
            <Ntry><Amt Ccy="SEK">{$amount}</Amt><CdtDbtInd>CRDT</CdtDbtInd><Sts>BOOK</Sts><BookgDt><Dt>{$date}</Dt></BookgDt>
            <NtryDtls><TxDtls><Refs><AcctSvcrRef>{$ref}</AcctSvcrRef></Refs><AmtDtls><TxAmt><Amt Ccy="SEK">{$amount}</Amt></TxAmt></AmtDtls>
            <RmtInf><Strd><CdtrRefInf><Tp><CdOrPrtry><Cd>SCOR</Cd></CdOrPrtry></Tp><Ref>{$sale->ocr}</Ref></CdtrRefInf></Strd></RmtInf>
            </TxDtls></NtryDtls></Ntry></Ntfctn></BkToCstmrDbtCdtNtfctn></Document>
            XML;
    };
    $importCredit = fn (string $contents) => app(ImportBankFile::class)($owner, $company, UploadedFile::fake()->createWithContent('synthetic-credit.xml', $contents));
    $this->travelTo(CarbonImmutable::parse('2026-03-20 18:00:00'));
    $part = $credit('500.00', '2026-03-20', 'WT-QA-CREDIT-1');
    $import = $importCredit($part)['import'];
    expect($import->transactions()->sole()->invoice_id)->toBe($sale->id)
        ->and(app(BookIncomingPayments::class)($owner, $company, $import->transactions()->pluck('id')->all()))->toBe(1)
        ->and(app(BookIncomingPayments::class)($owner, $company, $import->transactions()->pluck('id')->all()))->toBe(0)
        ->and($importCredit($part)['skipped'])->toBe(1);
    $ledger(LedgerReconciliation::CUSTOMERS, '2026-03-20', 75_000);
    $this->travelTo(CarbonImmutable::parse('2026-03-21 18:00:00'));
    $final = $importCredit($credit('750.00', '2026-03-21', 'WT-QA-CREDIT-2'))['import'];
    expect(app(BookIncomingPayments::class)($owner, $company, $final->transactions()->pluck('id')->all()))->toBe(1)
        ->and($sale->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($sale->payments()->count())->toBe(2);
    $ledger(LedgerReconciliation::CUSTOMERS, '2026-03-21', 0);
    // Later payments must not alter historical open balances.
    $ledger(LedgerReconciliation::CUSTOMERS, '2026-03-10', 125_000);
    $ledger(LedgerReconciliation::SUPPLIERS, '2026-03-10', 87_500);

    // Independent final balances: 25 000 + 1 250 - 875 = 25 375 bank;
    // 1 000 - 700 = 300 profit; 250 - 175 = 75 VAT payable.
    $this->travelTo(CarbonImmutable::parse('2026-04-10 10:00:00'));
    $closing = $balance();
    foreach ([1510 => 0, 2440 => 0, 1930 => 2_537_500, 3001 => -100_000, 4010 => 70_000, 2611 => -25_000, 2641 => 17_500] as $account => $expected) {
        expect($closing->get($account, 0))->toBe($expected, "Account {$account}");
    }
    $trial = $reports->trialBalance($query);
    expect($trial['totals']['debit'])->toBe($trial['totals']['credit'])
        ->and($trial['totals']['closing'])->toBe(0)
        ->and($reports->incomeStatement($query)['result'])->toBe(30_000)
        ->and(app(LedgerVerifier::class)->verify($company)['ok'])->toBeTrue();
    $vat = VatReturn::calculate($year, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-03-31'));
    expect(array_filter($vat->boxes()))->toBe([5 => 1000, 10 => 250, 48 => 175, 49 => 75])
        ->and(EskdFile::render($company, $vat))->toContain('<MomsBetala>75</MomsBetala>');

    $bank = Account::query()->where('number', 1930)->sole();
    $reconciliations = app(BankReconciliations::class);
    expect($reconciliations->prepare($company, $bank, CarbonImmutable::parse('2026-03-31'))['ledger'])->toBe(2_537_500)
        ->and(fn () => $reconciliations->save($owner, $company, $bank, '2026-03-31', '25374', [], null))->toThrow(ValidationException::class);
    $reconciliation = $reconciliations->save($owner, $company, $bank, '2026-03-31', '25375', [], null);
    expect($reconciliation->isBalanced())->toBeTrue()
        ->and($reconciliation->difference_ore->ore)->toBe(0)
        ->and(AuditLog::query()->where('action', 'supplier_invoice.approved')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'payment_batch.approved')->count())->toBe(2);

    // The actual reskontra views show the same open balance, and tenant B cannot download tenant A's file.
    Livewire::test(LedgerReport::class)->set('date', '2026-03-31')->assertSee('Reskontran stämmer med kontot.')
        ->set('side', LedgerReconciliation::SUPPLIERS)->assertSee('Reskontran stämmer med kontot.');
    [$stranger] = Bookkeeping::company();
    $this->actingAs($stranger)->get(route('payables.batches.file', $batch))->assertNotFound();
})->with([
    'fakturametoden' => [AccountingMethod::Fakturametoden],
    'kontantmetoden' => [AccountingMethod::Kontantmetoden],
]);
