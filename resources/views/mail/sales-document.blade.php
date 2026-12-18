@php($company_name = $company->legal_name ?: $company->name)
<!doctype html>
<html lang="sv">
<body style="font-family: -apple-system, 'Segoe UI', sans-serif; color: #1f2933; line-height: 1.5;">
    @if(config('app.brand_name') === 'WT Redovisning')
        <div style="max-width: 600px; margin: 0 auto; padding: 24px; border-top: 4px solid {{ App\Support\Branding\Brand::forCustomerDocument($company)->accentText() }};">
        <p style="font-size: 20px; font-weight: 700; margin: 0 0 24px;">{{ $company_name }}</p>
    @endif
    <p>{{ __('Hej!') }}</p>
    @if($document->isQuote())
        <p>{{ __('Här kommer offert :number från :company på :amount.', ['number' => $document->number, 'company' => $company_name, 'amount' => $document->total_ore->format()]) }}@if($document->until_date) {{ __('Den gäller till och med :date.', ['date' => $document->until_date->toDateString()]) }}@endif</p>
    @else
        <p>{{ __('Tack för din beställning. Här kommer orderbekräftelse :number från :company.', ['number' => $document->number, 'company' => $company_name]) }}</p>
    @endif
    <p>{{ __('Du hittar den som PDF i det här mejlet.') }}</p>
    <p>{{ __('Med vänliga hälsningar') }}<br>{{ $company_name }}</p>
    @if(config('app.brand_name') === 'WT Redovisning')
        </div>
    @endif
</body>
</html>
