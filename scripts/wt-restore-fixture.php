<?php

declare(strict_types=1);

use App\Actions\Accounting\AttachToVoucher;
use App\Actions\Accounting\InitialiseBookkeeping;
use App\Actions\Accounting\PostVoucher;
use App\Models\Company;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Files\EncryptedAdapter;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Tests\Support\Bookkeeping;

// This fixture must never run in a deployed application.
$runnerTemp = getenv('RUNNER_TEMP');
$socket = $runnerTemp.'/wt-restore/source-socket';

if (getenv('GITHUB_ACTIONS') !== 'true'
    || getenv('APP_ENV') !== 'local'
    || $runnerTemp === false
    || getenv('DB_HOST') !== $socket
    || getenv('DB_PORT') !== '55432'
    || getenv('DB_DATABASE') !== 'nonox_test_wt_restore') {
    throw new RuntimeException('An isolated GitHub Actions source database is required.');
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local')
    || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.url')
    || config('database.connections.pgsql.host') !== $socket
    || (string) config('database.connections.pgsql.port') !== '55432'
    || config('database.connections.pgsql.database') !== 'nonox_test_wt_restore'
    || config('filesystems.disks.local.driver') !== 'encrypted'
    || Company::query()->exists()) {
    throw new RuntimeException('Unexpected effective source configuration or nonempty database.');
}

$pdf = "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n";
$path = $runnerTemp.'/wt-restore/synthetic-receipt.pdf';
file_put_contents($path, $pdf);

foreach ([1, 2] as $index) {
    $user = User::factory()->withCompany()->create([
        'name' => "WT restore fixture {$index}",
        'email' => "restore-{$index}@example.invalid",
    ]);
    $company = $user->currentCompany();

    if ($company === null) {
        throw new RuntimeException('Missing synthetic company.');
    }

    app(InitialiseBookkeeping::class)($company, $user, CarbonImmutable::parse('2026-06-15'));

    CurrentCompany::run($company, function () use ($user, $company, $index, $path, $pdf): void {
        $draft = Bookkeeping::draft($user, $company, 100000 * $index);
        $attachment = app(AttachToVoucher::class)($user, $draft, new UploadedFile($path, 'synthetic-receipt.pdf', 'application/pdf', null, true));
        $raw = (string) file_get_contents(storage_path('app/private/'.$attachment->file_path));

        if (! EncryptedAdapter::isEncrypted($raw) || $attachment->sha256 !== hash('sha256', $pdf)) {
            throw new RuntimeException('Synthetic receipt was not stored encrypted with the expected checksum.');
        }

        app(PostVoucher::class)($user, $draft);
        Bookkeeping::post($user, $company, 25000 * $index, date: '2026-03-02');

        if (Voucher::query()->count() !== 2) {
            throw new RuntimeException('Unexpected voucher count in synthetic company.');
        }
    });
}

echo "Prepared two synthetic companies, four posted vouchers and two encrypted receipts.\n";
