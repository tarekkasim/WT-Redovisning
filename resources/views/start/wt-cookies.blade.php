<x-start-layout :title="__('Cookies')">
    <article class="card">
        <h1>{{ __('Cookies på :brand', ['brand' => 'WT Redovisning']) }}</h1>
        <p>{{ __('Här ser du vilken information som lagras i webbläsaren och varför.') }}</p>
        <button type="button" class="button" data-cookie-settings>{{ __('Ändra cookie-inställningar') }}</button>
        @foreach(App\Support\Cookies\CookieInventory::categories() as $category)
            <section>
                <h2>{{ $category['name'] }}</h2>
                <p>{{ $category['description'] }}</p>
                @foreach($category['items'] as $item)
                    <dl>
                        <dt><strong>{{ $item['name'] }}</strong></dt>
                        <dd>{{ $item['purpose'] }} {{ $item['duration'] }}. {{ $item['type'] }}</dd>
                    </dl>
                @endforeach
            </section>
        @endforeach
        <p><a class="link" href="{{ route('start') }}">{{ __('Till startsidan') }}</a></p>
    </article>
</x-start-layout>
