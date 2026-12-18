<x-start-layout :title="__('Hjälp')">
    <article class="card">
        <h1>{{ __('Hjälp med WT Redovisning') }}</h1>
        <p class="lead">{{ __('Kom igång och hitta rätt i testversionen. Vilka funktioner du ser beror på företagets inställningar och din behörighet.') }}</p>
        <nav aria-label="{{ __('Hjälp') }}">
            <ul>
                <li><a class="link" href="#bokforing">{{ __('Bokföring') }}</a></li>
                <li><a class="link" href="#rapporter">{{ __('Rapporter') }}</a></li>
                <li><a class="link" href="#sie">{{ __('SIE-filer') }}</a></li>
                <li><a class="link" href="#fakturering">{{ __('Fakturering') }}</a></li>
                <li><a class="link" href="#moms">{{ __('Moms') }}</a></li>
                <li><a class="link" href="#bokslut">{{ __('Bokslut och rapporter') }}</a></li>
                <li><a class="link" href="#dokument">{{ __('Dokument och underlag') }}</a></li>
                <li><a class="link" href="#lon">{{ __('Lön') }}</a></li>
                <li><a class="link" href="#installningar">{{ __('Inställningar för företaget') }}</a></li>
                <li><a class="link" href="#min-sida">{{ __('Min sida') }}</a></li>
                <li><a class="link" href="#support">{{ __('Behörigheter och support') }}</a></li>
            </ul>
        </nav>

        <section id="bokforing">
            <h2>{{ __('Bokföring') }}</h2>
            <p>{{ __('Välj rätt företag och räkenskapsår innan du arbetar med verifikationer, kontoplan och rapporter. Kontrollera alltid datum, konto och belopp innan du bokför.') }}</p>
            <p>{{ __('Under Bokföring → Verifikationer kan du skapa ett utkast och kontrollera att debet och kredit balanserar. En bokförd verifikation rättas med en ny verifikation, inte genom att ändra originalet.') }}</p>
        </section>

        <section id="rapporter">
            <h2>{{ __('Rapporter') }}</h2>
            <p>{{ __('Öppna Bokföring → Rapporter och välj räkenskapsår, period och rapport. Resultatrapporten visar intäkter, kostnader och resultat; balansrapporten visar tillgångar, eget kapital och skulder.') }}</p>
            <p>{{ __('Välj Skriv ut eller spara som PDF för en utskrift med företagets uppgifter. Välj Ladda ner för Excel (CSV) för att arbeta vidare med samma rapport. Kontrollera alltid period och filter innan du exporterar.') }}</p>
        </section>

        <section id="sie">
            <h2>{{ __('SIE-filer') }}</h2>
            <p>{{ __('Gå till Bokföring → Läs in SIE-fil. Välj en SIE4-fil och Granska filen. Kontrollera företag, räkenskapsår, saldon och eventuella varningar innan du bekräftar importen.') }}</p>
        </section>

        <section id="fakturering">
            <h2>{{ __('Fakturering') }}</h2>
            <p>{{ __('Kontrollera företagets uppgifter, kundens adress, moms och betalningsvillkor innan du skickar en faktura.') }}</p>
            <p>{{ __('Under Försäljning → Fakturor kan du välja Ny faktura och spara som utkast. Granska raderna och totalbeloppet innan du skapar fakturan. Leverantörsfakturor finns under Inköp.') }}</p>
        </section>

        <section id="moms">
            <h2>{{ __('Moms') }}</h2>
            <p>{{ __('Öppna Bokföring → Moms och välj rätt räkenskapsår och period. Kontrollera momsdeklarationens rutor och jämför med bokföringen innan du lämnar uppgifterna till Skatteverket. Använd inte skarp inlämning under test.') }}</p>
        </section>

        <section id="bokslut">
            <h2>{{ __('Bokslut och rapporter') }}</h2>
            <p>{{ __('Stäm av bokföringen innan du tar fram resultatrapport, balansrapport eller underlag för årsredovisning. Granska underlaget innan det används.') }}</p>
            <p>{{ __('Under Bokföring finns Bokslut, Årsredovisning och Inkomstdeklaration. Kontrollera att räkenskapsåret och redovisningsregelverket är rätt. Ett exporterat dokument är inte samma sak som en inlämnad deklaration eller årsredovisning.') }}</p>
        </section>

        <section id="dokument">
            <h2>{{ __('Dokument och underlag') }}</h2>
            <p>{{ __('Spara underlag på rätt företag och kontrollera att de hör till rätt verifikation. Använd inte riktiga kunduppgifter i testmiljön.') }}</p>
            <p>{{ __('Företagets dokument och fakturor ska behålla det utfärdande företagets namn och egna uppgifter. Signerade eller redan arkiverade dokument ska lämnas orörda.') }}</p>
        </section>

        <section id="lon">
            <h2>{{ __('Lön') }}</h2>
            <p>{{ __('Om lönemodulen är tillgänglig, kontrollera anställningsuppgifter, löneperiod och löneunderlag innan en lönekörning attesteras. Använd endast fiktiva anställda i testmiljön.') }}</p>
        </section>

        <section id="installningar">
            <h2>{{ __('Inställningar för företaget') }}</h2>
            <p>{{ __('Klicka på företagets namn i menyn och välj Inställningar för företaget. Kontrollera företagsuppgifter, betalningsuppgifter, moms, bokföringsmetod och vilka som har behörighet. Under Varumärke kan företaget välja sin egen logotyp och sina färger.') }}</p>
        </section>

        <section id="min-sida">
            <h2>{{ __('Min sida') }}</h2>
            <p>{{ __('Hantera de uppgifter som din arbetsgivare har gjort tillgängliga för dig. Kontakta företagets administratör om något saknas.') }}</p>
        </section>

        <section id="support">
            <h2>{{ __('Behörigheter och support') }}</h2>
            <p>{{ __('Om något inte fungerar: notera vilken sida det gäller, vad du försökte göra och vilket felmeddelande som visades. Kontakta administratören för testmiljön utan att skicka personuppgifter eller bokföringsunderlag.') }}</p>
        </section>
        <p><a class="link" href="{{ route('start') }}">{{ __('Till startsidan') }}</a></p>
    </article>
</x-start-layout>
