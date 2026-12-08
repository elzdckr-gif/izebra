<?php
/**
 * Tymczasowy, idempotentny skrypt publikujący 4 artykuły SEO o wizytówkach,
 * importujący grafiki wyróżniające oraz dodający pełne linkowanie obustronne (Etap 2).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'init', function() {
    $token = '1af6e2069f2d70e1f9c4ecd779938b31';
    if ( ! isset( $_GET['iz_publish_seo'] ) || ! hash_equals( $token, (string) $_GET['iz_publish_seo'] ) ) {
        return;
    }

    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true );
    }

    status_header( 200 );
    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
    header( 'X-Robots-Tag: noindex, nofollow' );

    $already = get_option( 'iz_seo_posts_published_v1' );
    if ( is_array( $already ) && ! empty( $already['done'] ) && empty( $_GET['force'] ) ) {
        echo wp_json_encode(
            array(
                'ok'      => true,
                'cached'  => true,
                'message' => 'Publikacja została już wcześniej wykonana (idempotent guard).',
                'result'  => $already,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $assets_dir = __DIR__ . '/tmp-blog-assets/';

    $articles = array(
        array(
            'slug'          => 'wymiary-wizytowki-ze-spadem',
            'post_title'    => 'Wymiary wizytówki ze spadem – jak dobrać format 90×50 czy 85×55 mm do druku?',
            'focus_keyword' => 'wymiary wizytówki ze spadem,format wizytówki 90x50 czy 85x55,margines bezpieczny na wizytówce,wizytówka do druku pdf cmyk',
            'seo_title'     => 'Wymiary wizytówki ze spadem – format 90x50 czy 85x55?',
            'seo_desc'      => 'Sprawdź dokładne wymiary wizytówki ze spadem (90x50 i 85x55 mm), bezpieczny margines, CMYK i 300 DPI. Zamów szybki druk wizytówek online w iZebra.pl!',
            'image_file'    => 'wymiary-wizytowki-ze-spadem.jpg',
            'image_alt'     => 'Wymiary wizytówki ze spadem – wizytówki 350g obok stalowej linijki milimetrowej i suwmiarki',
            'content'       => <<<'HTML'
<p>Dobrze ustawione <strong>wymiary wizytówki ze spadem</strong> to podstawa udanego wydruku – decydują o tym, czy po przycięciu na gilotynie introligatorskiej krawędzie będą idealnie czyste, bez białych pasków i przypadkowo uciętych liter. W tym praktycznym poradniku krok po kroku wyjaśniamy, czym różni się polski standard 90×50 mm od europejskiego formatu 85×55 mm, ile wynosi prawidłowy spad i bezpieczny margines oraz jak wyeksportować plik PDF CMYK, aby bez poprawek trafił prosto na maszynę drukarską.</p>

<h2>Standardowe wymiary wizytówki: 90×50 mm czy 85×55 mm?</h2>
<p>Zanim ustawisz obszar roboczy w programie graficznym, musisz zdecydować o docelowym rozmiarze netto gotowej karty (czyli jej wymiarze po przycięciu). W polskiej poligrafii funkcjonują równolegle dwa najpopularniejsze formaty biznesowe:</p>
<ul>
<li><strong>90×50 mm (standard polski)</strong> – klasyczny, lekko wydłużony prostokąt, do którego dopasowana jest zdecydowana większość wizytowników biurkowych, segregatorów z kieszonkami oraz kieszeni w <a href="/teczki-ofertowe-warszawa/">teczkach ofertowych</a>. Świetnie sprawdza się przy tradycyjnych układach poziomych z wyraźnym podziałem na logo i kolumnę danych.</li>
<li><strong>85×55 mm (Eurostandard / format karty płatniczej)</strong> – dokładnie taki sam rozmiar jak karta bankomatowa, dowód osobisty czy prawo jazdy (zbliżony do standardu ISO/IEC 7810 ID-1). Bez problemu mieści się w przegródkach portfela i etui na karty. Dodatkowo jest nieco wyższy, co ułatwia czytelne rozplanowanie większego logotypu lub kwadratowego kodu QR.</li>
</ul>
<p>Jeśli nie masz pewności, który wariant wybrać, pomyśl o tym, gdzie klienci przechowują Twoje materiały. W relacjach B2B, biurach rachunkowych czy kancelariach króluje 90×50 mm, natomiast w branży beauty, usługach lokalnych i sprzedaży detalicznej ogromną popularnością cieszy się format 85×55 mm, bardzo często zamawiany również jako <a href="/wizytowki-z-zaokraglonymi-rogami/">wizytówki z zaokrąglonymi rogami</a>.</p>

<h2>Wymiary wizytówki ze spadem – ile dokładnie dodać (format netto vs brutto)?</h2>
<p>W druku przemysłowym nie drukuje się pojedynczych wizytówek na osobnych kartonikach – dziesiątki użytków układane są na dużym arkuszu produkcyjnym (np. SRA3), a następnie cięte gilotyną. Nawet najlepiej skalibrowana maszyna tnąca ma naturalną tolerancję mechaniczną rzędu ułamka milimetra. Gdyby tło lub zdjęcie kończyło się dokładnie na linii cięcia, minimalne przesunięcie noża odsłoniłoby nieestetyczny, biały pasek niezadrukowanego kartonu.</p>
<p>Rozwiązaniem jest <strong>spad drukarski</strong> (ang. <em>bleed</em>), czyli zapas grafiki tła wyciągnięty poza docelową krawędź wizytówki. W zależności od wymogów danej drukarni standardowo stosuje się <strong>3–4 mm spadu z każdej strony</strong>. W naszej drukarni internetowej <a href="/jak-przygotowac-plik-do-druku/">iZebra.pl zalecamy spad 4 mm na stronę</a>, który daje maksymalny zapas bezpieczeństwa przy cięciu wysokich nakładów oraz przy zaokrąglaniu narożników.</p>

<table>
<thead>
<tr>
<th>Format wizytówki</th>
<th>Wymiar netto (po docięciu)</th>
<th>Wymiar brutto ze spadem 3 mm</th>
<th>Wymiar brutto ze spadem 4 mm (standard iZebra.pl)</th>
</tr>
</thead>
<tbody>
<tr>
<td>Standard polski</td>
<td>90 × 50 mm</td>
<td>96 × 56 mm</td>
<td>98 × 58 mm</td>
</tr>
<tr>
<td>Eurostandard</td>
<td>85 × 55 mm</td>
<td>91 × 61 mm</td>
<td>93 × 63 mm</td>
</tr>
</tbody>
</table>

<p>Pamiętaj: na spad „wypuszczamy” wyłącznie elementy przylegające do krawędzi (jednolite tło, gradient, fotografię, paski dekoracyjne). Nigdy nie zostawiaj na linii spadu ważnych napisów ani ramki biegnącej 1 mm od brzegu – nierówna grubość cienkiej ramki wokół krawędzi jest po cięciu widoczna od razu.</p>

<h2>Bezpieczny margines wewnętrzny – klucz do estetyki projektu</h2>
<p>Drugą stroną medalu jest <strong>margines bezpieczny</strong> (strefa bezpieczna wewnątrz linii cięcia). Wszystkie istotne treści – imię i nazwisko, numer telefonu, adres e-mail, logotyp oraz kod QR – powinny znajdować się co najmniej <strong>3–4 mm wewnątrz linii cięcia</strong> (a przy wariancie z zaokrąglonymi narożnikami najlepiej zachować 5 mm od samej krawędzi narożnika).</p>
<p>Dla formatu 90×50 mm bezpieczne pole robocze na teksty wynosi więc około <strong>82×42 mm</strong>, a dla formatu 85×55 mm około <strong>77×47 mm</strong>. Zachowanie tak wyraźnego „oddechu” sprawia, że kompozycja wygląda elegancko, nie jest przytłoczona i bezpiecznie znosi każdą obróbkę introligatorską. Więcej zasad estetycznego składu omawiamy w artykule <a href="/jak-zaprojektowac-wizytowki-ktore-naprawde-zapadaja-w-pamiec-klientom/">jak zaprojektować wizytówki, które zapadają w pamięć</a>, a listę obowiązkowych pól znajdziesz we wpisie <a href="/co-powinno-byc-na-wizytowce-firmowej/">co powinno być na wizytówce firmowej</a>.</p>

<h2>Parametry techniczne pliku: PDF, CMYK, 300 DPI i krzywe</h2>
<p>Nawet idealnie obliczone <strong>wymiary wizytówki ze spadem</strong> nie wystarczą, jeśli plik ma błędne ustawienia kolorystyczne lub zbyt niską rozdzielczość. Przed eksportem gotowego projektu sprawdź pięć kluczowych parametrów:</p>
<ul>
<li><strong>Przestrzeń barwna CMYK:</strong> projekty tworzone w RGB (pod ekrany telefonów) po automatycznej konwersji w druku tracą nasycenie neonowych odcieni – szczególnie jaskrawych zieleni, błękitów i pomarańczy. Pracuj od początku w CMYK.</li>
<li><strong>Rozdzielczość 300 DPI:</strong> wszystkie mapy bitowe (zdjęcia, tła rastrowe) muszą mieć minimum 300 dpi w skali 1:1. Grafiki pobrane z internetu (72 dpi) wyjdą w druku rozmyte i rozpikselowane.</li>
<li><strong>Czcionki zamienione na krzywe:</strong> w Illustratorze, Corelu lub Canvie (eksport PDF do druku) pamiętaj o zamianie fontów na obiekty wektorowe lub osadzeniu pełnych czcionek, aby uniknąć podmiany kroju pisma na innym komputerze.</li>
<li><strong>Czarny tekst jako 100% K:</strong> drobne napisy na jasnym tle ustaw jako czyste <code>C:0 M:0 Y:0 K:100</code>. Czerń składowa z czterech kanałów przy małych literkach może powodować efekt minimalnego rozmycia krawędzi. Natomiast na duże czarne tła zastosuj tzw. głęboką czerń (np. <code>C:30 M:20 Y:20 K:100</code>).</li>
<li><strong>Format wyjściowy PDF:</strong> dostarcz plik w dwustronicowym pliku PDF (strona 1 – awers, strona 2 – rewers dla druku 4+4) lub dwie osobne strony w JPG/TIFF o 300 DPI.</li>
</ul>

<h2>Jaki papier i uszlachetnienie dobrać po przygotowaniu pliku?</h2>
<p>Gdy masz już gotowy projekt 98×58 mm lub 93×63 mm, pozostaje dopasować nośnik i wykończenie. W drukarni iZebra.pl standardem zapewniającym odpowiednią sztywność jest karton <strong>kreda mat 350g</strong>. Możesz wybrać druk jednostronny (4+0) lub dwustronny (4+4), a powierzchnię zabezpieczyć folią matową, błyszczącą albo aksamitnym laminatem Soft Touch. Szczegółowe porównanie wrażeń dotykowych i trwałości znajdziesz w przewodniku <a href="/wizytowki-soft-touch-czy-mat/">wizytówki soft touch czy mat</a> oraz w naszym zestawieniu <a href="/jaki-papier-i-laminat-wybrac-na-wizytowki/">jaki papier i laminat wybrać na wizytówki</a>.</p>
<p>Warto dodać, że każdy przesłany do nas plik przed drukiem przechodzi darmową weryfikację techniczną. Jeśli zamawiasz <a href="/produkt/wizytowka/">wizytówki firmowe w sklepie iZebra.pl</a> (200 szt. już od 55 zł) lub pilne <a href="/produkt/wizytowki-expres/">wizytówki EXPRESS</a> (wysyłka tego samego dnia roboczego przy zamówieniu do godziny 12:00), nie musisz obawiać się ukrytych błędów na etapie druku. A jeśli wolisz powierzyć skład profesjonalistom, nasz grafik przygotuje plik dokładnie pod format produkcyjny już od 50 zł.</p>

<h2>Najczęściej zadawane pytania (FAQ)</h2>
<h3>Czy linie cięcia (znaczniki / pasery) są obowiązkowe w pliku PDF?</h3>
<p>Nie musisz rysować ręcznie znaczników cięcia – wystarczy sam dokument w formacie brutto (np. 98×58 mm dla wizytówki 90×50 mm ze spadem 4 mm). Jeśli eksportujesz PDF z programu DTP z włączonymi znacznikami cięcia, ustaw ich odsunięcie poza obszar spadu, aby kreski nie wchodziły na grafikę.</p>

<h3>Jak przygotować wizytówkę w Canvie ze spadem do druku?</h3>
<p>W Canvie najwygodniej utworzyć projekt od razu w rozmiarze brutto (np. 98×58 mm zamiast 90×50 mm) i włączyć w widoku linijki oraz prowadnice odsunięte o 7–8 mm od zewnętrznej krawędzi dokumentu (4 mm spadu + 3–4 mm marginesu bezpiecznego). Następnie pobierz plik jako „PDF do druku” z profilem kolorów CMYK.</p>

<h3>Czy rozmiar 85×55 mm jest droższy w druku niż 90×50 mm?</h3>
<p>W iZebra.pl oba standardowe formaty mają identyczną cenę w ramach tego samego nakładu i uszlachetnienia. Różnica dotyczy wyłącznie ergonomii – 90×50 mm ma bardziej klasyczne, panoramiczne proporcje, a 85×55 mm idealnie pasuje do przegródek na karty bankowe.</p>

<h3>Co się stanie, jeśli prześlę plik bez spadu?</h3>
<p>Nasz dział preflight sprawdzi plik przed produkcją. W wielu przypadkach jesteśmy w stanie bezpiecznie wygenerować brakujący spad poprzez odbicie tła lub powiadomimy Cię przed uruchomieniem druku, abyś uniknął białych krawędzi.</p>
HTML
        ),
        array(
            'slug'          => 'wizytowki-soft-touch-czy-mat',
            'focus_keyword' => 'wizytówki soft touch czy mat,wizytówki aksamitne w dotyku,laminowanie wizytówek kreda 350g,folia soft touch na wizytówkach',
            'post_title'    => 'Wizytówki soft touch czy mat – które wykończenie premium lepiej sprawdzi się w Twojej firmie?',
            'seo_title'     => 'Wizytówki soft touch czy mat – które wybrać? | iZebra',
            'seo_desc'      => 'Wizytówki soft touch czy mat? Porównaj trwałość laminatu, efekt dotykowy i kontrast kolorów na kredzie 350g. Zamów wizytówki premium w iZebra.pl!',
            'image_file'    => 'wizytowki-soft-touch-czy-mat.jpg',
            'image_alt'     => 'Wizytówki soft touch czy mat – zestawienie czarnych aksamitnych i białych matowych wizytówek 350g',
            'content'       => <<<'HTML'
<p>Wybór między folią aksamitną a klasycznym matem to jedno z najczęstszych pytań przy zamawianiu materiałów firmowych: <strong>wizytówki soft touch czy mat</strong>? Choć na pierwszy rzut oka z daleka oba warianty są pozbawione refleksów świetlnych, w momencie wręczenia wizytówki do ręki klienta różnica okazuje się natychmiastowa. Zobacz, jak zachowują się oba laminaty na papierze kredowym 350g, jak wpływają na głębię kolorów CMYK i kiedy warto dopłacić za efekt aksamitny.</p>

<h2>Czym różni się folia matowa od folii soft touch na kredzie 350g?</h2>
<p>W obu przypadkach podstawą w drukarni iZebra.pl jest sztywny, dwustronnie powlekany karton <strong>kreda mat 350g</strong>, zadrukowywany w pełnym kolorze CMYK (jednostronnie 4+0 lub dwustronnie 4+4). Następnie na zadrukowane arkusze nakładana jest pod wpływem temperatury specjalna folia polipropylenowa (laminowanie), która usztywnia wizytówkę i chroni farbę przed ścieraniem oraz wilgocią.</p>
<ul>
<li><strong>Folia mat (laminat matowy)</strong> – gładka, lekko satynowa w dotyku powłoka, która całkowicie eliminuje ostre odbicia światła. Zapewnia wysoką odporność na drobne zarysowania mechaniczne, ułatwia czytelność nawet bardzo drobnych fontów i dobrze znosi intensywne noszenie w kieszeni czy wizytowniku.</li>
<li><strong>Folia soft touch (laminat aksamitny / velvet)</strong> – nowoczesna folia o mikrostrukturze przypominającej skórkę brzoskwini lub miękki zamsz. W dotyku jest wyraźnie ciepła, jedwabista i „gumowana”, co natychmiast budzi skojarzenie z produktem klasy premium. Dodatkowo jest jeszcze bardziej matowa niż standardowy mat – niemal nie odbija światła punktowego.</li>
</ul>
<p>Jeśli chcesz poznać również wariant z folią błyszczącą i zestawienie samych gramatur papieru, zajrzyj do ogólnego przewodnika <a href="/jaki-papier-i-laminat-wybrac-na-wizytowki/">jaki papier i laminat wybrać na wizytówki</a>.</p>

<h2>Porównanie w praktyce: dotyk, kolorystyka i odporność na ślady</h2>
<p>Decyzję <strong>wizytówki soft touch czy mat</strong> warto oprzeć na czterech konkretnych kryteriach, które w największym stopniu wpływają na odbiór projektu:</p>

<table>
<thead>
<tr>
<th>Cecha użytkowa</th>
<th>Folia matowa (standard premium)</th>
<th>Folia Soft Touch (aksamitna)</th>
</tr>
</thead>
<tbody>
<tr>
<td>Odczucie w dłoni</td>
<td>Gładka, elegancka, lekko satynowa</td>
<td>Wyraźnie aksamitna, miękka, efekt „wow”</td>
</tr>
<tr>
<td>Głębia czerni i ciemnych teł</td>
<td>Bardzo dobra, lekko zgaszona</td>
<td>Głęboka, nasycona, zero refleksów</td>
</tr>
<tr>
<td>Ślady palców / tłuszcz</td>
<td>Wysoka odporność, łatwa w utrzymaniu</td>
<td>Na bardzo ciemnych aplach mogą być lekko widoczne ślady dłoni</td>
</tr>
<tr>
<td>Pisanie długopisem po wizytówce</td>
<td>Utrudnione (jak na każdej folii)</td>
<td>Utrudnione – do notatek lepszy papier bez folii</td>
</tr>
</tbody>
</table>

<h3>Jak laminat zmienia odbiór kolorów CMYK?</h3>
<p>Każde foliowanie nieznacznie modyfikuje kontrast barw. Standardowa folia matowa delikatnie „uspokaja” intensywne odcienie, dając bardzo schludny, biznesowy efekt. Folia soft touch jeszcze mocniej tłumi refleksy, dlatego ciemne granaty, butelkowa zieleń, bordo czy głęboka czerń zyskują pod nią niezwykłą szlachetność i wyglądają jak luksusowa okładka albumu. Z kolei przy projektach bardzo jasnych (białe tło z cienkim czarnym tekstem) różnica wizualna będzie subtelniejsza, a główną rolę odegra sam dotyk aksamitu.</p>

<h2>Dla jakich branż najlepiej sprawdzają się wizytówki soft touch, a kiedy wybrać zwykły mat?</h2>
<p>Nie w każdej firmie potrzebny jest dokładnie ten sam poziom efektu dotykowego. Oto praktyczne wskazówki z naszej codziennej produkcji w Warszawie:</p>
<ul>
<li><strong>Wybierz folię Soft Touch, gdy:</strong> budujesz markę w sektorze beauty, medycyny estetycznej, mody, architektury wnętrz, nieruchomości, motoryzacji premium, jubilerstwa lub doradztwa executive. Świetnie współgra też z <a href="/wizytowki-z-zaokraglonymi-rogami/">wizytówkami z zaokrąglonymi rogami</a> oraz ciemnymi, minimalistycznymi projektami, o których piszemy we wpisie <a href="/jak-zaprojektowac-wizytowki-ktore-naprawde-zapadaja-w-pamiec-klientom/">jak zaprojektować wizytówki, które zapadają w pamięć</a>.</li>
<li><strong>Wybierz klasyczny laminat mat, gdy:</strong> rozdajesz wizytówki masowo podczas targów branżowych i eventów, prowadzisz firmę budowlaną, serwisową, logistyczną, handlową lub zależy Ci na maksymalnej odporności na zabrudzenia w trudniejszych warunkach pracy oraz optymalnej cenie przy dużych nakładach (sprawdź nasz <a href="/drukarnia-warszawa-cennik-2026/">cennik drukarni Warszawa 2026</a>).</li>
<li><strong>Wybierz karton bez folii (kreda mat 350g solo), gdy:</strong> wizytówka ma pełnić również funkcję karnetu lojalnościowego, karty pacjenta lub miejsca na odręczne zapisanie terminu kolejnej wizyty – po zalaminowanej powierzchni zwykły długopis ślizga się i może rozmazywać.</li>
</ul>

<h2>Na co uważać projektując pod Soft Touch i mat?</h2>
<p>Żeby zalaminowana wizytówka prezentowała się perfekcyjnie, pamiętaj o odpowiednim przygotowaniu pliku do druku. Ciemne tła pokryte folią potrafią być wymagające introligatorsko, dlatego:</p>
<ol>
<li>Zastosuj prawidłowe <a href="/wymiary-wizytowki-ze-spadem/">wymiary wizytówki ze spadem</a> (w iZebra.pl zalecamy 4 mm spadu na każdą stronę przy formacie netto 90×50 mm lub 85×55 mm), aby uniknąć mikropęknięć lub białych prześwitów na linii cięcia.</li>
<li>Przy dużej ilości ciemnego koloru na tle ustaw składową głęboką czerń CMYK (np. C:30 M:20 Y:20 K:100), unikając jednak sumy farb powyżej 300%.</li>
<li>Zadbaj o wyraźny kontrast między tekstem a tłem oraz poprawny dobór danych kontaktowych – zobacz naszą checklistę <a href="/co-powinno-byc-na-wizytowce-firmowej/">co powinno być na wizytówce firmowej</a>.</li>
</ol>
<p>Gotowy projekt zlecisz online w kilka minut – wybierz standardowe <a href="/produkt/wizytowka/">wizytówki 350g w iZebra.pl</a> albo skorzystaj z opcji pilnej <a href="/produkt/wizytowki-expres/">wizytówki EXPRESS</a> (zamówienia złożone do 12:00 wysyłamy jeszcze tego samego dnia roboczego kurierem DPD, do paczkomatu InPost lub wydajemy osobiście w Warszawie przy ul. Pełczyńskiego 15/7).</p>

<h2>Najczęściej zadawane pytania (FAQ)</h2>
<h3>Czy na wizytówkach soft touch zostają odciski palców?</h3>
<p>Na bardzo ciemnych, całkowicie czarnych lub granatowych powierzchniach bez tekstury delikatne ślady dłoni mogą być bardziej widoczne niż na klasycznym macie, choć łatwo je przetrzeć. Na jasnych i średnich tłach folia soft touch pozostaje czysta i wygląda świeżo przez długi czas.</p>

<h3>Czy folia matowa lub soft touch chroni przed zagięciami w portfelu?</h3>
<p>Tak – laminowanie obu stron wizytówki cienką warstwą folii wyraźnie wzmacnia włókna kartonu kredowego 350g, dzięki czemu wizytówka nie strzępi się na krawędziach i jest odporna na wilgoć oraz drobne zarysowania.</p>

<h3>Czy wizytówki z folią soft touch można zamówić z zaokrąglonymi rogami?</h3>
<p>Oczywiście! W konfiguratorze produktu na stronie iZebra.pl możesz dowolnie łączyć karton kreda mat 350g z laminatem matowym, błyszczącym lub soft touch oraz opcją zaokrąglenia narożników.</p>

<h3>Czy czas realizacji wizytówek soft touch jest znacznie dłuższy?</h3>
<p>W iZebra.pl realizujemy zlecenia na bieżąco w naszym parku druku cyfrowego w Warszawie. Standardowe zamówienia wysyłamy sprawnie w ciągu kilku dni, a w wariancie mat/błysk lub klasycznym realizujemy także ekspresową wysyłkę tego samego dnia w trybie <a href="/drukarnia-ekspresowa-warszawa/">drukarni ekspresowej Warszawa</a>.</p>
HTML
        ),
        array(
            'slug'          => 'wizytowki-z-zaokraglonymi-rogami',
            'focus_keyword' => 'wizytówki z zaokrąglonymi rogami,zaokrąglone rogi wizytówek,niestandardowe wizytówki firmowe,trwałe wizytówki do portfela',
            'post_title'    => 'Wizytówki z zaokrąglonymi rogami – kiedy warto je wybrać zamiast klasycznych prostokątnych?',
            'seo_title'     => 'Wizytówki z zaokrąglonymi rogami – zalety i realizacja',
            'seo_desc'      => 'Dlaczego wizytówki z zaokrąglonymi rogami nie niszczą się w portfelu i wyróżniają markę? Poznaj praktyczne zalety oraz zamów szybki druk w iZebra.pl!',
            'image_file'    => 'wizytowki-z-zaokraglonymi-rogami.jpg',
            'image_alt'     => 'Wizytówki z zaokrąglonymi rogami na papierze 350g obok skórzanego etui na karty',
            'content'       => <<<'HTML'
<p>Klienci codziennie dostają dziesiątki niemal identycznych prostokątnych kartoników, dlatego coraz więcej marek stawia na <strong>wizytówki z zaokrąglonymi rogami</strong>. Ten pozornie niewielki detal introligatorski zmienia zarówno estetykę całego projektu, jak i jego codzienną trwałość w portfelu lub etui. Sprawdź, jakie są realne zalety zaokrąglonych narożników, kiedy najlepiej je wybrać oraz jak poprawnie ustawić bezpieczne marginesy, żeby żaden element grafiki nie został naruszony podczas wycinania.</p>

<h2>Dlaczego wizytówki z zaokrąglonymi rogami przyciągają uwagę i żyją dłużej?</h2>
<p>Po pierwsze – psychologia pierwszego kontaktu i wyróżnienie w stosie innych kart. Kiedy klient przegląda swój wizytownik lub kieszeń portfela, obły kształt od razu odróżnia się zarówno wzrokowo, jak i pod opuszkami palców od ostrych narożników pod kątem 90 stopni.</p>
<p>Po drugie – kwestia czysto praktyczna. W klasycznej wizytówce prostokątnej najsłabszym punktem są właśnie ostre rogi. Już po kilku tygodniach noszenia w kieszeni, torbie lub portfelu rogi zaczynają się zaginać, rozwarstwiać i zbierać zabrudzenia. <strong>Zaokrąglenie narożników eliminuje ten problem</strong> – łagodny łuk rozkłada naprężenia i po prostu nie ma za co zahaczyć o materiał kieszeni czy skórzaną przegródkę. Nawet bez dodatkowego laminatu wizytówka zachowuje schludny kształt znacznie dłużej, a w połączeniu z folią matową lub aksamitnym wykończeniem Soft Touch staje się niemal niezniszczalna.</p>

<h2>Formaty 85×55 mm i 90×50 mm a zaokrąglone rogi</h2>
<p>Zaokrąglone narożniki można zastosować w obu najpopularniejszych rozmiarach kart biznesowych dostępnych w iZebra.pl:</p>
<ul>
<li><strong>85×55 mm (Eurostandard)</strong> – w tym formacie zaokrąglone rogi wyglądają najbardziej naturalnie, ponieważ cała wizytówka ma identyczne proporcje i bardzo zbliżony kształt do nowoczesnej karty płatniczej czy karty stałego klienta.</li>
<li><strong>90×50 mm (standard polski)</strong> – nieco węższy i dłuższy prostokąt z miękkim łukiem na rogach nabiera nowoczesnego, designerskiego charakteru, świetnie pasując do czystych, minimalistycznych projektów poziomych.</li>
</ul>
<p>Niezależnie od tego, czy wybierzesz format polski, czy europejski, zwróć uwagę na dokładne <a href="/wymiary-wizytowki-ze-spadem/">wymiary wizytówki ze spadem</a>. W naszej drukarni do wymiaru netto (90×50 mm lub 85×55 mm) dodajemy po 4 mm spadu z każdej strony, co gwarantuje czyste wycięcie łuków bez jasnych obwódek.</p>

<h2>Jak projektować grafikę na wizytówki z zaokrąglonymi rogami?</h2>
<p>Wystarczy pamiętać o trzech prostych zasadach introligatorskich, które odróżniają projekt profesjonalny od amatorskiego:</p>
<ol>
<li><strong>Większy margines bezpieczny przy narożnikach:</strong> przy ostrych rogach bezpieczny margines wynosi 3–4 mm. Gdy zamawiasz zaokrąglanie rogów, odsuń teksty, drobne ikony i kody QR o minimum <strong>5 mm od krawędzi narożników</strong> – dzięki temu łuk noża nigdy nie przetnie ostatniej cyfry numeru telefonu ani narożnika kodu QR.</li>
<li><strong>Brak cienkich ramek równoległych do brzegu:</strong> cienka obwódka biegnąca dookoła wizytówki na prostych bokach może w narożnikach rozminąć się z krzywizną wykrojnika. Zamiast ramki lepiej zastosować pełne tło (na spad) lub wyraźny blok koloru odcinający się z jednej strony.</li>
<li><strong>Spójność z zaokrągloną identyfikacją wizualną:</strong> jeśli Twoje logo lub interfejs strony ma łagodne łuki i miękką typografię, zaokrąglone rogi karty będą naturalnym przedłużeniem stylu marki. Wskazówki do estetycznej kompozycji znajdziesz w poradniku <a href="/jak-zaprojektowac-wizytowki-ktore-naprawde-zapadaja-w-pamiec-klientom/">jak zaprojektować wizytówki</a>.</li>
</ol>
<p>Pamiętaj także o ogólnych zasadach przygotowania plików: tryb CMYK, 300 DPI i fonty w krzywych – całą checklistę opisaliśmy dokładnie w artykule <a href="/jak-przygotowac-plik-do-druku/">jak przygotować plik do druku</a>.</p>

<h2>Z jakim papierem i laminatem najlepiej łączyć zaokrąglone rogi?</h2>
<p>Bazą zapewniającą właściwą sprężystość jest w iZebra.pl wysokiej jakości <strong>kreda mat 350g</strong>. Do wykończenia narożników najchętniej wybierane są dwa zestawy:</p>
<ul>
<li><strong>Kreda 350g + folia Soft Touch + zaokrąglone rogi:</strong> absolutny faworyt marek premium, gabinetów medycyny estetycznej, salonów kosmetycznych, architektów i agencji kreatywnych. Połączenie miękkiego łuku z aksamitną powierzchnią robi ogromne wrażenie już w pierwszej sekundzie. Zobacz szczegółowe porównanie <a href="/wizytowki-soft-touch-czy-mat/">wizytówki soft touch czy mat</a>.</li>
<li><strong>Kreda 350g + folia mat lub błysk + zaokrąglone rogi:</strong> bardzo trwały, odporny na wilgoć wariant idealny na karty stałego klienta, karnety rabatowe, identyfikatory oraz intensywnie rozdawane materiały na <a href="/materialy-reklamowe-na-targi-warszawa/">targach i konferencjach</a>.</li>
</ul>

<h3>Kiedy lepiej pozostać przy klasycznych ostrych narożnikach 90°?</h3>
<p>Choć zaokrąglone rogi mają mnóstwo zalet, klasyczny prostokąt wciąż wygrywa w trzech sytuacjach. Po pierwsze, gdy Twój projekt opiera się na wyraźnej, cienkiej ramce geometrycznej bardzo blisko krawędzi – ostre kąty naturalnie domykają taką kompozycję. Po drugie, w bardzo konserwatywnych branżach (np. tradycyjne kancelarie prawne lub notarialne), gdzie klienci przyzwyczajeni są do ascetycznej formy papieru kredowego 350g w formacie 90×50 mm bez dodatkowych wykrojeń. Po trzecie, jeśli zamawiasz pilny pakiet na jutrzejsze spotkanie w trybie ekspresowym, standardowe cięcie gilotynowe pozwala wysłać paczkę szybciej (sprawdź także nasz aktualny <a href="/drukarnia-warszawa-cennik-2026/">cennik drukarni Warszawa 2026</a> oraz porównanie terminów realizacji).</p>

<h2>Ile kosztują i jak zamówić wizytówki z zaokrąglonymi rogami?</h2>
<p>Zaokrąglenie rogów to jedno z najkorzystniejszych cenowo uszlachetnień niestandardowych – niewielka dopłata do podstawowego nakładu (np. od 200 sztuk) potrafi całkowicie odmienić odbiór całej partii materiałów reklamowych bez konieczności zamawiania kosztownych indywidualnych wykrojników.</p>
<p>W sklepie <a href="/produkt/wizytowka/">wizytówki iZebra.pl</a> wybierasz w kilku kliknięciach nakład, zadruk (4+0 lub 4+4), laminat oraz opcję zaokrąglenia rogów – system od razu przeliczy dokładną cenę. Jeśli natomiast zależy Ci na czasie i potrzebujesz klasycznych kart na „już”, sprawdź nasze <a href="/produkt/wizytowki-expres/">wizytówki EXPRESS</a> z wysyłką w tym samym dniu roboczym (dla zamówień złożonych do godziny 12:00).</p>

<h2>Najczęściej zadawane pytania (FAQ)</h2>
<h3>Czy w pliku PDF mam samodzielnie wycinać lub rysować zaokrąglone rogi?</h3>
<p>Nie – plik do druku zawsze przygotowujemy jako pełny prostokąt ze spadem (np. 98×58 mm lub 93×63 mm), z tłem dociągniętym do samej krawędzi dokumentu. Zaokrąglenie rogów wykonujemy mechanicznie na profesjonalnym zaokrąglaczu introligatorskim już po wydrukowaniu i docięciu nakładu.</p>

<h3>Jaki jest promień zaokrąglenia rogów na wizytówkach?</h3>
<p>Standardowo stosujemy estetyczny, wyważony promień (ok. 3–4 mm), dzięki któremu narożniki wyglądają elegancko i nowocześnie, dokładnie tak jak na standardowych kartach płatniczych lub klubowych.</p>

<h3>Czy mogę połączyć zaokrąglone rogi z drukiem dwustronnym 4+4 i kodem QR?</h3>
<p>Tak – połączenie druku dwustronnego, zaokrąglonych narożników i czytelnego kodu QR (np. na rewersie) jest niezwykle popularne i świetnie sprawdza się w nowoczesnym biznesie. Zobacz, <a href="/co-powinno-byc-na-wizytowce-firmowej/">co powinno być na wizytówce firmowej</a>, aby dobrze rozłożyć elementy.</p>

<h3>Ile trwa realizacja wizytówek z zaokrąglonymi rogami?</h3>
<p>Dodatkowy proces introligatorski wydłuża produkcję tylko nieznacznie – standardowe zamówienia realizujemy sprawnie w kilka dni roboczych z dostawą kurierem DPD, do paczkomatu InPost 24/7 lub odbiorem własnym w Warszawie przy ul. Pełczyńskiego 15/7.</p>
HTML
        ),
        array(
            'slug'          => 'co-powinno-byc-na-wizytowce-firmowej',
            'focus_keyword' => 'co powinno być na wizytówce firmowej,wizytówka z kodem qr,dane kontaktowe na wizytówce,minimalistyczna wizytówka biznesowa',
            'post_title'    => 'Co powinno być na wizytówce firmowej? Checklista danych kontaktowych i wskazówki do kodu QR',
            'seo_title'     => 'Co powinno być na wizytówce firmowej? Checklista + QR',
            'seo_desc'      => 'Sprawdź, co powinno być na wizytówce firmowej, jak zaplanować układ danych i dodać działający kod QR vCard. Zamów druk wizytówek online w iZebra.pl!',
            'image_file'    => 'co-powinno-byc-na-wizytowce-firmowej.jpg',
            'image_alt'     => 'Co powinno być na wizytówce firmowej – minimalistyczna wizytówka z kodem QR obok smartfona',
            'content'       => <<<'HTML'
<p>Zastanawiasz się, <strong>co powinno być na wizytówce firmowej</strong>, aby przekazała wszystkie kluczowe informacje w kilka sekund, a jednocześnie nie wyglądała jak przeładowana ulotka? Na małej powierzchni 90×50 mm lub 85×55 mm liczy się każde słowo i zachowanie odpowiedniej hierarchii informacji. Przygotowaliśmy gotową checklistę danych dla firm B2B i usługowych, podpowiadamy, czego lepiej nie drukować oraz jak prawidłowo wdrożyć na wizytówce działający kod QR.</p>

<h2>Co powinno być na wizytówce firmowej? Obowiązkowe minimum</h2>
<p>Niezależnie od branży, odbiorca trzymający wizytówkę w ręku musi od razu rozpoznać trzy rzeczy: kim jesteś, czym zajmuje się firma i jak najszybciej się z Tobą skontaktować. Oto podstawowy zestaw danych (tzw. żelazna szóstka):</p>
<ul>
<li><strong>Logo oraz nazwa firmy:</strong> czytelny znak graficzny buduje natychmiastowe skojarzenie wizualne z Twoją stroną internetową, ofertą i <a href="/teczki-ofertowe-warszawa/">materiałami biurowymi</a>.</li>
<li><strong>Imię i nazwisko (w przypadku karty imiennej):</strong> wyróżnione nieco większym lub grubszym krojem pisma, aby po spotkaniu łatwo było skojarzyć konkretną osobę.</li>
<li><strong>Stanowisko lub krótkie hasło określające profil działalności:</strong> zamiast ogólnego „Specjalista” lepiej napisać „Doradca ds. nieruchomości komercyjnych” albo „Projektowanie i montaż instalacji fotowoltaicznych”. Jeśli nazwa firmy nie zdradza branży, jedno zdanie (tagline) pod logo rozwiązuje problem.</li>
<li><strong>Bezpośredni numer telefonu:</strong> najlepiej sformatowany czytelnie w blokach po trzy cyfry (np. <code>+48 500 600 700</code>), z wyraźnym rozmiarem fontu min. 8–9 pt.</li>
<li><strong>Adres e-mail w firmowej domenie:</strong> adres typu <code>jan.kowalski@twojafirma.pl</code> budzi znacznie większe zaufanie w biznesie niż darmowa skrzynka na publicznym portalu.</li>
<li><strong>Adres strony www:</strong> krótki i bez zbędnego <code>https://www.</code>, np. <code>www.twojafirma.pl</code> – zyskasz cenne milimetry światła wokół tekstu.</li>
</ul>

<h2>Dane dodatkowe: kiedy warto umieścić adres, NIP lub media społecznościowe?</h2>
<p>To, czy poza podstawowym zestawem warto dopisać kolejne linie, zależy od sposobu obsługi klientów:</p>
<ul>
<li><strong>Adres stacjonarny biura, salonu lub punktu odbioru:</strong> absolutnie konieczny dla restauracji, gabinetów lekarskich, warsztatów, sklepów stacjonarnych oraz drukarni. Jeśli działasz wyłącznie zdalnie lub mobilnie na terenie całej Polski, wystarczy nazwa miasta (np. „Warszawa i okolice”).</li>
<li><strong>Profile w mediach społecznościowych:</strong> w branży kreatywnej, beauty czy gastronomii warto podać nazwę konta na Instagramie lub LinkedIn, o ile faktycznie regularnie je prowadzisz i prezentujesz tam swoje portfolio.</li>
<li><strong>Godziny otwarcia:</strong> bardzo przydatne na kartach dla klientów indywidualnych (B2C) oraz na rewersie wizytówek pełniących funkcję karty stałego klienta.</li>
</ul>
<h3>Czego NIE umieszczać na nowoczesnej wizytówce firmowej?</h3>
<p>Najczęstszym błędem jest próba zmieszczenia pełnej oferty z piętnastoma podpunktami, numerów faksów, prywatnych adresów do fakturowania z numerem konta bankowego oraz numeru NIP/REGON (wyjątkiem są branże regulowane lub wizytówki typowo księgowe do szybkiego wystawiania faktur przy kasie). Wizytówka nie służy do zastąpienia katalogu – ma zachęcić do telefonu, wejścia na stronę albo zeskanowania kodu QR.</p>

<h2>Wizytówka z kodem QR – jak użyć go z głową i bez błędów technicznych?</h2>
<p>W nowoczesnym biznesie <strong>wizytówka z kodem QR</strong> to pomost między eleganckim drukiem a telefonem klienta. Po skierowaniu aparatu smartfona na rewers karty użytkownik nie musi ręcznie przepisywać długiego adresu e-mail ani jedenastu znaków numeru telefonu.</p>
<p>Co najlepiej zakodować w QR kodzie na wizytówce?</p>
<ol>
<li><strong>Wizytówka elektroniczna vCard:</strong> po zeskanowaniu telefon od razu wyświetla gotowy kontakt (imię, nazwisko, telefon, e-mail, firmę, stronę www) z przyciskiem „Dodaj do kontaktów”.</li>
<li><strong>Link do dedykowanej strony docelowej lub cennika:</strong> idealne na eventy i <a href="/materialy-reklamowe-na-targi-warszawa/">targi branżowe</a>, gdzie odbiorca od razu przechodzi do katalogu PDF lub kalendarza rezerwacji spotkania.</li>
<li><strong>Pinezka dojazdu w Mapach Google:</strong> bardzo wygodne dla punktów usługowych, gabinetów i sklepów stacjonarnych.</li>
</ol>
<h3>Wymagania techniczne dla kodu QR w druku</h3>
<p>Aby kod QR zawsze zadziałał poprawnie pod każdym oświetleniem, zadbaj o cztery szczegóły:</p>
<ul>
<li><strong>Minimalny rozmiar:</strong> nie drukuj kodu mniejszego niż <strong>15×15 mm</strong> (optymalnie 18×18 mm – 22×22 mm) i zostaw wokół niego minimum 2 mm białego, pustego marginesu (tzw. strefy ciszy).</li>
<li><strong>Wysoki kontrast:</strong> czarny kod na białym lub bardzo jasnym tle działa najszybciej. Unikaj umieszczania białego kodu na jasnych pastelach lub na wzorzystych zdjęciach.</li>
<li><strong>Format wektorowy:</strong> wygeneruj kod QR jako plik SVG, EPS lub PDF i wstaw go bezpośrednio do projektu, nie jako mały zrzut ekranu w JPG.</li>
<li><strong>Druk w czystym kanale czerni (K:100):</strong> gwarantuje idealnie ostre krawędzie kwadracików nawet przy 300 DPI.</li>
</ul>

<h2>Awers i rewers – jak podzielić treści w druku dwustronnym 4+4?</h2>
<p>Zdecydowana większość współczesnych firm wybiera druk dwustronny (4+4), ponieważ przy niewielkiej różnicy w cenie podwaja przestrzeń roboczą. Na <strong>awersie</strong> warto wyeksponować samo logo, nazwę marki i ewentualne hasło przewodnie na czystym tle – wygląda to nowocześnie i wzbudza ciekawość. Cały komplet danych kontaktowych, imię, nazwisko oraz kod QR przenosisz na <strong>rewers</strong>, zapewniając czytelny podział oraz duże światło wokół krawędzi.</p>
<p>Zanim wyślesz plik do produkcji, sprawdź dokładnie <a href="/wymiary-wizytowki-ze-spadem/">wymiary wizytówki ze spadem</a> (w iZebra.pl zalecamy spad 4 mm i min. 3–4 mm bezpiecznego marginesu), zasady doboru fontów w poradniku <a href="/jak-zaprojektowac-wizytowki-ktore-naprawde-zapadaja-w-pamiec-klientom/">jak zaprojektować wizytówki</a> oraz przygotowanie PDF CMYK w instrukcji <a href="/jak-przygotowac-plik-do-druku/">jak przygotować plik do druku</a>. Jeśli zastanawiasz się też nad dotykowym efektem wykończenia na kredzie 350g, przeczytaj artykuły <a href="/wizytowki-soft-touch-czy-mat/">wizytówki soft touch czy mat</a> oraz <a href="/wizytowki-z-zaokraglonymi-rogami/">wizytówki z zaokrąglonymi rogami</a>.</p>
<p>Gotowy układ zamówisz wygodnie online w naszym sklepie: wybierz klasyczne <a href="/produkt/wizytowka/">wizytówki firmowe na kredzie 350g</a> (już od 55 zł za 200 sztuk) lub pilne <a href="/produkt/wizytowki-expres/">wizytówki EXPRESS</a> realizowane tego samego dnia roboczego przy zamówieniu do 12:00. Nie masz czasu składać projektu? Nasze studio graficzne przygotuje kompletny układ z działającym kodem QR już od 50 zł!</p>

<h2>Najczęściej zadawane pytania (FAQ)</h2>
<h3>Czy na wizytówce firmowej trzeba podawać numer NIP i adres zameldowania przy JDG?</h3>
<p>Nie ma takiego obowiązku prawnego – wizytówka jest materiałem marketingowym, nie fakturą ani pismem urzędowym. W jednoosobowej działalności gospodarczej wystarczy nazwa marki, imię i nazwisko, telefon, e-mail i strona internetowa.</p>

<h3>Jaki jest minimalny czytelny rozmiar czcionki na wizytówce?</h3>
<p>Dla danych kontaktowych (telefon, e-mail, adres) bezpieczne minimum to <strong>7–8 pt</strong>, a optymalnie 8,5–10 pt. Imię i nazwisko zwykle ustawia się na 11–14 pt. Drobniejsze przypisy poniżej 6 pt w ciemnym tle mogą stać się nieczytelne.</p>

<h3>Czy kod QR na wizytówce lepiej zrobić jako link do strony czy vCard?</h3>
<p>Jeżeli wręczasz wizytówki głównie podczas spotkań handlowych i networkingu, vCard pozwala klientowi zapisać Twój telefon jednym kliknięciem. Jeśli zaś prowadzisz zapisy online lub chcesz kierować do aktualnego portfolio i promocji, link URL (najlepiej skrócony lub dynamiczny) daje większą elastyczność na przyszłość.</p>

<h3>Gdzie zamówić druk wizytówek z kodem QR z bezpłatnym sprawdzeniem pliku?</h3>
<p>W drukarni online <a href="/drukarnia-ekspresowa-warszawa/">iZebra.pl w Warszawie</a> bezpłatnie sprawdzamy każdy przesłany plik przed produkcją pod kątem spadów, rozdzielczości i ostrości kodu QR, a gotowe karty wysyłamy kurierem DPD, do paczkomatu InPost 24/7 lub wydajemy przy ul. Pełczyńskiego 15/7.</p>
HTML
        ),
    );

    $created_posts = array();

    foreach ( $articles as $art ) {
        $slug = $art['slug'];

        // 1. Utwórz lub zaktualizuj wpis blogowy.
        $existing = get_page_by_path( $slug, OBJECT, 'post' );
        $post_data = array(
            'post_title'   => $art['post_title'],
            'post_name'    => $slug,
            'post_content' => $art['content'],
            'post_status'  => 'publish',
            'post_type'    => 'post',
            'post_author'  => 18,
            'post_category'=> array( 68, 1 ), // Poradnik + Blog
        );

        if ( $existing && isset( $existing->ID ) ) {
            $post_data['ID'] = (int) $existing->ID;
            $post_id = wp_update_post( $post_data, true );
        } else {
            $post_id = wp_insert_post( $post_data, true );
        }

        if ( is_wp_error( $post_id ) ) {
            echo wp_json_encode( array( 'ok' => false, 'error' => $post_id->get_error_message(), 'slug' => $slug ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        // 2. Zaimportuj grafikę wyróżniającą i przypisz _thumbnail_id + alt.
        $attach_id = 0;
        $existing_att = get_posts( array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => 1,
            'meta_key'       => '_iz_seo_asset_key',
            'meta_value'     => $slug,
            'fields'         => 'ids',
        ) );

        if ( ! empty( $existing_att ) ) {
            $attach_id = (int) $existing_att[0];
        } else {
            $src_file = $assets_dir . $art['image_file'];
            if ( file_exists( $src_file ) ) {
                $tmp_file = wp_tempnam( $art['image_file'] );
                if ( $tmp_file && @copy( $src_file, $tmp_file ) ) {
                    $file_array = array(
                        'name'     => $art['image_file'],
                        'tmp_name' => $tmp_file,
                    );
                    $sideload_id = media_handle_sideload( $file_array, $post_id, $art['image_alt'] );
                    if ( ! is_wp_error( $sideload_id ) ) {
                        $attach_id = (int) $sideload_id;
                        update_post_meta( $attach_id, '_iz_seo_asset_key', $slug );
                    } else {
                        @unlink( $tmp_file );
                    }
                }
            }
        }

        if ( $attach_id > 0 ) {
            update_post_meta( $attach_id, '_wp_attachment_image_alt', $art['image_alt'] );
            set_post_thumbnail( $post_id, $attach_id );
        }

        // 3. Ustaw meta-pola Rank Math SEO.
        update_post_meta( $post_id, 'rank_math_focus_keyword', $art['focus_keyword'] );
        update_post_meta( $post_id, 'rank_math_title', $art['seo_title'] );
        update_post_meta( $post_id, 'rank_math_description', $art['seo_desc'] );
        update_post_meta( $post_id, 'rank_math_robots', array( 'index' ) );

        $plain_words = preg_split( '/\s+/u', trim( wp_strip_all_tags( $art['content'] ) ), -1, PREG_SPLIT_NO_EMPTY );

        $created_posts[ $slug ] = array(
            'ID'               => (int) $post_id,
            'post_title'       => $art['post_title'],
            'slug'             => $slug,
            'permalink'        => get_permalink( $post_id ),
            'word_count'       => is_array( $plain_words ) ? count( $plain_words ) : 0,
            'focus_keyword'    => $art['focus_keyword'],
            'rank_math_title'  => $art['seo_title'],
            'rank_math_desc'   => $art['seo_desc'],
            'thumbnail_id'     => $attach_id,
            'thumbnail_url'    => $attach_id > 0 ? wp_get_attachment_url( $attach_id ) : '',
            'thumbnail_alt'    => $art['image_alt'],
        );
    }

    // 4. Pełne linkowanie obustronne w KAŻDYM istniejącym wcześniej wpisie na blogu.
    $new_ids = array();
    foreach ( $created_posts as $cp ) {
        $new_ids[] = (int) $cp['ID'];
    }

    $existing_posts = get_posts( array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'post__not_in'   => $new_ids,
        'orderby'        => 'ID',
        'order'          => 'ASC',
    ) );

    $updated_existing = array();
    $skipped_existing = array();

    foreach ( $existing_posts as $ep ) {
        $content = (string) $ep->post_content;
        if ( strpos( $content, 'iz-related-wizytowki' ) !== false ) {
            $skipped_existing[] = (int) $ep->ID;
            continue;
        }

        $links_to_add = array();
        $link_defs = array(
            array(
                'url'    => '/wymiary-wizytowki-ze-spadem/',
                'anchor' => 'Wymiary wizytówki ze spadem – 90×50 czy 85×55 mm',
                'desc'   => 'sprawdź dokładny wymiar brutto, margines bezpieczny oraz ustawienia PDF CMYK.',
            ),
            array(
                'url'    => '/wizytowki-soft-touch-czy-mat/',
                'anchor' => 'Wizytówki soft touch czy mat – porównanie laminatów',
                'desc'   => 'zobacz różnice między aksamitną folią Soft Touch a klasycznym matem na kredzie 350g.',
            ),
            array(
                'url'    => '/wizytowki-z-zaokraglonymi-rogami/',
                'anchor' => 'Wizytówki z zaokrąglonymi rogami',
                'desc'   => 'dowiedz się, dlaczego zaokrąglone narożniki zwiększają trwałość kart i wyróżniają markę.',
            ),
            array(
                'url'    => '/co-powinno-byc-na-wizytowce-firmowej/',
                'anchor' => 'Co powinno być na wizytówce firmowej i jak dodać kod QR',
                'desc'   => 'gotowa checklista danych kontaktowych oraz wskazówki do druku kodu vCard.',
            ),
        );

        foreach ( $link_defs as $ld ) {
            if ( strpos( $content, $ld['url'] ) === false ) {
                $links_to_add[] = $ld;
            }
        }

        if ( empty( $links_to_add ) ) {
            $skipped_existing[] = (int) $ep->ID;
            continue;
        }

        $items_html = '';
        foreach ( $links_to_add as $ld ) {
            $items_html .= '<li><a href="' . esc_attr( $ld['url'] ) . '"><strong>' . esc_html( $ld['anchor'] ) . '</strong></a> – ' . esc_html( $ld['desc'] ) . "</li>\n";
        }

        $is_gutenberg = ( strpos( $content, '<!-- wp:' ) !== false );
        if ( $is_gutenberg ) {
            $append_block = "\n\n<!-- wp:html -->\n"
                . '<div class="iz-related-wizytowki">' . "\n"
                . '<h3>Zobacz także – powiązane poradniki o wizytówkach</h3>' . "\n"
                . '<p>Planujesz zamówić <a href="/produkt/wizytowka/"><strong>wizytówki firmowe na kredzie 350g</strong></a> lub pilne <a href="/produkt/wizytowki-expres/"><strong>wizytówki EXPRESS</strong></a>? Sprawdź nasze najnowsze poradniki:</p>' . "\n"
                . '<ul>' . "\n" . $items_html . '</ul>' . "\n"
                . '</div>' . "\n"
                . '<!-- /wp:html -->';
        } else {
            $append_block = "\n\n"
                . '<div class="iz-related-wizytowki">' . "\n"
                . '<h3>Zobacz także – powiązane poradniki o wizytówkach</h3>' . "\n"
                . '<p>Planujesz zamówić <a href="/produkt/wizytowka/"><strong>wizytówki firmowe na kredzie 350g</strong></a> lub pilne <a href="/produkt/wizytowki-expres/"><strong>wizytówki EXPRESS</strong></a>? Sprawdź nasze najnowsze poradniki:</p>' . "\n"
                . '<ul>' . "\n" . $items_html . '</ul>' . "\n"
                . '</div>';
        }

        $res = wp_update_post( array(
            'ID'           => (int) $ep->ID,
            'post_content' => $content . $append_block,
        ), true );

        if ( ! is_wp_error( $res ) ) {
            $updated_existing[] = array(
                'ID'        => (int) $ep->ID,
                'permalink' => get_permalink( $ep->ID ),
                'added'     => count( $links_to_add ),
            );
        }
    }

    // 5. Czyszczenie cache (Autoptimize, WP Fastest Cache, WP Object Cache).
    if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
        autoptimizeCache::clearall();
    }
    if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
        $GLOBALS['wp_fastest_cache']->deleteCache( true );
    } elseif ( function_exists( 'wpfc_clear_all_cache' ) ) {
        wpfc_clear_all_cache( true );
    }
    if ( function_exists( 'wp_cache_flush' ) ) {
        wp_cache_flush();
    }

    $summary = array(
        'done'                   => true,
        'published_at'           => current_time( 'mysql' ),
        'created_posts'          => array_values( $created_posts ),
        'updated_existing_count' => count( $updated_existing ),
        'updated_existing'       => $updated_existing,
        'skipped_existing_count' => count( $skipped_existing ),
    );

    update_option( 'iz_seo_posts_published_v1', $summary, false );

    echo wp_json_encode(
        array(
            'ok'     => true,
            'cached' => false,
            'result' => $summary,
        ),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
    );
    exit;
}, 20 );
