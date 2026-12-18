<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Ai\AiModule;
use App\Modules\Connect\ConnectModule;
use App\Modules\Saas\SaasModule;
use App\Support\Accessibility\PageTitle;
use App\Support\Manual\Manual;
use Illuminate\Support\Facades\Blade;
use Tests\Support\Bookkeeping;

it('shows the instance brand in the shared application mark and page titles', function () {
    config(['app.brand_name' => 'WT Redovisning']);

    $html = Blade::render('<x-application-mark class="test-brand" />');

    expect($html)->toContain('WT Redovisning')
        ->toContain('brand/wt-redovisning.svg')
        ->toContain('test-brand')
        ->not->toContain('brand/nonox.svg')
        ->and(PageTitle::compose('Bokföring', 'Testbolag'))->toBe('Bokföring – Testbolag – WT Redovisning');
});

it('preserves the original application mark and title when not rebranded', function () {
    config(['app.brand_name' => 'NONOX']);

    expect(Blade::render('<x-application-mark />'))->toContain('brand/nonox.svg')
        ->and(PageTitle::compose('Bokföring'))->toBe('Bokföring – NONOX');
});

it('shows the opt-in brand on the actual sign-in page', function () {
    config(['app.brand_name' => 'WT Redovisning', 'app.name' => 'WT Redovisning']);

    $response = $this->get(route('login'))->assertOk()
        ->assertSee('<title>Logga in – WT Redovisning</title>', false)
        ->assertSee('brand/wt-redovisning.svg', false)
        ->assertSee('brand/wt-redovisning-light.svg', false)
        ->assertSee('brand/wt-redovisning-icon.svg', false)
        ->assertDontSee('brand/nonox-icon.svg', false)
        ->assertDontSee('app.webmanifest', false)
        ->assertDontSee('brand/nonox.svg', false)
        ->assertDontSee('AGPL-3.0')
        ->assertSee('Cookies på WT Redovisning')
        ->assertSee('https://github.com/tarekkasim/WT-Redovisning', false);

    expect($response->getContent())->toMatch('~<html[^>]+data-wt-brand[^>]*>~');
});

it('shows the installation brand above the company selector without hiding the company', function () {
    config(['app.brand_name' => 'WT Redovisning']);
    $user = User::factory()->withCompany()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSee('data-wt-brand', false)
        ->assertSee('data-wt-sidebar-brand', false)
        ->assertSee('brand/wt-redovisning-light.svg', false)
        ->assertSee('brand/wt-redovisning-icon.svg', false)
        ->assertSee('WT Redovisning')
        ->assertSee($user->currentCompany()->name);
});

it('does not apply the WT theme or extra sidebar mark by default', function () {
    config(['app.brand_name' => 'NONOX']);
    $user = User::factory()->withCompany()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertDontSee('data-wt-brand', false)
        ->assertDontSee('data-wt-sidebar-brand', false)
        ->assertSee('brand/nonox-icon.svg', false)
        ->assertDontSee('brand/wt-redovisning-icon.svg', false);
});

it('ships the approved wordmark and its light and compact icon variants as vector assets', function () {
    foreach (['wt-redovisning.svg', 'wt-redovisning-light.svg', 'wt-redovisning-icon.svg'] as $name) {
        $path = public_path('brand/'.$name);
        expect(is_file($path))->toBeTrue();
        $svg = (string) file_get_contents($path);
        expect($svg)->toContain('<svg')
            ->toContain('<path')
            ->not->toContain('<image')
            ->not->toContain('<script');
    }

    config(['app.brand_name' => 'WT Redovisning']);

    expect(Blade::render('<x-application-mark :dark="true" />'))->toContain('brand/wt-redovisning-light.svg');
});

it('shows only WT preview content and never inherits upstream sales copy', function () {
    config([
        'app.brand_name' => 'WT Redovisning',
        'app.wt_preview_landing' => true,
        'app.landing.enabled' => false,
    ]);

    $this->get(route('start'))->assertOk()
        ->assertSee('Mer ordning. Bättre överblick.')
        ->assertSee('brand/wt-redovisning.svg', false)
        ->assertSee('noindex, nofollow')
        ->assertSee(route('login'), false)
        ->assertSee('https://github.com/tarekkasim/WT-Redovisning', false)
        ->assertDontSee('995 kr')
        ->assertDontSee('stafegroup.com')
        ->assertDontSee('nonox.app')
        ->assertDontSee('NONOX')
        ->assertDontSee('AGPL-3.0')
        ->assertDontSee('app.webmanifest', false);
});

it('does not expose the upstream landing page for WT even if its flag is accidentally enabled', function () {
    config([
        'app.brand_name' => 'WT Redovisning',
        'app.wt_preview_landing' => false,
        'app.landing.enabled' => true,
    ]);
    User::factory()->create();

    $this->get(route('start'))->assertOk()
        ->assertDontSee('Mer ordning. Bättre överblick.')
        ->assertDontSee('Ditt system.')
        ->assertDontSee('995 kr');
});

it('takes a signed in WT user straight to the dashboard regardless of preview settings', function () {
    config([
        'app.brand_name' => 'WT Redovisning',
        'app.wt_preview_landing' => true,
        'app.landing.enabled' => true,
    ]);
    $user = User::factory()->withCompany()->create();

    $this->actingAs($user)->get(route('start'))->assertRedirect(route('dashboard'));
});

it('keeps the original licence footer and cookie heading on non-WT installations', function () {
    config(['app.brand_name' => 'NONOX']);

    $this->get(route('login'))->assertOk()
        ->assertSee('AGPL-3.0')
        ->assertSee('Cookies på NONOX');
});

it('does not show original operator pages even if the upstream landing flag is enabled', function () {
    config(['app.brand_name' => 'WT Redovisning', 'app.landing.enabled' => true]);

    foreach (['migrationGuide', 'waitlist', 'register', 'legal.terms', 'legal.privacy', 'legal.selfHosting', 'security', 'security.legacy', 'status', 'changelog', 'roadmap', 'industries'] as $name) {
        $this->get(route($name))->assertNotFound();
    }

    $this->get(route('cookies'))->assertOk()
        ->assertSee('Cookies på WT Redovisning')
        ->assertDontSee('Cookies på NONOX')
        ->assertDontSee('AGPL-3.0');
    $this->get(route('robots'))->assertOk()->assertContent("User-agent: *\nDisallow: /\n");
    $this->get(route('sitemap'))->assertOk()->assertDontSee('<loc>', false);
});

it('offers branded help without making the original manual public', function () {
    config(['app.brand_name' => 'WT Redovisning', 'app.landing.enabled' => true]);

    $this->get(route('wt.help'))->assertRedirect(route('login'));
    $this->get(route('guide.home'))->assertNotFound();
    $user = User::factory()->withCompany()->create();
    $this->actingAs($user)->get(route('wt.help'))->assertOk()
        ->assertSee('Hjälp med WT Redovisning')
        ->assertSee('Bokföring')
        ->assertDontSee('NONOX')
        ->assertDontSee('AGPL-3.0');
    expect(Manual::helpUrl('dashboard'))->toBe(route('wt.help'));
    $this->get(route('manual.home'))->assertNotFound();
    $this->get(route('guide.home'))->assertOk();
    $this->get(route('developers.home'))->assertNotFound();
});

it('keeps the original manual on another installation', function () {
    config(['app.brand_name' => 'NONOX', 'app.landing.enabled' => true]);
    $user = User::factory()->withCompany()->create();

    $this->actingAs($user)->get(route('wt.help'))->assertNotFound();
    expect(Manual::enabled())->toBeTrue();
});

it('shows the instance name in document guidance and preserves the original default', function () {
    $user = User::factory()->withCompany()->create();
    config(['app.brand_name' => 'WT Redovisning']);
    $this->actingAs($user)->get(route('documents.all'))->assertOk()
        ->assertSee('Företagets egna dokument och filerna i övriga delar av WT Redovisning')
        ->assertDontSee('Företagets egna dokument och filerna i övriga delar av NONOX');

    config(['app.brand_name' => 'NONOX']);
    $this->get(route('documents.all'))->assertOk()
        ->assertSee('Företagets egna dokument och filerna i övriga delar av NONOX');
});

it('renders navy headings only for WT internal reports without changing accounting values', function () {
    $user = User::factory()->withCompany()->create();
    $data = [
        'company' => $user->currentCompany(),
        'table' => (object) ['title' => 'Resultatrapport', 'subtitle' => 'Testperiod', 'header' => ['Konto', 'Belopp']],
        'rows' => [[['figure' => false, 'text' => '3000'], ['figure' => true, 'text' => '123,45']]],
    ];

    config(['app.brand_name' => 'WT Redovisning']);
    expect(view('analysis.report-pdf', $data)->render())->toContain('h1, h2 { color: #163B68; }')->toContain('123,45');

    config(['app.brand_name' => 'NONOX']);
    expect(view('analysis.report-pdf', $data)->render())->not->toContain('h1, h2 { color: #163B68; }')->toContain('123,45');
});

it('brands module names while keeping their keys stable', function () {
    config(['app.brand_name' => 'WT Redovisning']);
    $ai = new AiModule;
    $api = new ConnectModule;
    $saas = new SaasModule;

    expect($ai->name())->toBe('WT Redovisning AI')
        ->and($ai->key())->toBe('ai')
        ->and($api->name())->toBe('WT Redovisning API')
        ->and($api->key())->toBe('connect')
        ->and($saas->name())->toBe('WT Redovisning SaaS')
        ->and($saas->key())->toBe('saas');

    config(['app.brand_name' => 'NONOX']);
    expect($ai->name())->toBe('NONOX AI')
        ->and($api->name())->toBe('NONOX API')
        ->and($saas->name())->toBe('NONOX SaaS');
});

it('takes WT users to the relevant help topic with no change to the original manual', function () {
    config(['app.brand_name' => 'WT Redovisning']);
    $user = User::factory()->withCompany()->create();

    $response = $this->actingAs($user)->get(route('wt.help'))->assertOk();
    foreach ([
        'accounting.vouchers.index' => 'bokforing',
        'accounting.reports' => 'rapporter',
        'accounting.ledgers' => 'rapporter',
        'accounting.sieImports.index' => 'sie',
        'invoicing.invoices.index' => 'fakturering',
        'vat.index' => 'moms',
        'accounting.annualReport' => 'bokslut',
        'accounting.projectWip' => 'bokslut',
        'documents.all' => 'dokument',
        'payroll.index' => 'lon',
        'teams.show' => 'installningar',
    ] as $routeName => $topic) {
        expect(Manual::helpUrl($routeName))->toBe(route('wt.help').'#'.$topic);
        $response->assertSee('id="'.$topic.'"', false);
    }

    expect(Manual::helpUrl(null, 'personal'))->toBe(route('wt.help').'#min-sida')
        ->and(Manual::helpUrl('dashboard'))->toBe(route('wt.help'));

    config(['app.brand_name' => 'NONOX']);
    expect(Blade::render('<x-wt-report-print-mark />'))->not->toContain('data-wt-report-print-mark');
});

it('renders a print-only WT mark without changing the report company', function () {
    config(['app.brand_name' => 'WT Redovisning']);
    [$user, $company] = Bookkeeping::company();

    expect(Blade::render('<x-wt-report-print-mark />'))
        ->toContain('data-wt-report-print-mark', 'hidden print:block', 'brand/wt-redovisning.svg');
    $this->actingAs($user)->get(route('accounting.reports'))->assertOk()
        ->assertSee('data-wt-report-print-mark', false)
        ->assertSee('data-wt-report-print="true"', false)
        ->assertSee('data-wt-print-page', false)
        ->assertDontSee('data-guide-tips', false)
        ->assertSee($company->org_number);
    $this->get(route('vat.index'))->assertOk()
        ->assertSee('data-wt-report-print="true"', false)
        ->assertSee('data-wt-print-page', false);
    $this->get(route('dashboard'))->assertOk()
        ->assertDontSee('data-wt-report-print="true"', false)
        ->assertDontSee('data-wt-print-page', false)
        ->assertDontSee('data-guide-tips', false);

    config(['app.brand_name' => 'NONOX']);
    $this->get(route('accounting.reports'))->assertOk()
        ->assertDontSee('data-wt-report-print-mark', false)
        ->assertDontSee('data-wt-report-print="true"', false)
        ->assertDontSee('data-wt-print-page', false);
});

it('uses navy for new WT mileage attachments without changing company and distance', function () {
    $user = User::factory()->withCompany()->create();
    $data = [
        'company' => $user->currentCompany(),
        'title' => 'Körjournal',
        'driver' => 'Testförare',
        'trips' => collect(),
        'totalHm' => 0,
    ];

    config(['app.brand_name' => 'WT Redovisning']);
    expect(view('mileage.trip-list-pdf', $data)->render())->toContain('h1 { color: #163B68; }', $user->currentCompany()->org_number, 'Testförare');

    config(['app.brand_name' => 'NONOX']);
    expect(view('mileage.trip-list-pdf', $data)->render())->not->toContain('h1 { color: #163B68; }');
});
