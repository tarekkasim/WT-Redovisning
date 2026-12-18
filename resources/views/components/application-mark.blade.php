@props(['dark' => false])

@if(config('app.brand_name', 'NONOX') === 'NONOX')
    <img src="{{ asset('brand/nonox.svg') }}" alt="NONOX" {{ $attributes->merge(['class' => 'h-7 w-auto']) }}>
@elseif(config('app.brand_name') === 'WT Redovisning')
    <img src="{{ asset($dark ? 'brand/wt-redovisning-light.svg' : 'brand/wt-redovisning.svg') }}" alt="WT Redovisning" {{ $attributes->merge(['class' => 'h-7 w-auto max-w-full object-contain']) }}>
@else
    <span {{ $attributes->class(['inline-flex w-auto items-center gap-2 whitespace-nowrap font-semibold leading-none']) }}>
        <span aria-hidden="true" class="inline-flex size-7 shrink-0 items-center justify-center rounded-md bg-[#163B68] text-xs font-bold text-white ring-1 ring-[#F4C542]">WT</span>
        <span>{{ config('app.brand_name') }}</span>
    </span>
@endif
