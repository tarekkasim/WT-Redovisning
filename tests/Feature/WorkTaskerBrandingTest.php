<?php

declare(strict_types=1);

use App\Support\Accessibility\PageTitle;
use Illuminate\Support\Facades\Blade;

it('shows the instance brand in the shared application mark and page titles', function () {
    config(['app.brand_name' => 'WT Redovisning']);

    $html = Blade::render('<x-application-mark class="test-brand" />');

    expect($html)->toContain('WT Redovisning')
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

    $this->get(route('login'))->assertOk()
        ->assertSee('<title>Logga in – WT Redovisning</title>', false)
        ->assertSee('class="wt-mark">WT Redovisning</span>', false)
        ->assertDontSee('brand/nonox.svg', false);
});
