# Historia wersji

Te same informacje, z możliwością subskrypcji: [bip.com.pl/zmiany](https://bip.com.pl/zmiany/).

## 1.3.2 (2026-12-26)

- Diagnostyka bezpieczeństwa: przyciski naprawy. Motyw sam zablokuje uruchamianie PHP w katalogu plików, wyłączy listowanie katalogów, włączy przekierowanie na https, zablokuje XML-RPC i pliki ujawniające wersje, poprawi uprawnienia plików, przeniesie pliki wrażliwe poza serwis, włączy limit logowań, wyłączy rejestrację kont, ustawi czas przechowywania dziennika i wykona kopię bazy.
- Po każdej naprawie motyw sprawdza serwis jeszcze raz i pokazuje prawdziwy wynik. Przed zmianą głównego pliku .htaccess robi kopię, a gdy serwis odpowiada inaczej niż wcześniej, przywraca poprzednią treść. Reguły dodane przyciskiem można cofnąć na tym samym ekranie.
- Przycisk „Napraw automatycznie” naprawia kilka problemów naraz. Przy problemach, które wymagają decyzji (aktualizacje, konta, poczta), jest odnośnik do właściwego ekranu.
- Każda naprawa, także nieudana, trafia do dziennika zdarzeń.
- Blokada PHP w katalogu plików działa też na hostingach, które nie pozwalają na dyrektywę Options w .htaccess.
- Krótkie myślniki w tekstach motywu.

## 1.3.1 (2026-12-24)

- Motyw sam sprawdza nowe wersje na bip.com.pl i pokazuje zwykły komunikat WordPressa o aktualizacji - z przyciskiem „Zaktualizuj” i możliwością włączenia automatycznych aktualizacji. To jedyne połączenie motywu z bip.com.pl - ani sprawdzenie, ani pobranie paczki nie zawiera adresu serwisu, a paczka jest sprawdzana sumą SHA-256 przed instalacją. Wyłączenie: stała WP_BIP_DISABLE_UPDATE_CHECK w wp-config.php.
- Diagnostyka bezpieczeństwa: nowa pozycja „Sprawdzanie nowych wersji wp-bip”. Dziennik zdarzeń zapisuje aktualizacje motywu.
- Polecenie wp-cli „wp bip ustaw” - zmiana ustawień BIP z wiersza poleceń z tą samą walidacją co formularz w panelu.
- Drobne poprawki tekstów w panelu.

## 1.3.0 (2026-12-23)

- Pierwsza publiczna wersja: metryczki dokumentów, rejestr zmian i wersje archiwalne, PDF dokumentu, strony wymagane i mapa strony, dziennik zdarzeń (domyślnie 730 dni, zgodnie z Krajowymi Ramami Interoperacyjności), diagnostyka bezpieczeństwa, weryfikacja dwuetapowa, codzienna kopia bazy, ustawienia poczty, Błędy 404 i przekierowania, ramki wczytywane po kliknięciu, tryb ciemny i polska typografia.
- Zabezpieczenia sprawdzone przed wydaniem: zewnętrzny test i przegląd całego kodu.
- Serwisy za Cloudflare lub innym pośrednikiem: adresy zaufanych pośredników w stałej WP_BIP_TRUSTED_PROXIES. Wtyczka, która wstawia skrypty w kod strony (np. baner ciasteczek), może wymagać stałej WP_BIP_CSP_UNSAFE_INLINE.
