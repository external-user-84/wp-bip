# WP BIP – motyw Biuletynu Informacji Publicznej dla WordPressa

Motyw klasyczny bez motywu nadrzędnego (Bootstrap 5.3.8, SCSS, esbuild). Wszystkie funkcje BIP są wbudowane – **nie wymaga żadnych wtyczek**.

- Strona projektu i dokumentacja: [bip.com.pl](https://bip.com.pl/)
- **Gotowy motyw do instalacji:** [bip.com.pl/pobierz](https://bip.com.pl/pobierz/). To repozytorium zawiera źródła –
  przycisk „Download ZIP” na GitHubie daje kod bez zbudowanych stylów i bibliotek PDF, więc taki plik nie nadaje się
  do wgrania w WordPressie (trzeba go najpierw zbudować, patrz [Praca z repozytorium](#praca-z-repozytorium)).
- Wymagania: WordPress 6.4+, PHP 8.1+.
- Lista zmian: [`theme/readme.txt`](theme/readme.txt).
- Luki bezpieczeństwa proszę zgłaszać na kontakt@bip.com.pl, nie w publicznych zgłoszeniach.

## Funkcje

| Obszar | Co robi | Podstawa |
|---|---|---|
| Układ | znak BIP; stałe menu w pasku górnym nagłówka (bip.gov.pl, strona podmiotu, mapa strony) i w stopce (opublikowane strony wymagane) budowane przez motyw; menu podmiotowe i przedmiotowe z WordPressa – działy bez opublikowanych dokumentów (np. rok, który się jeszcze nie zaczął) są w nich ukryte, puste grupy także (filtr `wp_bip_hide_empty_menu_terms`); wyszukiwarka | rozp. MSWiA z 18.01.2007 r. §10–11 |
| Metryczka | podmiot, osoba wytwarzająca / odpowiedzialna, osoba wprowadzająca, data wytworzenia i udostępnienia, ostatnia zmiana, licznik odwiedzin (ta sama informacja z jednego adresu – raz na godzinę, bez zapisu IP); publikacja bez kompletu danych jest wstrzymywana (szkic + komunikat) | art. 8 u.d.i.p. |
| Rejestr zmian | rewizje WordPressa z zakresem zmiany (treść / załączniki / metryczka), wersje archiwalne `?rev=ID` (tylko rewizje danego, opublikowanego dokumentu) | art. 8 u.d.i.p., §16 |
| Załączniki | lista plików z formatem i rozmiarem, wersjonowana razem z dokumentem; kolejność przyciskami lub przeciąganiem (sama kolejność nie tworzy wersji); opcjonalnie (domyślnie włączone) wymuszone pobieranie – atrybut `download` z nazwą załącznika i nagłówek `Content-Disposition: attachment` w `uploads/.htaccess` (dokumenty, arkusze, archiwa, audio/wideo; obrazy bez zmian) | WCAG 2.5.7 |
| PDF | generowany na serwerze (mPDF, DejaVu Sans; bez pobierania adresów z treści, jedno generowanie naraz, plik usuwany po wycofaniu dokumentu): tekst do zaznaczania, zakładki, numeracja stron, metryczka; lista załączników bez adresów plików; przy opcji pobierania zapisywany na dysk (`Content-Disposition: attachment`); cache w `uploads/wp-bip-pdf/` (unieważniany po zmianie szablonu PDF) | – |
| Druk | arkusz `@media print`: dokument + metryczka + „Wydruk z dnia … pochodzi ze strony …”; załączniki bez adresów plików | §7 ust. 2 |
| Dziennik zdarzeń | logowania, nieudane logowania, odmowy dostępu, błędne tokeny, publikacje, zmiany, usunięcia, konta, wtyczki; filtr + CSV; widżet w Kokpicie; przechowywanie domyślnie 730 dni (KRI: co najmniej 2 lata), ostrzeżenie w diagnostyce przy krótszym okresie | §16, KRI §20 |
| Konta i role | blokowanie zamiast usuwania (klucze meta zgodne z wtyczką Block User Account), zakaz usuwania kont z treściami, limit prób logowania (5 na login i 20 na IP / 15 min, liczony atomowo w bazie – równoległe żądania go nie omijają), reset hasła bez ujawniania, czy konto istnieje (najwyżej 3 wnioski na 15 min z adresu i 3 na godzinę na konto); administrator nie publikuje i nie zmienia opublikowanych treści (gdy jest aktywny redaktor); autor w RSS/oEmbed = podmiot; ostrzeżenie, gdy nazwa w metryczce = login | §15, §17 |
| Nazwy plików | wgrywane pliki dostają nazwę bez polskich znaków, spacji i znaków specjalnych, małymi literami („Uchwała nr 12 (2025).PDF” → `uchwala_nr_12_2025.pdf`) – trwałe, czytelne adresy załączników | §8 (dostępność informacji) |
| Panel redakcji | kolumna „Metryczka” na listach wpisów i stron (komplet albo czego brakuje), oznaczenie „Strona wymagana BIP”, nowe konta bez paska narzędzi na stronie publicznej, komentarze, obrazki wyróżniające i archiwa autorów wyłączone | – |
| Edytor | klasyczny (domyślnie) albo blokowy z ograniczonym zestawem bloków; H1 zarezerwowany dla tytułu | – |
| Redakcja | adres redakcji i osoby redagujące (telefon, faks, e-mail służbowy) z ustawień BIP | §11 ust. 1 pkt 2–3 |
| Dane kontaktowe | obowiązkowe pola w ustawieniach: adres, telefon, e-mail, NIP, REGON (sumy kontrolne), konto bankowe (IBAN), adres do e-Doręczeń, godziny otwarcia; jedyne źródło „Danych kontaktowych” w panelu bocznym (dawny edytor HTML przenoszony automatycznie) | – |
| Strony wymagane | kreator: Redakcja, Instrukcja korzystania, Mapa strony, Informacje nieudostępnione, Deklaracja dostępności, RODO – z treścią startową; nie można ich przenieść do kosza ani usunąć | §11 ust. 1 pkt 4, ustawa o dostępności cyfrowej |
| Ikona witryny | zawsze znak BIP (ustawienie „Ikonka witryny” ukryte i ignorowane) | – |
| Weryfikacja dwuetapowa | kody TOTP z aplikacji (QR + klucz do przepisania), 10 jednorazowych kodów zapasowych, drugi krok logowania (15 min, 5 prób, kod TOTP i kod zapasowy działają tylko raz także przy równoległych żądaniach); włączana przez każdego użytkownika, do tego czasu stały baner na każdym ekranie panelu; administrator wyłącza ją innemu kontu po utracie telefonu; awaryjnie stała `WP_BIP_DISABLE_2FA` | §17 |
| Bezpieczeństwo | XML-RPC wyłączony, brak enumeracji użytkowników (REST, archiwa autorów, sitemap), brak edytora plików w panelu, KSES dla wszystkich ról, lista dozwolonych typów plików, blokada PHP w uploads, nagłówki HTTP (HSTS, CSP z raportowaniem zablokowanych treści do diagnostyki), bez haseł aplikacji; lista serwisów dozwolonych w ramkach w ustawieniach BIP – ta sama w CSP `frame-src`; limit logowań liczy adresy IPv6 pulami /64; dokument chroniony hasłem bez hasła nie pokazuje załączników, metryczki, rejestru zmian ani opisu | §17, §19 |
| Tryb ciemny | włącza się sam, gdy system lub przeglądarka działa w trybie ciemnym (także bez JavaScriptu); przełącznik „Tryb jasny / Tryb ciemny” w pasku górnym (na telefonie sama pigułka) zapamiętuje wybór w przeglądarce, wybór zgodny z systemem wraca do trybu automatycznego; kontrast tekstu ≥ 7:1, znak BIP w oryginalnych barwach na jasnej podkładce; wydruk i PDF zawsze jasne | WCAG 1.4.3, 1.4.11 |
| Ramki wczytywane po kliknięciu | nagrania obrad, filmy i mapy z serwisów z listy dozwolonych pokazywane jako zaślepka z tytułem, przyciskiem „Odtwórz nagranie” / „Pokaż mapę” i linkiem do serwisu – strona nie łączy się z serwisem zewnętrznym przed kliknięciem (YouTube przez youtube-nocookie.com); ramki spoza listy zastępowane linkiem; w PDF i na wydruku link | art. 20 ust. 1b u.d.i.p. (nagrania obrad), RODO |
| Porządkowanie treści | puste akapity i puste linki usuwane przy wyświetlaniu, poziomy nagłówków w treści przesuwane tak, by zaczynały się od H2 (H1 to tytuł), natywne odtwarzacze audio/wideo przeglądarki zamiast MediaElement.js; treść w bazie bez zmian | WCAG 1.3.1, 2.4.6 |
| Polska typografia | twarde spacje po jednoliterowych wyrazach i skrótach („w”, „z”, „art.”, „ust.”, „pkt”, „§”, „ul.”, „nr”) oraz między liczbą a jednostką lub miesiącem; tylko przy wyświetlaniu, z pominięciem kodu i formularzy; do wyłączenia w ustawieniach | – |
| Zdjęcia | przy wgrywaniu usuwane bez ponownej kompresji metadane EXIF/XMP/IPTC (m.in. położenie GPS, aparat, autor) z JPEG, PNG i WebP – zostaje tylko orientacja; mniejsze wersje zdjęć JPEG zapisywane jako WebP (plik główny w swoim formacie) | RODO, §19 |
| Błędy 404 i przekierowania | BIP → Błędy 404: najczęściej odwiedzane nieistniejące adresy (np. ze starego BIP) z liczbą wejść i stroną odsyłającą; przekierowania 301 dodawane jednym kliknięciem lub ręcznie; zmiany w dzienniku zdarzeń | §8 (dostępność informacji) |
| Kopia bazy danych | codzienny zrzut bazy (gzip, spójny snapshot InnoDB) do katalogu poza katalogiem publicznym (`WP_BIP_PRIVATE_DIR`), 7 ostatnich kopii; stan i błędy w diagnostyce i dzienniku; do wyłączenia w ustawieniach | §18 |
| Open Graph i dane strukturalne | znaczniki Open Graph (tytuł, opis, herb, daty) i JSON-LD: urząd (`GovernmentOrganization` z adresem, NIP, REGON), wyszukiwarka serwisu, okruszki, dokument; wyłączane, gdy działa wtyczka SEO | – |
| Błędy krytyczne PHP | zapis błędów, po których WordPress pokazuje „błąd krytyczny”, do pliku poza katalogiem publicznym; liczba i ostatni błąd z 7 dni w diagnostyce | §17 |
| Poczta e-mail | BIP → Ustawienia poczty e-mail: wysyłka przez serwer SMTP (SSL/TLS, STARTTLS, logowanie, weryfikacja certyfikatu) albo funkcję PHP `mail()`; nadawca, nazwa, adres do odpowiedzi; hasło szyfrowane (sodium) lub stałe `WP_BIP_SMTP_*` w `wp-config.php`; typowe ustawienia (Gmail/Workspace z hasłem aplikacji, Microsoft 365, poczta hostingu); wiadomość testowa z zapisem rozmowy z serwerem (bez hasła) i podpowiedziami; błędy wysyłki w dzienniku i komunikat w panelu; powiadomienia e-mail o nowych problemach z diagnostyki (najwyżej raz na dobę) | §17 |
| Adres IP odwiedzających | jedna funkcja `wp_bip_client_ip()` dla limitu logowań, dziennika, licznika odwiedzin, dziennika 404 i zgłoszeń CSP: adres połączenia, nie nagłówki; serwery LiteSpeed, które przepisują `X-Forwarded-For` od każdego klienta, rozpoznawane po `PROXY_REMOTE_ADDR`; za Cloudflare lub innym pośrednikiem – zakresy w stałej `WP_BIP_TRUSTED_PROXIES` (diagnostyka podpowiada wiersz do `wp-config.php`) | §17 |
| CSP bez skryptów w kodzie strony | `script-src` bez `'unsafe-inline'` dla niezalogowanych: skrypt trybu ciemnego i reguły wstępnego wczytywania WordPressa dopuszczone skrótem SHA-256; nagłówki bezpieczeństwa także w REST API, `Cross-Origin-Opener-Policy`; stała `WP_BIP_CSP_UNSAFE_INLINE` dla wtyczek wstawiających skrypty, `WP_BIP_HSTS_SUBDOMAINS` dla HSTS z `includeSubDomains` | §19 |
| Odporność na zalew danymi | dziennik zdarzeń (30 wpisów na godzinę z adresu bez logowania, wpisy do 500 znaków, nieistniejące loginy maskowane, adresy IP prób skracane po 90 dniach, limit 200 000 wpisów), dziennik 404 (bez długich zapytań, limit zapisu z adresu), zgłoszenia CSP (do 16 KB, tylko ze stron serwisu, 20 na godzinę z adresu), licznik odwiedzin (podpisany adres, 5000 nowych odwiedzających na godzinę) | §17, §18 |
| Diagnostyka bezpieczeństwa | BIP → Bezpieczeństwo: ok. 50 sprawdzeń WordPressa i hostingu w 10 najczęstszych wektorach ataku (m.in. aktualizacje, PHP i baza, 2FA, role i nieużywane konta, uprawnienia bazy, test uruchamiania PHP w uploads, listowanie katalogów, HTTPS/certyfikat/TLS, nagłówki, pliki wrażliwe, wysyłka poczty, SPF i DMARC domeny nadawcy); statusy czerwony / pomarańczowy / zielony z instrukcją naprawy i przykładami dla Apache/LiteSpeed lub nginx; sprawdzenie codzienne, plakietka przy menu, komunikat w Kokpicie | §17, §18, §19 |
| Aktualizacje | sprawdzanie nowych wersji na bip.com.pl (nagłówek `Update URI` – wordpress.org pomija motyw, filtr `update_themes_bip.com.pl`), zwykły komunikat i przycisk WordPressa, automatyczne aktualizacje; jedyne połączenie motywu z bip.com.pl; plik wersji i paczka pobierane bez adresu serwisu (własny User-Agent, własne pobieranie zamiast `download_url()`, bez przekierowań – przekierowanie = wersja już niedostępna), paczka tylko z `https://bip.com.pl/pobierz/` i weryfikowana SHA-256 przed rozpakowaniem (`upgrader_pre_download`); pozycja w diagnostyce, wpis w dzienniku; wyłączenie stałą `WP_BIP_DISABLE_UPDATE_CHECK` | – |
| wp-cli | polecenie `wp bip ustaw [klucz=wartość …]` (`inc/wp-cli.php`, `inc/cli/ustaw.php`, ładowane tylko w wp-cli): podgląd i zmiana ustawień BIP przez `wp_bip_sanitize_settings()` (jak formularz), `ramki+=…`, `strona:klucz=ID` | – |

## Jakość

- **WCAG 2.2 AA**: axe-core 0 naruszeń (WCAG 2.0–2.2 A/AA + best practices) na wszystkich typach stron, desktop i mobile, także z rozwiniętymi menu; reflow 320 px i odstępy tekstu (1.4.12) bez przewijania w poziomie; skróty klawiszowe; widoczny fokus 3 px; cele ≥ 24 px; działa bez JavaScriptu.
- **Wydajność**: Lighthouse 100 (mobile i desktop) **bez cache stron**; jeden CSS (~9 KB gzip), jeden skrypt (~1,3 KB gzip), zero jQuery i zewnętrznych CDN, ikony inline SVG, czcionki systemowe.

## Praca z repozytorium

Potrzebne: Node.js, Composer, `rsync` i `zip`. Instalowalna paczka: `npm install && npm run vendor && npm run zip`.

```bash
npm install            # zależności buildu
npm run vendor         # mPDF i kody QR do theme/vendor (composer) + odchudzenie do ~10 MB
npm run build          # produkcyjny CSS/JS do theme/assets/dist (PurgeCSS)
npm run build:dev      # bez minifikacji i PurgeCSS, z mapami źródeł
npm run deploy         # build + rsync theme/ -> katalog motywu na serwerze (zmienna WP_BIP_TARGET)
npm run zip            # paczka dist/wp-bip-<wersja>.zip do dystrybucji
npm run content-classes  # klasy CSS z treści w bazie -> content-classes.html (wejście PurgeCSS)
node scripts/icons.mjs # po zmianie listy ikon (Bootstrap Icons -> theme/inc/icons-data.php)
```

Źródłem jest wyłącznie to repo – katalog motywu w `wp-content/themes/wp-bip` jest nadpisywany przy `deploy` (`rsync --delete`).

## Struktura

```
theme/
  functions.php            dołącza moduły z inc/
  inc/setup.php            menu, sidebar, komentarze off, archiwa autorów 404, robots, meta description
  inc/assets.php           CSS/JS, porządki w <head>, ikony domyślne, logowanie
  inc/template-tags.php    ikony, daty, okruszki, paginacja, układ, tabele w treści
  inc/security.php         XML-RPC, REST users, edytor plików, nagłówki, KSES, typy plików, reguły serwera
  inc/bip/*.php            moduły BIP (ustawienia, metryczka, załączniki, rejestr, pdf, redakcja, mapa,
                           strony wymagane + treści, edytor, konta, dwuetapowa, dziennik, bezpieczenstwo, poczta,
                           odwiedziny, pliki, panel)
  template-parts/          entry, document, zalaczniki, metryczka (+ rejestr)
  template-redakcja.php    szablon „Redakcja BIP” (stała nazwa pliku)
  template-mapa.php        szablon „Mapa strony”
src/scss, src/js           źródła stylów i skryptów
scripts/                   trim-vendor, icons, content-classes
```

## Stałe klucze danych

Te same we wszystkich wersjach klucze meta (`_bip_podmiot`, `_bip_osoba_sporzadzajaca`, `_bip_data_wytworzenia`, `_bip_post_attachments`, `_bip_change_type`, `_bip_osoba_modyfikujaca`), lokalizacje menu `menu_podmiotowe` i `menu_przedmiotowe` (nagłówek i stopka nie korzystają już z menu WordPressa), ID obszaru widżetów (`bip_sidebar_widgets`), nazwy szablonów stron. Dane kontaktowe z dawnej opcji `bip_contact_data` (edytor HTML) są jednorazowo przenoszone do pól adres/telefon/e-mail. Przy pierwszym wejściu do panelu motyw przenosi nazwę podmiotu (opis witryny), redaktorów (konta z rolą Redaktor) i adres strony podmiotu (pozycja menu „Strona podmiotu”, jeśli istnieje) do ustawień BIP.

## Aktualizacja istniejących serwisów

Od wersji 1.3.1 WordPress sam pokazuje nowe wersje w Kokpit → Aktualizacje (plik wersji `https://bip.com.pl/api/wersja.json`, paczka sprawdzana sumą SHA-256). Wersję 1.3.0 aktualizuje się raz ręcznie: Wygląd → Motywy → Dodaj nowy → Wyślij motyw na serwer i „Zastąp bieżący wgranym”, albo `wp theme install wp-bip-<wersja>.zip --force`.

## Licencja

GPL-2.0-or-later (pełny tekst: [LICENSE](LICENSE)). Ikony: Bootstrap Icons (MIT). PDF: mPDF (GPL-2.0), czcionki DejaVu (licencja Bitstream Vera / DejaVu).
