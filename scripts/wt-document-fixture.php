<?php

declare(strict_types=1);

use App\Actions\Invoicing\CreditInvoice;
use App\Actions\Invoicing\IssueInvoice;
use App\Actions\Invoicing\ProgressSalesDocument;
use App\Actions\Invoicing\SaveCustomer;
use App\Actions\Invoicing\SaveDraftInvoice;
use App\Actions\Invoicing\SaveSalesDocument;
use App\Actions\Invoicing\SendReminder;
use App\Domain\Invoicing\InvoicePdf;
use App\Domain\Invoicing\IssuedInvoicePdf;
use App\Domain\Invoicing\SalesDocumentPdf;
use App\Mail\InvoiceMail;
use App\Mail\ReminderMail;
use App\Mail\SalesDocumentMail;
use App\Models\Customer;
use App\Models\FiscalYear;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Branding\Brand;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

// This script never runs on a shared or production database.
if (getenv('GITHUB_ACTIONS') !== 'true'
    || getenv('APP_ENV') !== 'local'
    || getenv('APP_URL') !== 'http://127.0.0.1:8124'
    || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_PORT') !== '5432'
    || getenv('DB_DATABASE') !== 'nonox_demo_wt_documents') {
    throw new RuntimeException('Runner-local database required.');
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($app->environment('local') === false
    || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.url')
    || config('database.connections.pgsql.host') !== '127.0.0.1'
    || (string) config('database.connections.pgsql.port') !== '5432'
    || config('database.connections.pgsql.database') !== 'nonox_demo_wt_documents'
    || config('app.brand_name') !== 'WT Redovisning'
    || config('mail.default') !== 'log') {
    throw new RuntimeException('Unexpected effective configuration.');
}

function documentCheck(bool $condition, string $message): void
{
    if ($condition === false) {
        throw new RuntimeException($message);
    }
}

Mail::fake();
Http::preventStrayRequests();
$user = User::query()->where('email', 'demo@example.com')->sole();
$company = $user->currentCompany();
documentCheck($company !== null && $company->org_number === DemoCompanySeeder::DEMO_ORG_NUMBER && $company->name === 'Demo AB', 'Unexpected company.');
Auth::setUser($user);

$directory = __DIR__.'/../wt-documents-preview';
if (is_dir($directory) === false) {
    mkdir($directory);
}

$manifest = CurrentCompany::run($company, function () use ($user, $company, $directory): array {
    documentCheck(Invoice::query()->count() === 0 && Customer::query()->count() === 0 && SalesDocument::query()->count() === 0 && Voucher::query()->count() === 0, 'Expected empty demo ledger and customer register.');
    $company->forceFill(['bankgiro' => '0000-0000', 'email' => 'seller@example.test', 'vat_number' => 'SE559999999101'])->save();
    $date = FiscalYear::query()->sole()->start_date->addDays(20);
    $today = $date->addDays(30);
    CarbonImmutable::setTestNow($today);
    Carbon::setTestNow($today);

    $customer = app(SaveCustomer::class)($user, $company, [
        'name' => 'WT Testkund AB', 'email' => 'kund@example.test',
        'address_line1' => 'Testgatan 2', 'postal_code' => '111 22', 'city' => 'Stockholm',
        'payment_terms_days' => 10,
    ]);
    $rows = [
        ['description' => 'WT-KORT-001 Konsulttjänst', 'quantity' => '2', 'price' => '400', 'vat_rate' => 2500],
        ['description' => 'WT-KORT-002 Tjänst', 'quantity' => '1', 'price' => '200', 'vat_rate' => 1200],
    ];
    $invoiceInput = ['customer_id' => $customer->id, 'invoice_date' => $date->toDateString(), 'due_date' => $date->addDays(10)->toDateString(), 'rows' => $rows];
    $invoice = app(IssueInvoice::class)($user, app(SaveDraftInvoice::class)($user, $company, $invoiceInput))->fresh();
    documentCheck($invoice->net_ore->ore === 100000 && $invoice->vat_ore->ore === 22400 && $invoice->total_ore->ore === 122400, 'Incorrect invoice totals.');
    $original = IssuedInvoicePdf::get($invoice);
    documentCheck($original['stored'] && str_starts_with($original['bytes'], '%PDF-'), 'Issued invoice PDF is not stored.');
    documentCheck(str_contains(InvoicePdf::html($invoice), '#163B68'), 'Missing WT default invoice accent.');
    file_put_contents($directory.'/faktura.pdf', $original['bytes']);

    $creditDraft = app(CreditInvoice::class)($user, $invoice);
    $creditDraft = app(SaveDraftInvoice::class)($user, $company, [
        'customer_id' => $customer->id, 'invoice_date' => $today->toDateString(), 'due_date' => $today->toDateString(),
        'rows' => [['description' => 'WT-KREDIT-001 Konsulttjänst', 'quantity' => '1', 'price' => '400', 'vat_rate' => 2500]],
    ], $creditDraft);
    $credit = app(IssueInvoice::class)($user, $creditDraft)->fresh();
    $invoice->refresh();
    documentCheck($credit->total_ore->ore === -50_000 && $invoice->remaining()->ore === 72400, 'Incorrect partial credit or remaining amount.');
    $creditPdf = IssuedInvoicePdf::get($credit);
    documentCheck($creditPdf['stored'], 'Credit invoice PDF is not stored.');
    file_put_contents($directory.'/kreditfaktura.pdf', $creditPdf['bytes']);
    $reminder = app(SendReminder::class)($user, $invoice, 'kund@example.test');
    documentCheck($reminder->remaining_ore->ore === 72400 && $reminder->pay_by->toDateString() === $today->addDays(10)->toDateString(), 'Incorrect reminder amount or deadline.');
    $reminderMail = new ReminderMail($invoice, $reminder, $company);
    $invoiceMail = new InvoiceMail($invoice, $company);
    documentCheck($reminderMail->attachments()[0]->as === InvoicePdf::filename($invoice) && $invoiceMail->attachments()[0]->as === InvoicePdf::filename($invoice), 'Wrong invoice attachment.');
    if ($company->isTestCompany() === false) {
        Mail::assertSent(ReminderMail::class, fn (ReminderMail $mail): bool => $mail->hasTo('kund@example.test'));
    }
    $reminderMail->assertHasAttachedData($original['bytes'], InvoicePdf::filename($invoice), ['mime' => 'application/pdf']);
    $invoiceMail->assertHasAttachedData($original['bytes'], InvoicePdf::filename($invoice), ['mime' => 'application/pdf']);
    file_put_contents($directory.'/paminnelse.html', $reminderMail->render());
    file_put_contents($directory.'/faktura.html', $invoiceMail->render());

    $quote = app(SaveSalesDocument::class)($user, $company, SalesDocument::QUOTE, [
        'customer_id' => $customer->id, 'document_date' => $date->toDateString(), 'until_date' => $date->addDays(30)->toDateString(), 'rows' => $rows,
    ]);
    $order = app(ProgressSalesDocument::class)->toOrder($user, $quote);
    documentCheck($quote->total_ore->ore === 122400 && $order->total_ore->ore === 122400 && $order->from_quote_id === $quote->id, 'Incorrect quote/order progression.');
    file_put_contents($directory.'/offert.pdf', SalesDocumentPdf::render($quote));
    file_put_contents($directory.'/orderbekraftelse.pdf', SalesDocumentPdf::render($order));
    file_put_contents($directory.'/offert.html', (new SalesDocumentMail($quote, $company))->render());
    file_put_contents($directory.'/orderbekraftelse.html', (new SalesDocumentMail($order, $company))->render());
    documentCheck(Brand::forCustomerDocument($company)->color === '#163B68', 'Default sales document accent missing.');
    config(['app.brand_name' => 'NONOX']);
    documentCheck(Brand::forCustomerDocument($company)->color === Brand::DEFAULT_COLOR, 'Other installations changed.');
    config(['app.brand_name' => 'WT Redovisning']);

    $longRows = array_map(fn (int $number): array => [
        'description' => sprintf('WT-LANG-%03d Testtjänst', $number), 'quantity' => '1', 'price' => '20', 'vat_rate' => 2500,
    ], range(1, 50));
    $long = app(IssueInvoice::class)($user, app(SaveDraftInvoice::class)($user, $company, [...$invoiceInput, 'rows' => $longRows]))->fresh();
    documentCheck($long->total_ore->ore === 125000, 'Incorrect long invoice total.');
    file_put_contents($directory.'/lang-faktura.pdf', IssuedInvoicePdf::bytes($long));

    // The issuing seller owns its identity; past invoices must remain byte-identical.
    $company->forceFill(['brand_color' => '#275C45', 'brand_accent_color' => '#275C45', 'address_line1' => 'Tillfällig testadress 9'])->save();
    $after = IssuedInvoicePdf::get($invoice->fresh());
    documentCheck($after['stored'] && hash_equals($original['bytes'], $after['bytes']), 'Issued invoice changed after company branding and address edit.');
    $custom = app(SaveDraftInvoice::class)($user, $company, [...$invoiceInput, 'invoice_date' => $today->toDateString(), 'due_date' => $today->addDays(10)->toDateString()]);
    documentCheck(str_contains(InvoicePdf::html($custom), '#275C45'), 'Seller colour was overridden.');
    file_put_contents($directory.'/egen-profil.pdf', InvoicePdf::render($custom));
    documentCheck(Brand::forCustomerDocument($company)->color === '#275C45', 'Seller document colour was overridden.');
    $customMail = (new InvoiceMail($custom, $company))->render();
    documentCheck(str_contains($customMail, '#275C45'), 'Seller mail colour was overridden.');
    // A reminder after the edit must still attach the original bytes.
    (new ReminderMail($invoice->fresh(), $reminder, $company))->assertHasAttachedData($original['bytes'], InvoicePdf::filename($invoice), ['mime' => 'application/pdf']);

    return [
        'invoice_number' => $invoice->number,
        'ocr' => $invoice->ocr,
        'due_date' => $invoice->due_date->toDateString(),
        'reminder_pay_by' => $reminder->pay_by->toDateString(),
        'invoice_sha256' => hash('sha256', $original['bytes']),
        'invoice_unchanged' => true,
        'invoice_total_ore' => 122400,
        'credit_total_ore' => -50_000,
        'reminder_total_ore' => 72400,
        'long_rows' => 50,
    ];
});

file_put_contents($directory.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
