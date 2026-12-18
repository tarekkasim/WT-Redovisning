<x-start-layout :title="__('Hjälp')">
    <article class="card">
        <h1>{{ __('Hjälp med WT Redovisning') }}</h1>
        <p class="lead">{{ __('Kom igång och hitta rätt i testversionen. Vilka funktioner du ser beror på företagets inställningar och din behörighet.') }}</p>
        <h2>{{ __('Bokföring') }}</h2>
        <p>{{ __('Välj rätt företag och räkenskapsår innan du arbetar med verifikationer, kontoplan och rapporter. Kontrollera alltid datum, konto och belopp innan du bokför.') }}</p>
        <h2>{{ __('Fakturering') }}</h2>
        <p>{{ __('Kontrollera företagets uppgifter, kundens adress, moms och betalningsvillkor innan du skickar en faktura.') }}</p>
        <h2>{{ __('Bokslut och rapporter') }}</h2>
        <p>{{ __('Stäm av bokföringen innan du tar fram resultatrapport, balansrapport eller underlag för årsredovisning. Granska underlaget innan det används.') }}</p>
        <h2>{{ __('Dokument och underlag') }}</h2>
        <p>{{ __('Spara underlag på rätt företag och kontrollera att de hör till rätt verifikation. Använd inte riktiga kunduppgifter i testmiljön.') }}</p>
        <h2>{{ __('Min sida') }}</h2>
        <p>{{ __('Hantera de uppgifter som din arbetsgivare har gjort tillgängliga för dig. Kontakta företagets administratör om något saknas.') }}</p>
        <h2>{{ __('Behörigheter och support') }}</h2>
        <p>{{ __('Om något inte fungerar: notera vilken sida det gäller, vad du försökte göra och vilket felmeddelande som visades. Kontakta administratören för testmiljön utan att skicka personuppgifter eller bokföringsunderlag.') }}</p>
        <p><a class="link" href="{{ route('start') }}">{{ __('Till startsidan') }}</a></p>
    </article>
</x-start-layout>
