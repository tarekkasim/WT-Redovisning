<?php

declare(strict_types=1);

use App\Domain\Accounting\AccountType;
use App\Domain\Accounting\LedgerVerifier;
use App\Domain\Accounting\Reports\LedgerQuery;
use App\Domain\Accounting\Reports\LedgerReports;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Tests\Support\Bookkeeping;

/*
 * WT-QA-001: independent integer-öre control figures for a synthetic company.
 * Tests the ledger and reports, not the invoicing, payment or tax APIs.
 * Uses the suite's isolated test database and rollback transactions.
 */
it('reconciles all posted entries and reports against the WT-QA-001 control figures', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 10:00:00'));
    [$owner, $company] = Bookkeeping::company();
    CurrentCompany::set($company);
    $this->actingAs($owner);

    $year = FiscalYear::query()->whereDate('start_date', '2026-01-01')->sole();

    $accounts = [
        1510 => 'Kundfordringar',
        1930 => 'Bank',
        2081 => 'Aktiekapital',
        2440 => 'Leverantörsskulder',
        2611 => 'Utgående moms',
        2641 => 'Ingående moms',
        2650 => 'Redovisningskonto för moms',
        3001 => 'Försäljning',
        4000 => 'Inköp',
    ];

    foreach ($accounts as $number => $name) {
        Account::query()->firstOrCreate(['number' => $number], [
            'name' => $name,
            'type' => AccountType::forNumber($number),
            'is_active' => true,
        ]);
    }

    $entries = [
        'A' => ['2026-03-01', [1930 => 2_500_000, 2081 => -2_500_000]],
        'B' => ['2026-03-02', [1510 => 125_000, 3001 => -100_000, 2611 => -25_000]],
        'C' => ['2026-03-03', [1930 => 125_000, 1510 => -125_000]],
        'D' => ['2026-03-04', [4000 => 50_000, 2641 => 12_500, 2440 => -62_500]],
        'E' => ['2026-03-05', [2440 => 62_500, 1930 => -62_500]],
        'M' => ['2026-03-31', [2611 => 25_000, 2641 => -12_500, 2650 => -12_500]],
    ];

    foreach ($entries as $series => [$date, $rows]) {
        $voucher = Bookkeeping::postRows($owner, $company, $date, $rows, $series);
        expect($voucher->reference())->toBe($series.'1');
    }

    $reports = app(LedgerReports::class);
    $query = LedgerQuery::forYear($year);
    $trial = $reports->trialBalance($query);
    $closing = collect($trial['rows'])->keyBy('number')->pluck('closing', 'number');
    $expected = [
        1510 => 0,
        1930 => 2_562_500,
        2081 => -2_500_000,
        2440 => 0,
        2611 => 0,
        2641 => 0,
        2650 => -12_500,
        3001 => -100_000,
        4000 => 50_000,
    ];

    foreach ($expected as $number => $amount) {
        expect($closing->get($number))->toBe($amount, "Closing balance of account {$number}");
    }

    $income = $reports->incomeStatement($query);
    $sheet = $reports->balanceSheet($query);

    expect($trial['totals']['closing'])->toBe(0)
        ->and($trial['totals']['debit'])->toBe(2_900_000)
        ->and($trial['totals']['credit'])->toBe(2_900_000)
        ->and($income['result'])->toBe(50_000)
        ->and($sheet['sides']['assets']['closing'])->toBe(2_562_500)
        ->and($sheet['sides']['equity']['closing'])->toBe(2_562_500)
        ->and($sheet['unbooked_result']['closing'])->toBe(50_000)
        ->and(app(LedgerVerifier::class)->verify($company)['ok'])->toBeTrue();
});
