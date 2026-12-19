<?php

declare(strict_types=1);

use App\Actions\Accounting\LockPeriod;
use App\Actions\Payables\SavePaymentBankSettings;
use App\Actions\TaxAccount\BookTaxAccountTransaction;
use App\Actions\TaxAccount\ReconcileTaxAccount;
use App\Domain\TaxAccount\TaxAccountMatcher;
use App\Models\SkatteverketToken;
use App\Models\TaxAccountPosting;
use App\Models\Voucher;
use App\Modules\Payroll\Actions\AddPayrollAccounts;
use App\Modules\Payroll\Actions\AgiSubmissions;
use App\Modules\Payroll\Actions\PayrollRuns;
use App\Modules\Payroll\Actions\SalaryPaymentFile;
use App\Modules\Payroll\Models\AgiSubmission;
use App\Modules\Payroll\Models\PayrollRuleVersion;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Models\VacationLiabilitySnapshot;
use App\Modules\Payroll\Support\Agi\AgiXml;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\Bookkeeping;
use Tests\Support\Payroll;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-04-10 10:00:00'));
    Http::preventStrayRequests();
    Mail::fake();
    Storage::fake('local');
    [$this->owner, $this->company] = Bookkeeping::company();
    $this->company->forceFill(['phone' => '08-123 456 78'])->save();
    Payroll::setUp($this->company, $this->owner);
    PayrollRuleVersion::create(['key' => 'agi.schema_version', 'valid_from' => '2026-01-01', 'value' => ['version' => '1.1'], 'source_url' => 'https://example.test'])
        ->forceFill(['verified_by' => 'Testperson', 'verified_at' => now()])->save();
    $this->admin = Bookkeeping::member($this->company, 'admin');
    $this->worker = Bookkeeping::member($this->company, 'employee');
    $this->colleague = Bookkeeping::member($this->company, 'employee');
    CurrentCompany::set($this->company);
    $this->actingAs($this->owner);

    // Reuse the repository's synthetic employee and bank fixtures. No bank or
    // authority is contacted; the payment file and AGI remain in memory/fake storage.
    $this->employee = Payroll::employee($this->owner, $this->company, [
        'user_id' => $this->worker->id,
        'bank_clearing' => '8327',
        'bank_account' => '9934567890',
    ]);
    $this->runs = app(PayrollRuns::class);
    app(AddPayrollAccounts::class)($this->owner, $this->company);
});

/** @return array<int, int> Signed öre by account, debit positive. */
function wtPayrollRows(Voucher $voucher): array
{
    $rows = [];

    foreach ($voucher->load('rows.account')->rows as $row) {
        $number = $row->account->number;
        $rows[$number] = ($rows[$number] ?? 0) + $row->debit_ore->ore - $row->credit_ore->ore;
    }

    ksort($rows);

    return $rows;
}

it('reconciles the synthetic sick-pay run from calculation to PDF, salary file, AGI and ledger', function () {
    $run = $this->runs->create($this->owner, $this->company, '2026-04');
    $this->runs->recordAbsence($this->owner, $run, [
        'employee_id' => $this->employee->id,
        'type' => 'SICK',
        'date_from' => '2026-04-07',
        'date_to' => '2026-04-08',
        'hours' => '8',
    ]);
    $this->runs->calculate($this->owner, $run);

    // Fixture: 32 000 kr monthly, 40 h/week, 16 h sick.
    // 32 000 × 12 / 52 / 40 × 16 = 2 953,85 kr deduction;
    // 80% sick pay = 2 363,08 kr, less 1 181,54 kr karens.
    // Table 33 column 1, interval 30 201–30 400: 5 979 kr.
    // Full contribution: 30 227,69 × 31,42% = 9 497,54 kr.
    // These are reference figures for this fixture, not a verification of all rules.
    $payslip = Payslip::query()->sole();
    expect($payslip->gross_ore->ore)->toBe(3_022_769)
        ->and($payslip->tax_ore->ore)->toBe(597_900)
        ->and($payslip->net_ore->ore)->toBe(2_424_869)
        ->and($payslip->employer_contribution_ore->ore)->toBe(949_754)
        ->and(fn () => $this->runs->approve($this->owner, $run->fresh()))->toThrow(ValidationException::class, 'kan därför inte attestera');

    $this->actingAs($this->worker)->get(route('payroll.portal.payslip', $payslip))->assertNotFound();
    $this->actingAs($this->owner);
    $this->runs->approve($this->admin, $run->fresh());
    $this->get(route('payroll.payslips.pdf', $payslip))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->worker)->get(route('payroll.portal.payslip', $payslip))->assertOk();
    $this->actingAs($this->colleague)->get(route('payroll.portal.payslip', $payslip))->assertNotFound();
    $this->actingAs($this->owner);
    CurrentCompany::set($this->company);

    app(SavePaymentBankSettings::class)($this->owner, $this->company, ['payment_bank' => 'HANDELSBANKEN', 'iban' => 'SE45 5000 0000 0583 9825 7466', 'bank_agreement_id' => '5566778899']);
    $file = app(SalaryPaymentFile::class)($this->owner, $run->fresh(), true);
    $payment = simplexml_load_string($file['xml']);
    $payment->registerXPathNamespace('p', 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.03');

    expect((string) $payment->xpath('//p:CdtTrfTxInf/p:Amt/p:InstdAmt')[0])->toBe('24248.69')
        ->and((string) $payment->xpath('//p:ReqdExctnDt')[0])->toBe('2026-04-24')
        ->and((string) $payment->xpath('//p:PmtTpInf/p:CtgyPurp/p:Cd')[0])->toBe('SALA')
        ->and($payment->xpath('//p:CdtTrfTxInf'))->toHaveCount(1);

    // A fake confirmation, not a real transfer.
    $this->runs->markPaid($this->owner, $run->fresh());
    $posted = $this->runs->post($this->owner, $run->fresh());
    $rows = wtPayrollRows($posted->voucher);
    expect($posted->status)->toBe(PayrollRun::POSTED)
        ->and($posted->voucher->reference())->toBe('L1')
        ->and($rows)->toBe([1930 => -2_424_869, 2710 => -597_900, 2730 => -949_754, 2920 => -4_354_740, 2940 => -1_368_259, 7010 => 2_904_615, 7081 => 118_154, 7090 => 4_354_740, 7510 => 949_754, 7519 => 1_368_259])
        ->and(array_sum($rows))->toBe(0)
        ->and(VacationLiabilitySnapshot::query()->sole()->liability_ore)->toBe(4_354_740)
        ->and(fn () => $this->runs->post($this->owner, $posted->fresh()))->toThrow(AuthorizationException::class);

    $submission = app(AgiSubmissions::class)->generate($this->owner, $this->company, '2026-04');
    $contents = (string) Storage::disk('local')->get($submission->xml_path);
    $agi = simplexml_load_string($contents);
    $agi->registerXPathNamespace('agd', AgiXml::COMPONENT_NS);

    $field = fn (string $xpath): string => (string) ($agi->xpath($xpath)[0] ?? '');
    expect($submission->status)->toBe(AgiSubmission::GENERATED)
        ->and($submission->sha256)->toBe(hash('sha256', $contents))
        ->and($field('//agd:HU/agd:RedovisningsPeriod'))->toBe('202604')
        ->and($field('//agd:HU/agd:SummaSkatteavdr[@faltkod="497"]'))->toBe('5979')
        ->and($field('//agd:HU/agd:SummaArbAvgSlf[@faltkod="487"]'))->toBe('9497')
        ->and($field('//agd:IU/agd:KontantErsattningUlagAG[@faltkod="011"]'))->toBe('30227')
        ->and($field('//agd:IU/agd:AvdrPrelSkatt[@faltkod="001"]'))->toBe('5979')
        ->and($agi->xpath('//agd:IU'))->toHaveCount(1);

    // AGI XML tests the existing whole-krona export convention. Its legal
    // rounding and the remote schema/acceptance are separate release gates.
    $this->travelTo(CarbonImmutable::parse('2026-05-12 10:00:00'));
    $tax = $this->runs->postTax($this->owner, $posted->fresh(), CarbonImmutable::parse('2026-05-12'));
    expect(wtPayrollRows($tax->taxVoucher))->toBe([1630 => -1_547_654, 2710 => 597_900, 2730 => 949_754])
        ->and($tax->taxVoucher->reference())->toBe('L2')
        ->and(fn () => $this->runs->postTax($this->owner, $tax->fresh(), CarbonImmutable::parse('2026-05-12')))->toThrow(ValidationException::class, 'bara en gång');

    // QA #14: the fictional statement reports whole kronor, whereas L2
    // currently moves 1630 by 15 476,54 kr. The existing posting must not
    // cause either statement row to be offered as a fresh full posting.
    // TODO(legal-verify): determine the explicit monthly rounding correction
    // and payment-month handling; never alter an already posted voucher.
    $day = CarbonImmutable::parse('2026-05-12');
    $statement = [
        ['id' => 10001, 'date' => '2026-05-12', 'interestDate' => '2026-05-12', 'text' => 'Avdragen skatt april 2026', 'skatteverket' => -5979, 'kronofogden' => null],
        ['id' => 10002, 'date' => '2026-05-12', 'interestDate' => '2026-05-12', 'text' => 'Arbetsgivaravgift april 2026', 'skatteverket' => -9497, 'kronofogden' => null],
    ];
    $reconciliation = ReconcileTaxAccount::reconcile($this->company, $statement, $day, $day);

    expect($reconciliation['transactions'])->toHaveCount(2)
        ->and(array_column($reconciliation['transactions'], 'status'))->toBe([TaxAccountMatcher::REVIEW, TaxAccountMatcher::REVIEW])
        ->and(array_column($reconciliation['transactions'], 'proposal'))->toBe([null, null])
        ->and(array_column($reconciliation['unmatched'], 'amount_ore'))->toBe([-1547654]);

    // Narrow statement window starts one day after the payroll booking,
    // but Skatteverket's interest date still points to L2.
    $nextDay = $day->addDay();
    $laterStatement = array_map(fn (array $row): array => [...$row, 'date' => $nextDay->toDateString()], $statement);
    $later = ReconcileTaxAccount::reconcile($this->company, $laterStatement, $nextDay, $nextDay);
    expect(array_column($later['transactions'], 'status'))->toBe([TaxAccountMatcher::REVIEW, TaxAccountMatcher::REVIEW]);

    // The real booking action must also refuse a stale/direct request.
    config([
        'services.skatteverket.environment' => 'test',
        'services.skatteverket.oauth_client_id' => 'fake-oauth',
        'services.skatteverket.oauth_client_secret' => 'fake-oauth-secret',
        'services.skatteverket.api_client_id' => 'fake-api',
        'services.skatteverket.api_client_secret' => 'fake-api-secret',
        'services.skatteverket.pilot_users' => '',
    ]);
    SkatteverketToken::create([
        'user_id' => $this->owner->id,
        'access_token' => 'synthetic-access-token',
        'scope' => 'ska',
        'expires_at' => now()->addHour(),
    ]);
    Http::fake([
        'https://api.test.skatteverket.se/beskattning/skattekonto/v2/skattekonton/*/transaktioner*' => Http::response([
            'datumFrom' => $day->toDateString(),
            'tidigareTransaktioner' => array_map(fn (array $row): array => [
                'transaktionsidentitet' => $row['id'],
                'transaktionsdatum' => $row['date'],
                'ranteberakningsdatum' => $row['interestDate'],
                'transaktionstext' => $row['text'],
                'beloppSkatteverket' => $row['skatteverket'],
            ], $statement),
        ]),
    ]);
    $voucherCount = Voucher::query()->count();

    expect(fn () => app(BookTaxAccountTransaction::class)($this->owner, $this->company, 10001, 2710, $day, $day))
        ->toThrow(ValidationException::class, 'Kontrollera AGI och löneverifikationen')
        ->and(fn () => app(BookTaxAccountTransaction::class)($this->owner, $this->company, 10002, 2730, $day, $day))
        ->toThrow(ValidationException::class, 'Kontrollera AGI och löneverifikationen')
        ->and(Voucher::query()->count())->toBe($voucherCount)
        ->and(TaxAccountPosting::query()->count())->toBe(0);

    [$stranger] = Bookkeeping::company();
    $this->actingAs($stranger)->get(route('payroll.payslips.pdf', $payslip))->assertNotFound();
    $this->get(route('payroll.runs.show', $run))->assertNotFound();
});

it('does not post salary into a locked accounting period', function () {
    $run = $this->runs->create($this->owner, $this->company, '2026-04');
    $this->runs->calculate($this->owner, $run);
    $this->runs->approve($this->admin, $run->fresh());
    $this->runs->markPaid($this->owner, $run->fresh());
    $this->travelTo(CarbonImmutable::parse('2026-05-01 10:00:00'));
    app(LockPeriod::class)($this->owner, $this->company, CarbonImmutable::parse('2026-04-30'));

    expect(fn () => $this->runs->post($this->owner, $run->fresh()))->toThrow(ValidationException::class)
        ->and($run->fresh()->status)->toBe(PayrollRun::PAID)
        ->and($run->fresh()->posted_voucher_id)->toBeNull()
        ->and(VacationLiabilitySnapshot::query()->count())->toBe(0)
        ->and(Voucher::query()->count())->toBe(0);
});

it('keeps possible payroll overlaps separate from exact and unrelated tax account matches', function () {
    $day = '2026-05-12';
    $rows = [
        ['id' => 1, 'date' => $day, 'interestDate' => $day, 'text' => 'Avdragen skatt april 2026', 'skatteverket' => -5979, 'kronofogden' => null],
        ['id' => 2, 'date' => $day, 'interestDate' => $day, 'text' => 'Arbetsgivaravgift april 2026', 'skatteverket' => -9497, 'kronofogden' => null],
    ];
    $entry = ['voucher_id' => '1', 'reference' => 'L2', 'date' => $day, 'amount_ore' => -1547654, 'payroll' => true];
    $statuses = fn (array $transactions, array $entries): array => array_column(TaxAccountMatcher::match($transactions, $entries, [])['transactions'], 'status');

    expect($statuses($rows, [$entry]))->toBe([TaxAccountMatcher::REVIEW, TaxAccountMatcher::REVIEW])
        ->and($statuses($rows, [[...$entry, 'amount_ore' => -1547600]]))->toBe([TaxAccountMatcher::MATCHED_SUM, TaxAccountMatcher::MATCHED_SUM])
        ->and($statuses($rows, [[...$entry, 'amount_ore' => -597900]]))->toBe([TaxAccountMatcher::MATCHED, TaxAccountMatcher::REVIEW])
        ->and($statuses($rows, [[...$entry, 'payroll' => false]]))->toBe([TaxAccountMatcher::MISSING, TaxAccountMatcher::MISSING])
        ->and($statuses($rows, [[...$entry, 'date' => '2026-05-11']]))->toBe([TaxAccountMatcher::MISSING, TaxAccountMatcher::MISSING])
        ->and($statuses($rows, [[...$entry, 'corrected_by' => '2'], ['voucher_id' => '2', 'reference' => 'A3', 'date' => $day, 'amount_ore' => 1547654]]))->toBe([TaxAccountMatcher::MISSING, TaxAccountMatcher::MISSING])
        ->and($statuses([...$rows, [...$rows[0], 'id' => 3, 'text' => 'Moms april 2026']], [$entry]))->toBe([TaxAccountMatcher::REVIEW, TaxAccountMatcher::REVIEW, TaxAccountMatcher::MISSING]);
});
