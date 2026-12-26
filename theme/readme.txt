=== WP BIP ===
Contributors: jakubgorny
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Motyw Biuletynu Informacji Publicznej: metryczka, rejestr zmian, wersje archiwalne, załączniki, PDF, dziennik zdarzeń, redakcja i strony wymagane - bez dodatkowych wtyczek. WCAG 2.2 AA.

== Instalacja ==

1. Wygląd → Motywy → Dodaj nowy → Wyślij motyw na serwer (plik wp-bip-x.y.z.zip) → Włącz.
2. BIP → Ustawienia: nazwa i strona internetowa podmiotu, dane identyfikacyjne i kontaktowe (adres, telefon, e-mail, NIP, REGON, konto, adres do e-Doręczeń, godziny otwarcia - obowiązkowe), redakcja.
3. BIP → Strony wymagane: „Utwórz wszystkie brakujące”, następnie uzupełnij szkice i opublikuj.
4. Wygląd → Menu: przypisz menu podmiotowe i przedmiotowe (pasek górny i stopkę buduje motyw).
5. Wygląd → Dostosuj → Tożsamość witryny: herb lub logo podmiotu (ikona witryny to zawsze znak BIP).

== Zmiany ==

= 1.3.2 =
* Diagnostyka bezpieczeństwa: przyciski naprawy. Motyw sam zablokuje uruchamianie PHP w katalogu plików, wyłączy listowanie katalogów, włączy przekierowanie na https, zablokuje XML-RPC i pliki ujawniające wersje, poprawi uprawnienia plików, przeniesie pliki wrażliwe poza serwis, włączy limit logowań, wyłączy rejestrację kont, ustawi czas przechowywania dziennika i wykona kopię bazy.
* Po każdej naprawie motyw sprawdza serwis jeszcze raz i pokazuje prawdziwy wynik. Przed zmianą głównego pliku .htaccess robi kopię, a gdy serwis odpowiada inaczej niż wcześniej, przywraca poprzednią treść. Reguły dodane przyciskiem można cofnąć na tym samym ekranie.
* Przycisk „Napraw automatycznie” naprawia kilka problemów naraz. Przy problemach, które wymagają decyzji (aktualizacje, konta, poczta), jest odnośnik do właściwego ekranu.
* Każda naprawa, także nieudana, trafia do dziennika zdarzeń.
* Blokada PHP w katalogu plików działa też na hostingach, które nie pozwalają na dyrektywę Options w .htaccess.
* Krótkie myślniki w tekstach motywu.

= 1.3.1 =
* Motyw sam sprawdza nowe wersje na bip.com.pl i pokazuje zwykły komunikat WordPressa o aktualizacji - z przyciskiem „Zaktualizuj” i możliwością włączenia automatycznych aktualizacji. To jedyne połączenie motywu z bip.com.pl - ani sprawdzenie, ani pobranie paczki nie zawiera adresu serwisu, a paczka jest sprawdzana sumą SHA-256 przed instalacją. Wyłączenie: stała WP_BIP_DISABLE_UPDATE_CHECK w wp-config.php.
* Diagnostyka bezpieczeństwa: nowa pozycja „Sprawdzanie nowych wersji wp-bip”. Dziennik zdarzeń zapisuje aktualizacje motywu.
* Polecenie wp-cli „wp bip ustaw” - zmiana ustawień BIP z wiersza poleceń z tą samą walidacją co formularz w panelu.
* Drobne poprawki tekstów w panelu.

= 1.3.0 =
* Pierwsza publiczna wersja: metryczki dokumentów, rejestr zmian i wersje archiwalne, PDF dokumentu, strony wymagane i mapa strony, dziennik zdarzeń (domyślnie 730 dni, zgodnie z Krajowymi Ramami Interoperacyjności), diagnostyka bezpieczeństwa, weryfikacja dwuetapowa, codzienna kopia bazy, ustawienia poczty, Błędy 404 i przekierowania, ramki wczytywane po kliknięciu, tryb ciemny i polska typografia.
* Zabezpieczenia sprawdzone przed wydaniem: zewnętrzny test i przegląd całego kodu.
* Serwisy za Cloudflare lub innym pośrednikiem: adresy zaufanych pośredników w stałej WP_BIP_TRUSTED_PROXIES. Wtyczka, która wstawia skrypty w kod strony (np. baner ciasteczek), może wymagać stałej WP_BIP_CSP_UNSAFE_INLINE.

== Prawa autorskie ==

WP BIP, (C) Jakub Górny, GPLv2 or later.
Bootstrap 5.3 (MIT), Bootstrap Icons (MIT), mPDF (GPLv2), DejaVu fonts (Bitstream Vera License).
