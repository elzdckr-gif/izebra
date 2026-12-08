# Codzienna Automatyzacja Publikacji SEO — iZebra.pl (3 wpisy dziennie: 10:00, 13:00, 15:00 + Kolejka Outbox i Catch-up)

System publikuje **3 unikalne artykuły dziennie** w 3 niezależnych oknach czasowych (strefa `Europe/Warsaw`), przy czym **każde uruchomienie publikuje 1 kompletny artykuł** z realistycznym mockupem graficznym, pełnym linkowaniem obustronnym oraz buforem kolejki `seo-automation/outbox-queue/`:
- **Slot 1 (`10:00`) — `guide`:** wpis poradnikowo-produktowy (rotacja produktów z `products` i tematów `guide_topics` w `seo-automation/matrix.json`).
- **Slot 2 (`13:00`) — `local`:** wpis lokalny produkt + miasto dla kolejnego z 25 miast w `cities` (anty-doorway: konkretne dzielnice/wydarzenia/branże lokalne + czas dostawy InPost Paczkomat 24/7 i kurierem DPD z Warszawy).
- **Slot 3 (`15:00`) — `specialist`:** wpis specjalistyczny / porównawczy z `specialist_topics` (gramatury papierów, uszlachetnienia soft touch/mat/błysk, spady 4 mm / CMYK / DTP, lub porównanie produktów).

---

## Niezawodna kolejka wysyłki (`outbox-queue/`) i automatyczny catch-up

1. **Zapis przed wysyłką:** każde wywołanie `publish_batch.ps1 -Action publish` najpierw optymalizuje grafikę do max `1200 px` (base64) i zapisuje kompletną, samowystarczalną paczkę JSON w `seo-automation/outbox-queue/pending/`.
2. **Odporność na brak internetu / HTTP 5xx:** jeśli wysyłka nie powiedzie się (offline, timeout, błąd 5xx), paczka **nie jest usuwana** — pozostaje w `outbox-queue/pending/`. Po otrzymaniu `HTTP 200` paczka jest przenoszona do `outbox-queue/sent/`, a wpis i rotacja dopisywane są bez duplikatów do `matrix.json`.
3. **Nadrabianie po restarcie (`-Action catchup`):** zadanie Windows Task Scheduler `iZebra-SEO-Catchup` uruchamia się automatycznie po zalogowaniu (z opóźnieniem 45 s), najpierw dosyła zaległe paczki z `outbox-queue/pending/`, a następnie sprawdza czy bieżący dzień ma zaległe sloty (`10:00`, `13:00`, `15:00`), pilnując limitu maksymalnie **3 wpisów dziennie**.

---

## Wspólne zasady dla każdego uruchomienia (10:00, 13:00, 15:00)
1. **Opróżnienie kolejki zaległych paczek (`flush_queue`):** jako pierwszy krok uruchom `powershell -ExecutionPolicy Bypass -File "f:\github izebra\seo-automation\publish_batch.ps1" -Action flush_queue`, aby przed nowym wpisem dosłać ewentualne paczki zalegające w `seo-automation/outbox-queue/pending/`.
2. **Audyt anty-kanibalizacyjny:** uruchom `powershell -ExecutionPolicy Bypass -File "f:\github izebra\seo-automation\publish_batch.ps1" -Action audit` i odczytaj `seo-automation/audit-latest.tmp.json`. Wyklucz wszystkie frazy z `occupied_keywords_normalized`.
3. **Wybór tematu z `seo-automation/matrix.json`:** odczytaj `rotation_state` oraz `published_log`, aby nigdy nie powtórzyć tej samej kombinacji `(produkt, miasto, focus_keyword)`.
4. **Analiza podpowiedzi Google / konkurencji:** użyj `search_web` dla wybranego produktu/miasta/tematu, aby dobrać naturalną główną frazę long-tail, 2–3 frazy dodatkowe oraz rzeczywiste pytania użytkowników do sekcji FAQ.
5. **Realistyczna grafika wyróżniająca (mockup z polskimi tekstami):**
   - Użyj subagenta `image-generator`, aby stworzyć **fotorealistyczny mockup gotowych wydruków poligraficznych** (wizytówek, ulotek, dyplomów, naklejek, banerów, teczek lub plakatów) leżących na biurku/stole projektowym z naturalnym światłocieniem i widoczną fakturą papieru.
   - **Obowiązkowe elementy na wydruku:** czytelne, realistyczne **polskie przykładowe teksty i dane firmowe** dopasowane do produktu, branży i miasta z artykułu (fikcyjne imię i nazwisko lub firma, numer telefonu, adres www, ewentualnie kod QR, oznaczenia formatu np. `90×50 mm`, `spad 4 mm` lub wyraźne hasło reklamowe). **Nie generuj pustych kartoników ani losowych zniekształconych znaków.**
   - Wskaż wygenerowany plik w JSON w `image.local_path` (skrypt `publish_batch.ps1` zoptymalizuje go do max `1200 px` JPG, zapisze w `outbox-queue/pending/` i zakoduje do base64) oraz ustaw `image.alt` z główną frazą kluczową.
6. **Treść artykułu (900–1200 słów, czysty HTML bez H1 w `content`):**
   - Fraza główna w `post_title` (H1), slugu URL (`slug`), `seo_title` (50–60 zn.), `seo_desc` (145–158 zn.), w pierwszych 100 słowach, w jednym z śródtytułów `<h2>` oraz w `image.alt`.
   - Dokładne parametry iZebra.pl z `matrix.json`: gramatury, formaty, spad **4 mm**, CMYK **300 DPI**, krzywe, tryb EXPRESS do godz. **12:00**, dostawa Kurier DPD / InPost Paczkomat 24/7 / odbiór w Warszawie przy ul. Pełczyńskiego 15/7.
   - Sekcja FAQ (3–4 pytania `<h3>` + wyczerpujące odpowiedzi `<p>`).
   - Linkowanie wewnętrzne: 2–3 naturalne linki do istniejących wpisów blogowych z audytu + 1–2 linki sprzedażowe do kart produktów (`/produkt/.../`).
7. **Publikacja przez kolejkę i weryfikacja:**
   - Zapisz plik `seo-automation/batch.tmp.json` (`articles: [ ... ]` z polami `meta_product_slug`, `meta_city`, `meta_type`, `post_title`, `slug`, `focus_keyword`, `seo_title`, `seo_desc`, `related_match`, `content`, `image: { local_path, alt }`).
   - Uruchom `powershell -ExecutionPolicy Bypass -File "f:\github izebra\seo-automation\publish_batch.ps1" -Action publish -Slot <guide|local|specialist> -PayloadFile "f:\github izebra\seo-automation\batch.tmp.json"`.
   - Usuń `seo-automation/*.tmp.json` i potwierdź status `HTTP 200` nowego adresu URL oraz grafiki (w razie chwilowego błędu sieci paczka zostaje w `outbox-queue/pending/` do automatycznego dosłania).

---

## Gotowe komendy do wklejenia w zakładkę Automations

### Slot 1 — 10:00 (`CRON_TZ=Europe/Warsaw 0 10 * * *`) — Wpis poradnikowo-produktowy
```text
Wykonaj poranną publikację (slot 10:00 - guide) 1 nowego wpisu poradnikowo-produktowego na blogu iZebra.pl zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue (opróżnij ewentualne zaległe paczki w outbox-queue/pending/), wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejny produkt i temat z guide_topics w seo-automation/matrix.json bez kanibalizacji i duplikatów, sprawdź frazy long-tail przez search_web, wygeneruj realistyczny mockup wydruku poligraficznego z czytelnymi polskimi danymi firmowymi/formatowymi przez image-generator, napisz artykuł ekspercki 900-1200 słów z parametrami iZebra.pl, FAQ i linkowaniem wewnętrznym, opublikuj przez publish_batch.ps1 -Action publish -Slot guide -PayloadFile ... (kolejka outbox-queue) i potwierdź HTTP 200 nowego URL oraz grafiki.
```

### Slot 2 — 13:00 (`CRON_TZ=Europe/Warsaw 0 13 * * *`) — Wpis lokalny dla kolejnego miasta
```text
Wykonaj południową publikację (slot 13:00 - local) 1 nowego wpisu lokalnego produkt + miasto na blogu iZebra.pl zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue (opróżnij ewentualne zaległe paczki w outbox-queue/pending/), wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejne miasto z 25 miast oraz produkt z seo-automation/matrix.json bez powtórzeń, zbadaj lokalne frazy przez search_web, wygeneruj realistyczny mockup gotowego wydruku z polską fikcyjną firmą osadzoną w tym mieście przez image-generator, napisz unikalny artykuł anty-doorway 900-1200 słów (konkretne lokalne zastosowania, dzielnice/eventy, czas dostawy InPost/DPD z Warszawy, parametry iZebra.pl, FAQ, linkowanie wewnętrzne), opublikuj przez publish_batch.ps1 -Action publish -Slot local -PayloadFile ... (kolejka outbox-queue) i potwierdź HTTP 200.
```

### Slot 3 — 15:00 (`CRON_TZ=Europe/Warsaw 0 15 * * *`) — Wpis specjalistyczny / porównawczy
```text
Wykonaj popołudniową publikację (slot 15:00 - specialist) 1 nowego wpisu specjalistycznego/porównawczego na blogu iZebra.pl zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue (opróżnij ewentualne zaległe paczki w outbox-queue/pending/), wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejny temat z specialist_topics w seo-automation/matrix.json bez kanibalizacji fraz, zweryfikuj pytania użytkowników przez search_web, wygeneruj realistyczny mockup poligraficzny prezentujący omawiane papiery/uszlachetnienia/parametry druku z czytelnymi polskimi napisami przez image-generator, napisz ekspercki poradnik porównawczy 900-1200 słów z tabelą, FAQ i linkowaniem wewnętrznym, opublikuj przez publish_batch.ps1 -Action publish -Slot specialist -PayloadFile ... (kolejka outbox-queue) i potwierdź HTTP 200.
```
