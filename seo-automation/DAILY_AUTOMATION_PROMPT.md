# Codzienna Automatyzacja Publikacji SEO — iZebra.pl (3 wpisy dziennie: 10:00, 13:00, 15:00 + E-E-A-T, Rotacja A/B/C/D, Outbox Queue i Indeksacja)

System publikuje **3 unikalne artykuły eksperckie dziennie** w 3 niezależnych oknach czasowych (strefa `Europe/Warsaw`), przy czym **każde uruchomienie publikuje 1 kompletny artykuł** spełniający standard **Google E-E-A-T** (*Experience, Expertise, Authoritativeness, Trustworthiness*), ochronę przed schematycznością (**Scaled Content Abuse**), buforowanie w kolejce `seo-automation/outbox-queue/` oraz natychmiastowe zgłaszanie nowego adresu do indeksacji (Rank Math Sitemap / Instant Indexing IndexNow):

- **Slot 1 (`10:00`) — `guide`:** wpis poradnikowo-produktowy (rotacja produktów z `products` i tematów `guide_topics` w `seo-automation/matrix.json`).
- **Slot 2 (`13:00`) — `local`:** wpis lokalny produkt + miasto dla kolejnego z 25 miast w `cities` (anty-doorway: konkretne dzielnice/wydarzenia/branże lokalne + czas dostawy InPost Paczkomat 24/7 i kurierem DPD z Warszawy).
- **Slot 3 (`15:00`) — `specialist`:** wpis specjalistyczny / porównawczy z `specialist_topics` (gramatury papierów, uszlachetnienia soft touch/mat/błysk, spady 4 mm / CMYK / DTP, lub porównanie produktów).

---

## Standard jakości Google E-E-A-T i styl polskiego drukarza (OBOWIĄZKOWE)

1. **Autentyczne doświadczenie drukarni („Z praktyki drukarni iZebra”):**
   - Każdy artykuł MUSI zawierać wyróżniony blok praktyczny (`<div class="iz-dtp-tip">...</div>` lub sekcję z nagłówkiem w stylu **„Wskazówka z naszej drukarni w Warszawie”** / **„Najczęstszy błąd klientów przy tym produkcie”**).
   - Opisuj wyłącznie realne przypadki z przygotowalni DTP przy ul. Pełczyńskiego 15/7: np. **brak spadu 3–4 mm przy eksporcie PDF z Canvy**, **ważny tekst lub logo umieszczone zbyt blisko linii cięcia (< 3 mm)**, **czcionki niezamienione na krzywe**, **pliki zapisane w RGB zamiast CMYK (przekłamanie czerni i granatów)** albo **dobór zbyt niskiej gramatury papieru pod dwustronny druk apli**.
2. **Konkretne liczby, warianty i logistyka dostawy:**
   - Zamiast ogólników umieszczaj twarde dane i **tabelę HTML `<table>`** dopasowaną do produktu: np. **Standard (2–3 dni robocze) vs Express (wysyłka tego samego dnia do godz. 12:00)**, **Kreda Mat 350g vs Folia Soft Touch vs Folia Błysk**, progi nakładów (**100 / 250 / 500 / 1000 szt.**), dokładne wymiary ze spadem `4 mm` i rozdzielczość `300 DPI`.
   - Podawaj realną logistykę wysyłki z Warszawy: **Paczkomaty InPost 24/7**, **kurier DPD (1–2 dni robocze do wskazanego miasta)** oraz odbiór osobisty w Warszawie.
3. **Język polskiego drukarza / doradcy klienta — ZAKAZ frazesów AI, cyrylicy i błędnego HTML:**
   - Pisz rzeczowo, konkretnie, z perspektywy praktyka, który codziennie sprawdza pliki produkcyjne i rozmawia z klientami.
   - **Zabronione puste wstępy i zwroty charakterystyczne dla AI:** *„W dzisiejszym dynamicznym świecie biznesu…”*, *„W erze cyfryzacji…”*, *„Współczesny rynek wymaga…”*, *„Podsumowując…”*, *„Reasumując…”*, *„Nie ulega wątpliwości, że…”*, *„Kluczową rolę odgrywa…”*, *„Warto również pamiętać, że…”*. Zaczynaj wstęp bezpośrednio od konkretnego problemu poligraficznego, kosztu błędu lub sytuacji klienta.
   - **Czysty język polski i zbilansowany HTML:** bezwzględny zakaz wtrąceń cyrylicy (np. zawsze `wektory`, nigdy `векторы`); każdy otwarty `<div>` musi mieć dokładnie jedno zamknięcie `</div>` (bez nadmiarowych `</div>`, `</article>`, `</main>`).

---

## Rotacja 4 układów artykułów (ochrona przed szablonowością A / B / C / D)

Przed napisaniem artykułu sprawdź pole `layout` w ostatnich wpisach z `published_log` w `seo-automation/matrix.json` i **wybierz układ inny niż w poprzednim wpisie**, rotując w cyklu `A -> B -> C -> D` (oraz zapisz wybraną literę w `meta_layout`):

- **Układ A — Poradnik + Checklista DTP:**
  1. Konkretny wstęp z praktyki (bez ogólników AI)
  2. Poradnik krok po kroku (`<h2>`)
  3. Blok *„Wskazówka z naszej drukarni w Warszawie”*
  4. Checklista przed wysłaniem pliku do druku (lista `<ul>` z parametrami iZebra.pl) + progi nakładów `100 / 250 / 500 / 1000 szt.`
  5. FAQ (`<h3>` + `<p>`) i linkowanie wewnętrzne
- **Układ B — Porównanie wariantów + 3 branże:**
  1. Wstęp problemowy (kiedy przepłacamy lub wybieramy zły papier/finish)
  2. Tabela porównawcza wariantów (`<table>`: np. Kreda Mat 350g vs Folia Soft Touch vs Folia Błysk lub Standard vs Express)
  3. Rekomendacje dla **3 konkretnych branż** (np. gastronomia, nieruchomości/kancelaria, beauty/medycyna)
  4. Blok *„Najczęstszy błąd klientów przy tym produkcie”* + logistyka InPost/DPD
  5. FAQ i linkowanie wewnętrzne
- **Układ C — Scenariusz lokalny / Case study + Logistyka:**
  1. Wstęp osadzony w realiach danego miasta lub konkretnego wydarzenia/zastosowania (bez sztucznego powtarzania nazwy miasta)
  2. Case study lokalne / 2–3 realne scenariusze firm i wydarzeń (konkretne dzielnice, centra biznesowe, targi lub ulice handlowe)
  3. Blok *„Z praktyki drukarni iZebra”* (najczęstszy problem DTP przy pilnych zleceniach) + tabela wariantów/nakładów
  4. Logistyka dostawy z Warszawy (InPost Paczkomat / DPD 1–2 dni robocze, Express do 12:00)
  5. FAQ i linkowanie wewnętrzne
- **Układ D — Błędy „Przed vs Po” + Specyfikacja techniczna:**
  1. Bezpośredni wstęp o tym, co najczęściej odrzuca przygotowalnia DTP przed drukiem
  2. Zestawienie najczęstszych błędów **„Przed poprawką vs Po poprawce”** (Canva / PDF / spady 4 mm / CMYK / krzywe / margines cięcia) w formie tabeli lub kontrastowych bloków
  3. Blok *„Wskazówka z naszej drukarni w Warszawie”*
  4. Pełna specyfikacja techniczna i progi nakładów w iZebra.pl + dostawa InPost/DPD
  5. FAQ i linkowanie wewnętrzne

---

## Niezawodna kolejka wysyłki (`outbox-queue/`), Catch-up i Indeksacja

1. **Zapis przed wysyłką:** `publish_batch.ps1 -Action publish` optymalizuje obraz (`<= 1200 px` JPEG `base64`) i zapisuje kompletną paczkę JSON w `seo-automation/outbox-queue/pending/` przed próbą wysyłki.
2. **Odporność na brak internetu / HTTP 5xx:** w razie błędu sieci lub `5xx` paczka zostaje w `pending/`. Po `HTTP 200` trafia do `outbox-queue/sent/`, a wpis i pole `layout` zapisują się bez duplikatów w `matrix.json`.
3. **Automatyczne zgłaszanie do indeksacji (`iz-auto-publisher.php`):** po każdym `publish_batch` serwer automatycznie czyści cache sitemap Rank Math, wywołuje `rank_math/sitemap/hit_index`, zgłasza nowy URL przez Rank Math Instant Indexing / IndexNow (jeśli aktywne) i odświeża/pinguje mapę `sitemap_index.xml`.
4. **Nadrabianie po restarcie (`-Action catchup`):** zadanie Windows Task Scheduler `iZebra-SEO-Catchup` uruchamia się po zalogowaniu (opóźnienie 45 s), najpierw opróżnia `pending/`, a potem nadrabia pominięte sloty z dzisiejszego dnia (maks. 3 wpisy/dzień).

---

## Wspólne kroki dla każdego uruchomienia (10:00, 13:00, 15:00)

1. **Opróżnienie kolejki zaległych paczek (`flush_queue`):** uruchom `powershell -ExecutionPolicy Bypass -File "f:\github izebra\seo-automation\publish_batch.ps1" -Action flush_queue`.
2. **Audyt anty-kanibalizacyjny:** uruchom `powershell -ExecutionPolicy Bypass -File "f:\github izebra\seo-automation\publish_batch.ps1" -Action audit` i odczytaj `seo-automation/audit-latest.tmp.json`. Wyklucz wszystkie frazy z `occupied_keywords_normalized`.
3. **Wybór tematu i układu (`A/B/C/D`):** odczytaj `rotation_state` oraz ostatnie wpisy w `published_log` w `seo-automation/matrix.json`, żeby uniknąć powtórzeń `(produkt, miasto, focus_keyword)` oraz kolejno po sobie następującego identycznego `layout`.
4. **Analiza podpowiedzi Google / konkurencji:** użyj `search_web` dla wybranego produktu/miasta/tematu, aby dobrać naturalną frazę long-tail, 2–3 frazy dodatkowe i pytania do FAQ.
5. **Realistyczna grafika wyróżniająca (mockup z polskimi tekstami):**
   - Użyj `image-generator`, aby stworzyć **fotorealistyczny mockup gotowych wydruków poligraficznych** leżących na biurku projektowym.
   - **Obowiązkowe elementy:** czytelne, realistyczne **polskie przykładowe teksty i dane firmowe** (fikcyjna firma z odpowiedniego miasta/branży, telefon, adres www, ewentualnie kod QR lub oznaczenia `90×50 mm`, `spad 4 mm`). **Zakaz pustych kartoników i zniekształconych znaków.**
6. **Treść artykułu (`900–1200` słów, czysty HTML bez `<h1>` w `content`):**
   - Fraza główna w `post_title`, `slug`, `seo_title` (50–60 zn.), `seo_desc` (145–158 zn.), w pierwszych 100 słowach, w jednym `<h2>` oraz w `image.alt`.
   - Zachowaj wybrany układ (**A / B / C / D**), blok praktyczny DTP z drukarni przy ul. Pełczyńskiego 15/7, tabelę porównawczą / nakłady, logistykę InPost/DPD, 3–4 pytania FAQ (`<h3>` + `<p>`), 2–3 linki do wpisów z audytu i 1–2 linki do produktów (`/produkt/.../`).
7. **Publikacja i weryfikacja:**
   - Zapisz `seo-automation/batch.tmp.json` (`articles: [ ... ]` z polami `meta_product_slug`, `meta_city`, `meta_type`, `meta_layout`, `post_title`, `slug`, `focus_keyword`, `seo_title`, `seo_desc`, `related_match`, `content`, `image: { local_path, alt }`).
   - Uruchom `powershell -ExecutionPolicy Bypass -File "f:\github izebra\seo-automation\publish_batch.ps1" -Action publish -Slot <guide|local|specialist> -PayloadFile "f:\github izebra\seo-automation\batch.tmp.json"`.
   - Usuń `seo-automation/*.tmp.json` i potwierdź `HTTP 200` nowego URL, grafiki oraz sekcję `indexing` z odpowiedzi serwera.

---

## Gotowe komendy do wklejenia w zakładkę Automations

### Slot 1 — 10:00 (`CRON_TZ=Europe/Warsaw 0 10 * * *`) — Wpis poradnikowo-produktowy
```text
Wykonaj publikację slotu 10:00 (guide) zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue, wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejny produkt i temat z guide_topics oraz kolejny układ z rotacji A/B/C/D (inny niż w poprzednim wpisie), sprawdź frazy przez search_web, wygeneruj realistyczny mockup wydruku z czytelnym polskim tekstem przez image-generator, napisz ekspercki artykuł E-E-A-T (900-1200 słów, blok „Z praktyki drukarni iZebra”, konkretne liczby/nakłady, tabela wariantów, zero frazesów AI), zapisz z meta_layout i opublikuj przez publish_batch.ps1 -Action publish -Slot guide -PayloadFile ..., potwierdzając HTTP 200 oraz raport indeksacji.
```

### Slot 2 — 13:00 (`CRON_TZ=Europe/Warsaw 0 13 * * *`) — Wpis lokalny dla kolejnego miasta
```text
Wykonaj publikację slotu 13:00 (local) zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue, wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejne miasto z 25 miast i produkt z matrix.json oraz kolejny układ z rotacji A/B/C/D (preferuj C lub inny niż w poprzednim wpisie), zbadaj lokalne frazy przez search_web, wygeneruj realistyczny mockup wydruku z polską fikcyjną firmą osadzoną w tym mieście przez image-generator, napisz unikalny artykuł anty-doorway E-E-A-T (900-1200 słów, wskazówka DTP z drukarni w Warszawie, konkretne dzielnice/eventy, czas dostawy InPost/DPD z Warszawy, nakłady i tabela porównawcza, zero frazesów AI), zapisz z meta_layout i opublikuj przez publish_batch.ps1 -Action publish -Slot local -PayloadFile ..., potwierdzając HTTP 200.
```

### Slot 3 — 15:00 (`CRON_TZ=Europe/Warsaw 0 15 * * *`) — Wpis specjalistyczny / porównawczy
```text
Wykonaj publikację slotu 15:00 (specialist) zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue, wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejny temat z specialist_topics w matrix.json oraz kolejny układ z rotacji A/B/C/D (preferuj B lub D, inny niż w poprzednim wpisie), zweryfikuj pytania przez search_web, wygeneruj realistyczny mockup poligraficzny z czytelnymi polskimi napisami przez image-generator, napisz ekspercki artykuł E-E-A-T (900-1200 słów, prawdziwe case z przygotowalni DTP drukarni iZebra, tabela parametrów/gramatur/nakładów, zero frazesów AI), zapisz z meta_layout i opublikuj przez publish_batch.ps1 -Action publish -Slot specialist -PayloadFile ..., potwierdzając HTTP 200.
```
