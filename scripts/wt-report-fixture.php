<?php

declare(strict_types=1);

use App\Actions\Accounting\PostVoucher;
use App\Actions\Accounting\SaveDraftVoucher;
use App\Domain\Vat\VatPeriods;
use App\Models\FiscalYear;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Tenancy\CurrentCompany;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Refuse to run outside the isolated GitHub Actions smoke environment,
// even if an environment file points at a different database.
if (getenv('GITHUB_ACTIONS') !== 'true'
    || getenv('APP_ENV') !== 'local'
    || getenv('APP_URL') !== 'http://127.0.0.1:8123'
    || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_PORT') !== '5432'
    || getenv('DB_DATABASE') !== 'nonox_demo_wt_web') {
    throw new RuntimeException('Runner-local database required.');
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local')
    || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.url')
    || config('database.connections.pgsql.host') !== '127.0.0.1'
    || (string) config('database.connections.pgsql.port') !== '5432'
    || config('database.connections.pgsql.database') !== 'nonox_demo_wt_web') {
    throw new RuntimeException('Unexpected effective database configuration.');
}

$user = User::query()->where('email', 'demo@example.com')->sole();
$company = $user->currentCompany();

if ($company === null || $company->org_number !== DemoCompanySeeder::DEMO_ORG_NUMBER || $company->name !== 'Demo AB') {
    throw new RuntimeException('Unexpected company; refusing to seed.');
}

$long = ($argv[1] ?? '') === '--long';
$fixture = CurrentCompany::run($company, function () use ($user, $company, $long): array {
    if (Voucher::query()->count() !== ($long ? 2 : 0)) {
        throw new RuntimeException('Unexpected demo ledger size.');
    }

    $year = FiscalYear::query()->sole();
    $date = $year->start_date->toDateString();

    // Two manual postings via the same validated actions as the user interface.
    // Sale: 1 000 + 250 VAT. Purchase: 200 + 50 VAT.
    $postings = $long ? array_map(fn (int $number): array => [
        sprintf('WT-LANG-%03d', $number), [1930 => 12_500, 3001 => -10_000, 2611 => -2_500],
    ], range(1, 60)) : [
        ['WT rapporttest försäljning', [1930 => 125_000, 3001 => -100_000, 2611 => -25_000]],
        ['WT rapporttest inköp', [5460 => 20_000, 2641 => 5_000, 1930 => -25_000]],
    ];
    DB::transaction(function () use ($user, $company, $date, $postings): void {
        foreach ($postings as [$description, $rows]) {
            $draft = app(SaveDraftVoucher::class)($user, $company, [
                'voucher_date' => $date,
                'description' => $description,
                'series' => 'A',
                'rows' => collect($rows)->map(fn (int $amount, int $account): array => [
                    'account' => $account,
                    'debit_ore' => max($amount, 0),
                    'credit_ore' => max(-$amount, 0),
                ])->values()->all(),
            ]);
            app(PostVoucher::class)($user, $draft);
        }
    });

    if ($long && Voucher::query()->count() !== 62) {
        throw new RuntimeException('Expected 62 posted demo vouchers.');
    }

    return [
        'yearId' => $year->id,
        'date' => $date,
        'vatPeriod' => VatPeriods::of($year, $company->vat_period)[0]['start']->toDateString(),
    ];
});

file_put_contents(__DIR__.'/../wt-report-fixture.json', json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL);
