<?php

declare(strict_types=1);

use App\Actions\Accruals\Accruals;
use App\Actions\AnnualReport\SaveAnnualReport;
use App\Actions\Assets\FixedAssets;
use App\Actions\Banking\BankReconciliations;
use App\Actions\Closing\YearEndClosing;
use App\Actions\IncomeTax\IncomeTaxReturns;
use App\Domain\Accounting\AccountType;
use App\Domain\Accounting\FiscalYearStatus;
use App\Domain\AnnualReport\AnnualAccounts;
use App\Domain\AnnualReport\AnnualReportDocument;
use App\Domain\Closing\ClosingChecklist;
use App\Domain\Closing\YearResult;
use App\Domain\Company\VatPeriod;
use App\Domain\IncomeTax\Ink2;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\OpeningBalance;
use App\Models\Voucher;
use App\Support\Ixbrl\K2AnnualReportIxbrl;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\Bookkeeping;

/**
 * Two-year synthetic K2 AB. Expected figures below are calculated from the
 * fixture, not from an application tax calculator or generated report.
 * No external submission, payment, real customer data or tax advice.
 */
it('reconciles two years of accruals, depreciation, closing, reports and tax export', function () {
    $this->travelTo(CarbonImmutable::parse('2028-03-10 10:00:00'));
    Http::preventStrayRequests();
    Mail::fake();
    Storage::fake('local');
    [$owner, $company] = Bookkeeping::company();
    $company->forceFill(['vat_period' => VatPeriod::None, 'org_number' => '556000-0001', 'legal_name' => 'WT QA Testbolag AB', 'postal_code' => '123 45', 'city' => 'Teststad'])->save();
    CurrentCompany::set($company);
    $this->actingAs($owner);

    $year = FiscalYear::query()->whereDate('start_date', '2026-01-01')->firstOrFail();
    $closing = app(YearEndClosing::class);
    $assets = app(FixedAssets::class);
    $accruals = app(Accruals::class);
    $assets->addAccounts($owner, $company);
    foreach ([2081 => 'Aktiekapital', 1790 => 'Förutbetalda kostnader', 2990 => 'Upplupna kostnader', 6310 => 'Företagsförsäkring'] as $number => $name) {
        Account::query()->firstOrCreate(['number' => $number], ['name' => $name, 'type' => AccountType::forNumber($number)]);
    }
    $bank = Account::query()->where('number', 1930)->firstOrFail();

    // Cash 25,000 + 100,000 - 20,000 - 36,000 - 12,000 = 57,000 kr.
    Bookkeeping::post($owner, $company, 2_500_000, 1930, 2081, '2026-01-01');
    Bookkeeping::post($owner, $company, 10_000_000, 1930, 3001, '2026-03-01');
    Bookkeeping::post($owner, $company, 2_000_000, 5010, 1930, '2026-04-01');
    Bookkeeping::post($owner, $company, 3_600_000, 1220, 1930, '2026-10-01');
    Bookkeeping::post($owner, $company, 1_200_000, 6310, 1930, '2026-10-01');

    $machine = $assets->save($owner, $company, [
        'name' => 'WT QA Maskin', 'category' => 'EQUIPMENT', 'acquired_on' => '2026-10-01', 'acquisition' => '36 000',
        'life_months' => '36', 'depreciation_start' => '2026-10-01', 'asset_account' => '1220', 'accumulated_account' => '1229', 'expense_account' => '7832',
    ]);
    $insurance = $accruals->save($owner, $company, [
        'name' => 'WT QA Försäkring', 'kind' => 'PREPAID_EXPENSE', 'total' => '12 000', 'balance_account' => '1790',
        'result_account' => '6310', 'start_month' => '2026-10', 'months' => '12', 'move_from_result' => true,
    ]);
    $electricity = $accruals->save($owner, $company, [
        'name' => 'WT QA El', 'kind' => 'ACCRUED_EXPENSE', 'total' => '2 500', 'balance_account' => '2990',
        'result_account' => '5010', 'start_month' => '2026-12', 'months' => '1',
    ]);

    $items = collect(ClosingChecklist::for($company, $year))->keyBy('key');
    expect($items['assets']['status'])->toBe(ClosingChecklist::TODO)
        ->and($items['accruals']['status'])->toBe(ClosingChecklist::TODO)
        ->and($items['bank']['status'])->toBe(ClosingChecklist::TODO)
        ->and(fn () => $closing->close($owner, $year))->toThrow(ValidationException::class);

    $assets->depreciate($owner, $company, '2026-12');
    $accruals->run($owner, $company, '2026-12');
    expect($assets->depreciate($owner, $company, '2026-12'))->toBeNull()
        ->and($accruals->run($owner, $company, '2026-12'))->toBe([])
        ->and($machine->fresh()->bookValueOre())->toBe(3_300_000)
        ->and($insurance->fresh()->load('postings')->remainingOre())->toBe(900_000);

    $accounts = AnnualAccounts::for($year);
    // 100,000 - 20,000 - 3,000 insurance - 2,500 electricity - 3,000 depreciation = 71,500.
    expect($accounts->yearResult())->toBe(7_150_000)
        ->and($accounts->balanceSheet())->toMatchArray(['assets' => 9_900_000, 'equity_liabilities' => 9_900_000]);
    app(BankReconciliations::class)->save($owner, $company, $bank, '2026-12-31', '57 000', [], null);
    foreach (array_keys(ClosingChecklist::MANUAL) as $key) {
        $closing->check($owner, $year, $key, true);
    }
    // Manually specified fixture tax: 71,500 x .206 = 14,729.
    expect($closing->bookTax($owner, $year, '14 729')->amount_ore->ore)->toBe(1_472_900)
        ->and($closing->bookResult($owner, $year)->amount_ore->ore)->toBe(5_677_100)
        ->and(YearResult::of($year)->isBooked())->toBeTrue();
    expect(ClosingChecklist::isComplete(ClosingChecklist::for($company, $year)))->toBeTrue();

    $report = app(SaveAnnualReport::class)($owner, $year, [
        'business_description' => 'Syntetiskt bolag för bokslutstest.', 'dividend' => '10 000', 'average_employees' => '0',
        'signing_place' => 'Teststad', 'signing_date' => '2027-03-01', 'signatories' => 'WT Testledamot, Styrelseledamot',
        'adoption_date' => '2027-05-31', 'certifier_name' => 'WT Testledamot', 'certifier_role' => 'Styrelseledamot',
    ]);
    $data = AnnualReportDocument::data($company, $year, $report);
    expect(collect($data['income'])->pluck('amount', 'key')->all())->toMatchArray([
        'net_sales' => 10_000_000, 'other_external' => -2_550_000, 'depreciation' => -300_000, 'operating_result' => 7_150_000, 'year_result' => 5_677_100,
    ])->and($data['balance'])->toMatchArray(['assets' => 9_900_000, 'equity_liabilities' => 9_900_000, 'equity' => 8_177_100])
        ->and($data['disposition'])->toBe(['free' => 5_677_100, 'dividend' => 1_000_000, 'carried' => 4_677_100])
        ->and($data['fixedAssets'][0]['book_value'])->toBe(3_300_000);
    $this->get(route('accounting.annualReport.show', $year))->assertOk()->assertSee('Inventarier, verktyg och installationer')->assertSee('WT Testledamot');

    expect($closing->close($owner, $year)->status)->toBe(FiscalYearStatus::Closed)
        ->and(fn () => Bookkeeping::post($owner, $company, 100, 1930, 3001, '2026-12-31'))->toThrow(ValidationException::class);
    $next = FiscalYear::query()->whereDate('start_date', '2027-01-01')->firstOrFail();
    $opening = OpeningBalance::query()->where('fiscal_year_id', $next->id)->with('account')->get()
        ->mapWithKeys(fn (OpeningBalance $balance): array => [$balance->account->number => $balance->amount_ore->ore])->all();
    expect($opening)->toMatchArray([
        1930 => 5_700_000, 1220 => 3_600_000, 1229 => -300_000, 1790 => 900_000,
        2081 => -2_500_000, 2099 => -5_677_100, 2512 => -1_472_900, 2990 => -250_000,
    ])->and($opening)->toHaveCount(8)->and(array_sum($opening))->toBe(0);

    // Check exactly-coded fields and the actual downloaded file against the same fixture.
    $ink2 = Ink2::for($company, $year, null);
    expect($ink2->period())->toBe('2026P4')
        ->and($ink2->ink2r())->toMatchArray([7410 => 100_000, 7513 => 25_500, 7515 => 3_000, 7528 => 14_729, 7450 => 56_771, 7215 => 33_000, 7263 => 9_000, 7281 => 57_000, 7301 => 25_000, 7302 => 56_771, 7368 => 14_729, 7370 => 2_500])
        ->and($ink2->ink2())->toMatchArray([7104 => 71_500]);
    $sru = Bookkeeping::unzipSru(app(IncomeTaxReturns::class)->sruZip($owner, $year));
    expect($sru['BLANKETTER.SRU'])->toContain('#BLANKETT INK2-2026P4', '#UPPGIFT 7104 71500', '#UPPGIFT 7450 56771')
        ->and(fn () => app(IncomeTaxReturns::class)->sruZip($owner, $next))->toThrow(ValidationException::class);

    $disposition = $closing->dispose($owner, $year, '2027-05-31', '10 000');
    $voucher = Voucher::query()->with('rows.account')->findOrFail($disposition->voucher_id);
    $dispositionRows = $voucher->rows->mapWithKeys(fn ($row) => [$row->account->number => $row->debit_ore->ore - $row->credit_ore->ore])->all();
    expect($dispositionRows)->toMatchArray([2099 => 5_677_100, 2098 => -4_677_100, 2898 => -1_000_000])
        ->and($dispositionRows)->toHaveCount(3);
    $certificate = AnnualReportDocument::data($company, $year, $report->fresh())['certificate'];
    expect($certificate)->toMatchArray(['date' => '2027-05-31', 'name' => 'WT Testledamot', 'role' => 'Styrelseledamot'])
        ->and($certificate['decision'])->toContain('dela ut', 'balansera');

    // Reversal of December electricity, payment of the invoice, and remaining insurance release.
    expect($accruals->run($owner, $company, '2027-01'))->toHaveCount(2);
    Bookkeeping::post($owner, $company, 250_000, 5010, 1930, '2027-01-15');
    $accruals->run($owner, $company, '2027-09');
    $assets->depreciate($owner, $company, '2027-12');
    expect($insurance->fresh()->load('postings')->isDone())->toBeTrue()
        ->and($electricity->fresh()->load('postings')->isDone())->toBeTrue()
        ->and($machine->fresh()->bookValueOre())->toBe(2_100_000)
        ->and($assets->depreciate($owner, $company, '2027-12'))->toBeNull()
        ->and($accruals->run($owner, $company, '2027-12'))->toBe([]);

    Bookkeeping::post($owner, $company, 8_000_000, 1930, 3001, '2027-06-01');
    Bookkeeping::post($owner, $company, 1_500_000, 5010, 1930, '2027-07-01');
    // 80,000 - 15,000 - 9,000 insurance - 12,000 depreciation = 44,000.
    expect(AnnualAccounts::for($next)->yearResult())->toBe(4_400_000);
    app(BankReconciliations::class)->save($owner, $company, $bank, '2027-12-31', '119 500', [], null);
    foreach (array_keys(ClosingChecklist::MANUAL) as $key) {
        $closing->check($owner, $next, $key, true);
    }
    $closing->bookTax($owner, $next, '9 064');
    expect($closing->bookResult($owner, $next)->amount_ore->ore)->toBe(3_493_600)
        ->and(ClosingChecklist::isComplete(ClosingChecklist::for($company, $next)))->toBeTrue();

    $second = app(SaveAnnualReport::class)($owner, $next, [
        'business_description' => 'Andra året för syntetiskt bolag.', 'dividend' => '0', 'average_employees' => '0',
        'signing_place' => 'Teststad', 'signing_date' => '2028-03-01', 'signatories' => 'WT Testledamot, Styrelseledamot',
    ]);
    $data = AnnualReportDocument::data($company, $next, $second);
    $result = collect($data['income'])->firstWhere('key', 'year_result');
    expect($result)->toMatchArray(['amount' => 3_493_600, 'previous' => 5_677_100])
        ->and($data['balance'])->toMatchArray(['assets' => 14_050_000, 'equity_liabilities' => 14_050_000, 'assets_previous' => 9_900_000, 'equity' => 10_670_700])
        ->and($data['disposition']['free'])->toBe(8_170_700)
        ->and(array_column($data['multiYear'], 'net_sales'))->toBe([8_000_000, 10_000_000])
        ->and($data['fixedAssets'][0]['depreciation'])->toMatchArray(['opening' => 300_000, 'charge' => 1_200_000, 'closing' => 1_500_000])
        ->and($data['fixedAssets'][0]['book_value'])->toBe(2_100_000);
    // Export the second year, after the opening capital and profit disposition are known.
    $xhtml = K2AnnualReportIxbrl::render($company, $next, $second);
    $doc = new DOMDocument;
    expect($doc->loadXML($xhtml, LIBXML_NONET))->toBeTrue();
    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('ix', 'http://www.xbrl.org/2013/inlineXBRL');
    $xpath->registerNamespace('xbrli', 'http://www.xbrl.org/2003/instance');
    $assetFacts = [];

    foreach ($xpath->query('//ix:nonFraction[@name="se-gen-base:InventarierVerktygInstallationer"]') ?: [] as $fact) {
        /** @var DOMElement $fact */
        $contextId = $fact->getAttribute('contextRef');
        $instant = $xpath->evaluate('string(//xbrli:context[@id="'.$contextId.'"]/xbrli:period/xbrli:instant)');
        $assetFacts[$instant][] = (int) str_replace([' ', "\u{a0}"], '', trim($fact->textContent));
    }

    expect(array_unique($assetFacts['2027-12-31']))->toBe([21_000])
        ->and(array_unique($assetFacts['2026-12-31']))->toBe([33_000]);

    $pdf = $this->get(route('accounting.annualReport.pdf', $next))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with((string) $pdf->getContent(), '%PDF'))->toBeTrue()
        ->and($closing->close($owner, $next)->status)->toBe(FiscalYearStatus::Closed);

    // Bookkeepers can read reports but cannot close a year. Approvers cannot read annual reports.
    $bookkeeper = Bookkeeping::member($company, 'bookkeeper');
    $this->actingAs($bookkeeper);
    $this->get(route('accounting.annualReport.show', $next))->assertOk();
    expect(fn () => $closing->close($bookkeeper, $next))->toThrow(AuthorizationException::class);
    $this->actingAs(Bookkeeping::member($company, 'approver'));
    $this->get(route('accounting.annualReport.pdf', $next))->assertForbidden();
    [$otherOwner, $other] = Bookkeeping::company();
    CurrentCompany::set($other);
    $this->actingAs($otherOwner);
    $this->get(route('accounting.annualReport.show', $next))->assertNotFound();
});
