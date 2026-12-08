# Codzienna Automatyzacja Publikacji SEO — iZebra.pl (2 wpisy dziennie)

## Konfiguracja w zakładce Automations w Antigravity
- **Częstotliwość (Cadence):** Codziennie o `09:00` (`CRON_TZ=Europe/Warsaw 0 9 * * *`)
- **Workspace:** `f:\github izebra`
- **Wymagane uprawnienia:** dostęp do `f:\github izebra`, narzędzie `search_web`, subagent `image-generator` oraz uruchamianie `seo-automation/publish_batch.ps1` (z `BypassSandbox: true` przy wywołaniu sieciowym do `izebra.pl`).

---

## Gotowy prompt do wklejenia w Automations

```text
Wykonaj dzisiejszą publikację 2 nowych wpisów SEO na blogu iZebra.pl według procedury z seo-automation/:

1. Pobierz aktualny audyt zajętych fraz z serwera:
   Uruchom `powershell -ExecutionPolicy Bypass -File "f:\github izebra\seo-automation\publish_batch.ps1" -Action audit` i odczytaj plik `seo-automation/audit-latest.tmp.json`.

2. Wybierz kolejne tematy z `seo-automation/matrix.json`:
   - Sprawdź `rotation_state`, `products`, `cities`, `guide_topics` oraz `published_log`, aby nigdy nie powtórzyć kombinacji (produkt + miasto + fraza kluczowa) ani żadnej frazy z `occupied_keywords_normalized`.
   - Artykuł 1 (poradnikowo-produktowy): kolejny temat z `guide_topics` lub unikalny temat poradnikowy dla kolejnego produktu.
   - Artykuł 2 (lokalno-produktowy, anty-doorway): połączenie kolejnego produktu z kolejnym miastem z `cities` (np. ulotki/naklejki/banery/dyplomy/bilety + miasto).

3. Zbadaj aktualne zapytania w Google:
   - Użyj `search_web` dla obu wybranych tematów, aby dobrać naturalne frazy long-tail i pytania użytkowników (FAQ), które nie występują jeszcze w `occupied_keywords_normalized`.

4. Wygeneruj 2 unikalne grafiki wyróżniające:
   - Użyj subagenta `image-generator` (fotorealistyczna stylistyka nowoczesnej poligrafii, zero zniekształconych napisów na obrazach).
   - Zapisz ścieżki plików i wskaż je w JSON w polu `image.local_path` (skrypt `publish_batch.ps1` automatycznie zmniejszy je do max 1200 px i zakoduje do base64).

5. Napisz 2 eksperckie artykuły (każdy 900–1200 słów, czysty HTML bez powielonego H1 w treści):
   - Zasady SEO Rank Math: główna fraza kluczowa w H1 (`post_title`), slugu, `seo_title` (50–60 zn.), `seo_desc` (145–158 zn.), w pierwszych 100 słowach, w jednym z H2 oraz w `image.alt`.
   - Konkretne dane iZebra.pl z `matrix.json`: właściwe gramatury, formaty, spad 4 mm, CMYK 300 DPI, realizacja EXPRESS do 12:00, dostawa DPD/InPost 24/7.
   - Zasada anty-doorway dla artykułu lokalnego: dodaj konkretne, realne zastosowania w danym mieście (dzielnice biznesowe, eventy, handel/usługi, branże dominujące lokalnie) i unikalną sekcję FAQ (3–4 pytania).
   - Linkowanie wewnętrzne: w każdym artykule wpleć 2–3 linki do istniejących wpisów z audytu, link wzajemny między nowymi artykułami oraz 1–2 linki do kart produktów (np. `/produkt/ulotki/`, `/produkt/wizytowka/`).

6. Wyślij paczkę i zweryfikuj wynik:
   - Zapisz paczkę JSON do pliku tymczasowego `seo-automation/batch.tmp.json` (z polami `meta_product_slug`, `meta_city`, `meta_type`, `post_title`, `slug`, `focus_keyword`, `seo_title`, `seo_desc`, `related_match`, `content`, `image: { local_path, alt }`).
   - Uruchom `powershell -ExecutionPolicy Bypass -File "f:\github izebra\seo-automation\publish_batch.ps1" -Action publish -PayloadFile "f:\github izebra\seo-automation\batch.tmp.json"`.
   - Usuń pliki `.tmp.json`, upewnij się, że oba nowe URL-e zwracają HTTP 200 i zapisz w raporcie ID opublikowanych wpisów, URL-e oraz zaktualizowane indeksy w `seo-automation/matrix.json`.
```
