{{-- Installation identity only; the report's company remains its owner. --}}
@if(config('app.brand_name') === 'WT Redovisning')
    <div class="hidden print:block" data-wt-report-print-mark>
        <img src="{{ asset('brand/wt-redovisning.svg') }}" alt="WT Redovisning" style="width: 40mm; height: auto;">
    </div>
@endif
