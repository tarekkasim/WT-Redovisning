<?php

declare(strict_types=1);

use App\Actions\Invoicing\IssueInvoice;
use App\Actions\Invoicing\SaveCustomer;
use App\Actions\Invoicing\SaveDraftInvoice;
use App\Domain\Invoicing\InvoicePdf;
use App\Domain\Invoicing\IssuedInvoicePdf;
use App\Mail\InvoiceMail;
use App\Mail\LoginCodeMail;
use App\Models\InvoiceDocument;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Database\Factories\CompanyFactory;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Bookkeeping;

it('uses the approved PNG mark in WT login email without changing one-time-code content', function () {
    config([
        'app.brand_name' => 'WT Redovisning',
        'app.name' => 'WT Redovisning',
        'app.url' => 'https://wt.example.test',
        'mail.markdown.theme' => 'wt',
    ]);

    $mail = new LoginCodeMail('12345678');
    $html = $mail->render();

    expect($mail->envelope()->subject)->toBe('Din inloggningskod')
        ->and($html)->toContain('12345678')
        ->toContain('wt-redovisning-mail.png')
        ->toContain('WT Redovisning')
        ->not->toContain('nonox-mail.png')
        ->and(getimagesize(public_path('brand/wt-redovisning-mail.png'))[2] ?? null)->toBe(IMAGETYPE_PNG);
});

it('preserves the default upstream mail mark', function () {
    config(['app.brand_name' => 'NONOX', 'app.name' => 'NONOX Ekonomisystem', 'mail.markdown.theme' => 'default']);

    expect((new LoginCodeMail('12345678'))->render())->toContain('nonox-mail.png')
        ->not->toContain('wt-redovisning-mail.png');
});

it('uses WT invoice styling only as a fallback and keeps the seller identity and amount', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-02 10:00:00'));
    [$owner, $company] = Bookkeeping::company();
    $company->forceFill([
        'name' => 'Syntetisk Säljare AB',
        'legal_name' => 'Syntetisk Säljare AB',
        'brand_color' => null,
        'brand_accent_color' => null,
        'logo_path' => null,
    ])->save();
    CurrentCompany::set($company);
    $this->actingAs($owner);

    $customer = app(SaveCustomer::class)($owner, $company, [
        'name' => 'Syntetisk Kund AB',
        'org_number' => CompanyFactory::organisationNumber()->formatted(),
        'payment_terms_days' => 30,
        'address_line1' => 'Testgatan 1',
        'postal_code' => '123 45',
        'city' => 'Teststad',
    ]);
    $invoice = app(SaveDraftInvoice::class)($owner, $company, [
        'customer_id' => $customer->id,
        'invoice_date' => '2026-03-02',
        'rows' => [['description' => 'Testtjänst', 'quantity' => '1', 'price' => '1 000', 'vat_rate' => 2500]],
    ]);

    config(['app.brand_name' => 'WT Redovisning']);
    $html = InvoicePdf::html($invoice);

    expect($invoice->total_ore->ore)->toBe(125_000)
        ->and($html)->toContain('#163B68', 'Syntetisk Säljare AB', 'Syntetisk Kund AB', 'Testtjänst')
        ->not->toContain('WT Redovisning')
        ->and(InvoicePdf::render($invoice))->toStartWith('%PDF-');

    // The customer's invoice email retains the company's name as issuer.
    expect((new InvoiceMail($invoice, $company))->render())->toContain('Syntetisk Säljare AB')
        ->not->toContain('WT Redovisning');

    $company->forceFill(['brand_color' => '#245E45'])->save();
    expect(InvoicePdf::html($invoice))->toContain('#245E45')->not->toContain('#163B68');

    $company->forceFill(['brand_color' => null])->save();
    config(['app.brand_name' => 'NONOX']);
    expect(InvoicePdf::html($invoice))->toContain('#15171C')->not->toContain('#163B68');

    // Changing the installation brand must not rewrite a previously issued document.
    Storage::fake(InvoiceDocument::DISK);
    $issued = app(IssueInvoice::class)($owner, $invoice);
    $document = IssuedInvoicePdf::store($issued);
    $original = IssuedInvoicePdf::bytes($issued);

    expect($document)->not->toBeNull()
        ->and($original)->toStartWith('%PDF-');

    config(['app.brand_name' => 'WT Redovisning']);
    expect(IssuedInvoicePdf::bytes($issued))->toBe($original)
        ->and(IssuedInvoicePdf::isStored($issued))->toBeTrue();
});
