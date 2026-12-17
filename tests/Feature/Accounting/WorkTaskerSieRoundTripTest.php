<?php

declare(strict_types=1);

use App\Actions\Accounting\AnalyseSieFile;
use App\Actions\Accounting\ConfirmSieImport;
use App\Actions\Accounting\ExportSie;
use App\Domain\Accounting\LedgerVerifier;
use App\Domain\Accounting\Reports\LedgerQuery;
use App\Domain\Accounting\Reports\LedgerReports;
use App\Domain\Accounting\SieImport\SieImportStatus;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\OpeningBalance;
use App\Models\Voucher;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Database\Factories\CompanyFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Bookkeeping;

/*
 * WT-QA-002: a two-year synthetic migration, with one-öre amounts and
 * independent control figures. Uses only the disposable transactional test DB.
 */
it('preserves two years of bookkeeping and refuses duplicate or wrong-company SIE files', function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-10-29 10:00:00'));

    [$sourceOwner, $source] = Bookkeeping::company();
    CurrentCompany::set($source);
    $this->actingAs($sourceOwner);
    $number = $source->org_number;

    $previous = FiscalYear::create(['start_date' => '2025-01-01', 'end_date' => '2025-12-31']);
    $current = FiscalYear::query()->whereDate('start_date', '2026-01-01')->sole();

    Bookkeeping::post($sourceOwner, $source, 2_500_000, 1930, 2081, '2025-02-01');
    Bookkeeping::post($sourceOwner, $source, 10_001, 6110, 1930, '2025-05-01');

    foreach ([1930 => 2_489_999, 2081 => -2_500_000, 2099 => 10_001] as $account => $amount) {
        OpeningBalance::create([
            'fiscal_year_id' => $current->id,
            'account_id' => Account::query()->where('number', $account)->sole()->id,
            'amount_ore' => $amount,
        ]);
    }

    Bookkeeping::postRows($sourceOwner, $source, '2026-03-01', [1930 => 125_001, 3001 => -100_001, 2611 => -25_000]);
    Bookkeeping::postRows($sourceOwner, $source, '2026-03-02', [6110 => 50_000, 2641 => 12_500, 1930 => -62_500]);

    $reports = app(LedgerReports::class);
    $files = [];
    $original = [];
    foreach ([2025 => $previous, 2026 => $current] as $label => $year) {
        $query = LedgerQuery::forYear($year);
        $original[$label] = $reports->trialBalance($query);
        $stream = fopen('php://memory', 'w+b');
        app(ExportSie::class)($sourceOwner, $year, $stream);
        rewind($stream);
        $files[$label] = (string) stream_get_contents($stream);
        fclose($stream);

        expect($files[$label])->toContain('#FORMAT PC8', '#SIETYP 4', '#KSUMMA')
            ->and($original[$label]['totals']['closing'])->toBe(0);
    }

    $sourceHashes = Voucher::query()->orderBy('id')->pluck('hash', 'id')->all();
    expect($sourceHashes)->toHaveCount(4);

    [$targetOwner, $target] = Bookkeeping::company();
    CurrentCompany::set($target);
    $this->actingAs($targetOwner);

    $analyse = fn (string $contents) => app(AnalyseSieFile::class)($targetOwner, $target, UploadedFile::fake()->createWithContent('wt-qa-002.se', $contents));

    $wrongCompany = $analyse($files[2025]);
    expect($wrongCompany->canBeConfirmed())->toBeFalse()
        ->and(implode(' ', $wrongCompany->blockers()))->toContain('Ladda upp filen i rätt företag')
        ->and(fn () => app(ConfirmSieImport::class)($targetOwner, $wrongCompany))->toThrow(AuthorizationException::class)
        ->and(Voucher::query()->count())->toBe(0);

    // Keep distinct synthetic database companies, then simulate migration of
    // the same business number. The source ledger is not modified.
    $source->forceFill(['org_number' => CompanyFactory::organisationNumber()->formatted()])->save();
    $target->forceFill(['org_number' => $number])->save();

    foreach ([2025, 2026] as $label) {
        $countBefore = Voucher::query()->count();
        $import = $analyse($files[$label]);

        expect($import->canBeConfirmed())->toBeTrue()
            ->and($import->blockers())->toBe([])
            ->and(Voucher::query()->count())->toBe($countBefore);

        app(ConfirmSieImport::class)($targetOwner, $import);
        $import = $import->fresh();

        expect($import->status)->toBe(SieImportStatus::Completed)
            ->and($import->result)->toMatchArray([
                'ok' => true,
                'vouchers_in_file' => 2,
                'vouchers_imported' => 2,
                'checked_closing' => true,
                'checked_results' => true,
                'differences' => [],
            ]);

        $year = FiscalYear::query()->whereDate('start_date', "{$label}-01-01")->sole();
        $query = LedgerQuery::forYear($year);
        $trial = $reports->trialBalance($query);
        $income = $reports->incomeStatement($query);
        $sheet = $reports->balanceSheet($query);

        expect(collect($trial['rows'])->pluck('closing', 'number')->all())->toBe(collect($original[$label]['rows'])->pluck('closing', 'number')->all())
            ->and($trial['totals'])->toBe($original[$label]['totals'])
            ->and($trial['totals']['closing'])->toBe(0)
            ->and($income['result'])->toBe($label === 2025 ? -10_001 : 50_001)
            ->and($sheet['sides']['assets']['closing'])->toBe($label === 2025 ? 2_489_999 : 2_552_500)
            ->and($sheet['sides']['equity']['closing'])->toBe($sheet['sides']['assets']['closing']);
    }

    $duplicate = $analyse($files[2026]);
    expect($duplicate->canBeConfirmed())->toBeFalse()
        ->and($duplicate->blockers())->toContain('Den här filen är redan inläst.')
        ->and(fn () => app(ConfirmSieImport::class)($targetOwner, $duplicate))->toThrow(AuthorizationException::class)
        ->and(Voucher::query()->count())->toBe(4)
        ->and(app(LedgerVerifier::class)->verify($target))->toMatchArray(['ok' => true, 'vouchers' => 4]);

    CurrentCompany::set(null);
    expect($reports->trialBalance(LedgerQuery::forYear($year))['rows'])->toBe([]);

    CurrentCompany::set($source);
    $this->actingAs($sourceOwner);

    expect(Voucher::query()->orderBy('id')->pluck('hash', 'id')->all())->toBe($sourceHashes)
        ->and($reports->trialBalance(LedgerQuery::forYear($previous)))->toBe($original[2025])
        ->and($reports->trialBalance(LedgerQuery::forYear($current)))->toBe($original[2026])
        ->and(app(LedgerVerifier::class)->verify($source))->toMatchArray(['ok' => true, 'vouchers' => 4]);
});
