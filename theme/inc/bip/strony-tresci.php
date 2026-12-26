<?php
/**
 * Treści startowe stron tworzonych przez kreator stron wymaganych. Fragmenty w nawiasach kwadratowych
 * podmiot uzupełnia własnymi danymi przed publikacją.
 *
 * @package WP_BIP
 */

defined( 'ABSPATH' ) || exit;

$wp_bip_name = esc_html( wp_bip_podmiot() ?: '[nazwa podmiotu]' );
$wp_bip_url  = esc_html( home_url( '/' ) );
// Dane z ustawień BIP (jeśli już wpisane) zamiast pól do uzupełnienia.
$wp_bip_ed    = esc_html( (string) wp_bip_option( 'edoreczenia' ) ?: '[adres do e-Doręczeń]' );
$wp_bip_adr   = esc_html( str_replace( "\n", ', ', (string) wp_bip_option( 'podmiot_adres' ) ) ?: '[adres podmiotu]' );
$wp_bip_mail  = esc_html( (string) wp_bip_option( 'email' ) ?: '[adres e-mail]' );
$wp_bip_tel   = esc_html( (string) wp_bip_option( 'telefon' ) ?: '[numer]' );
$wp_bip_godz  = esc_html( str_replace( "\n", ', ', (string) wp_bip_option( 'godziny' ) ) ?: '[godziny pracy]' );

return array(
	'redakcja'        => '',
	'mapa'            => '',

	'instrukcja'      => <<<HTML
<p>Biuletyn Informacji Publicznej (BIP) to urzędowy publikator teleinformatyczny, w którym {$wp_bip_name} udostępnia informację publiczną zgodnie z ustawą z dnia 6 września 2001 r. o dostępie do informacji publicznej. Ogólnopolska strona główna Biuletynu znajduje się pod adresem <a href="https://www.bip.gov.pl/">www.bip.gov.pl</a>.</p>
<h2>Układ strony</h2>
<ul>
<li><strong>Nagłówek</strong> - znak BIP i nazwa podmiotu (odnośnik do strony głównej tego Biuletynu), odnośniki do ogólnopolskiej strony głównej BIP, strony internetowej podmiotu i mapy strony oraz wyszukiwarka.</li>
<li><strong>Menu podmiotowe</strong> - informacje o podmiocie: jego dane, organizacja, kierownictwo, zadania i kompetencje.</li>
<li><strong>Menu przedmiotowe</strong> - informacje według ich rodzaju, np. zarządzenia, przetargi, ogłoszenia, sprawozdania. Działy są uporządkowane według lat.</li>
<li><strong>Panel boczny</strong> - oba menu oraz informacje o jednostce (adres, telefon, e-mail, NIP, REGON, konto bankowe, adres do e-Doręczeń, godziny otwarcia). Na telefonie menu są dostępne pod przyciskiem „Menu” w nagłówku.</li>
<li><strong>Stopka</strong> - redakcja Biuletynu, ta instrukcja, informacje nieudostępnione w Biuletynie, deklaracja dostępności oraz informacje o ochronie danych osobowych.</li>
</ul>
<p>Pozycję menu ze strzałką rozwija się przyciskiem strzałki (lub klawiszem Enter albo spacją, gdy przycisk ma fokus). Ścieżka „Jesteś tutaj” nad treścią pokazuje, w którym miejscu serwisu się znajdujesz.</p>
<h2>Wyszukiwanie informacji</h2>
<p>Wpisz szukane słowo lub frazę w polu wyszukiwarki w nagłówku i naciśnij „Szukaj”. Wyniki obejmują tytuły i treść dokumentów. Pełny spis działów i dokumentów znajduje się na stronie „Mapa strony”.</p>
<h2>Dokument i jego metryczka</h2>
<p>Pod każdym dokumentem znajdują się załączniki (z informacją o formacie i rozmiarze pliku) oraz przyciski:</p>
<ul>
<li><strong>Metryczka dokumentu</strong> - podmiot udostępniający informację, osoba, która ją wytworzyła lub odpowiada za jej treść, osoba, która wprowadziła ją do Biuletynu, data wytworzenia, data udostępnienia, data ostatniej zmiany i liczba odwiedzin;</li>
<li><strong>Rejestr zmian</strong> - lista wszystkich zmian dokumentu od chwili publikacji: data, osoba i zakres zmiany (treść, załączniki, metryczka). Przycisk „Podgląd” otwiera wersję archiwalną dokumentu w brzmieniu z danego dnia.</li>
</ul>
<p>Przycisk „Drukuj” drukuje sam dokument z metryczką (bez menu). Przycisk „PDF” pobiera dokument w formacie PDF z tekstem, który można zaznaczać i przeszukiwać.</p>
<h2>Dostępność i obsługa klawiaturą</h2>
<ul>
<li>Po naciśnięciu klawisza Tab na początku strony pojawiają się skróty: „Przejdź do treści”, do menu głównego, menu podmiotowego i przedmiotowego, wyszukiwarki oraz stopki.</li>
<li>Klawisz Tab przenosi do następnego elementu, Shift+Tab - do poprzedniego, Enter otwiera odnośnik.</li>
<li>Tekst można powiększać skrótem Ctrl i + (na komputerach Mac: Cmd i +), a zmniejszać skrótem Ctrl i −. Ctrl i 0 przywraca domyślny rozmiar. Strona zachowuje czytelność przy powiększeniu do 400%.</li>
<li>Serwis działa z czytnikami ekranu, w trybie wysokiego kontrastu systemu operacyjnego i bez obsługi JavaScriptu.</li>
</ul>
<p>Szczegóły znajdują się w deklaracji dostępności.</p>
<h2>Informacje nieudostępnione w Biuletynie</h2>
<p>Informację publiczną, której nie ma w Biuletynie, można uzyskać na wniosek - zasady opisuje strona „Informacje nieudostępnione w BIP”.</p>
HTML,

	'nieudostepnione' => <<<HTML
<p>Informacja publiczna, która nie została udostępniona w Biuletynie Informacji Publicznej, jest udostępniana na wniosek (art. 10 ust. 1 ustawy z dnia 6 września 2001 r. o dostępie do informacji publicznej). Informacja, która może być udostępniona niezwłocznie, jest udostępniana w formie ustnej lub pisemnej bez pisemnego wniosku (art. 10 ust. 2).</p>
<h2>Jak złożyć wniosek</h2>
<p>Wniosek można złożyć:</p>
<ul>
<li>pisemnie na adres: {$wp_bip_name}, {$wp_bip_adr},</li>
<li>osobiście w siedzibie: {$wp_bip_adr}, {$wp_bip_godz},</li>
<li>pocztą elektroniczną na adres: {$wp_bip_mail},</li>
<li>na adres do doręczeń elektronicznych (e-Doręczenia): {$wp_bip_ed}.</li>
</ul>
<p>Wniosek nie wymaga uzasadnienia ani wykazania interesu prawnego lub faktycznego. Warto wskazać sposób i formę udostępnienia informacji (np. kopia, plik, przesłanie na adres e-mail).</p>
<h2>Termin i forma</h2>
<p>Informacja jest udostępniana bez zbędnej zwłoki, nie później niż w terminie 14 dni od dnia złożenia wniosku. Jeżeli nie jest to możliwe, wnioskodawca jest powiadamiany o powodach opóźnienia i terminie udostępnienia informacji, nie dłuższym niż 2 miesiące od dnia złożenia wniosku (art. 13). Informacja jest udostępniana w sposób i w formie zgodnych z wnioskiem, chyba że środki techniczne, którymi dysponuje podmiot, na to nie pozwalają (art. 14).</p>
<h2>Opłaty</h2>
<p>Dostęp do informacji publicznej jest bezpłatny. Jeżeli udostępnienie informacji w sposób lub w formie wskazanej we wniosku wymaga poniesienia dodatkowych kosztów, podmiot może pobrać opłatę odpowiadającą tym kosztom - w takim przypadku w terminie 14 dni od dnia złożenia wniosku powiadamia wnioskodawcę o wysokości opłaty (art. 15).</p>
<h2>Odmowa</h2>
<p>Odmowa udostępnienia informacji publicznej oraz umorzenie postępowania następują w drodze decyzji (art. 16).</p>
HTML,

	'dostepnosc'      => <<<HTML
<p>{$wp_bip_name} zobowiązuje się zapewnić dostępność swojej strony internetowej zgodnie z ustawą z dnia 4 kwietnia 2019 r. o dostępności cyfrowej stron internetowych i aplikacji mobilnych podmiotów publicznych. Deklaracja dostępności dotyczy strony internetowej <a href="{$wp_bip_url}">Biuletynu Informacji Publicznej - {$wp_bip_name}</a>.</p>
<ul>
<li>Data publikacji strony internetowej: [RRRR-MM-DD].</li>
<li>Data ostatniej istotnej aktualizacji: [RRRR-MM-DD].</li>
</ul>
<h2>Stan dostępności cyfrowej</h2>
<p>Strona internetowa jest [zgodna / częściowo zgodna] z ustawą o dostępności cyfrowej stron internetowych i aplikacji mobilnych podmiotów publicznych. Szablon serwisu spełnia wymagania standardu WCAG 2.2 na poziomie AA.</p>
<p>[Jeżeli strona jest częściowo zgodna - wymień treści niedostępne i powody wyłączenia, np.: „Niektóre załączniki opublikowane przed [data] są skanami dokumentów bez warstwy tekstowej”.]</p>
<h2>Przygotowanie deklaracji dostępności</h2>
<ul>
<li>Data sporządzenia deklaracji: [RRRR-MM-DD].</li>
<li>Data ostatniego przeglądu deklaracji: [RRRR-MM-DD].</li>
<li>Deklarację sporządzono na podstawie [samooceny przeprowadzonej przez podmiot publiczny / badania przeprowadzonego przez podmiot zewnętrzny].</li>
</ul>
<h2>Ułatwienia na stronie</h2>
<ul>
<li>skróty klawiaturowe do treści, menu, wyszukiwarki i stopki (pojawiają się po naciśnięciu klawisza Tab),</li>
<li>widoczne wyróżnienie elementu, na którym znajduje się fokus,</li>
<li>możliwość powiększenia tekstu do 400% bez utraty treści i funkcji,</li>
<li>informacja o formacie i rozmiarze każdego załącznika,</li>
<li>wersja do druku i dokumenty PDF z warstwą tekstową.</li>
</ul>
<h2>Informacje zwrotne i dane kontaktowe</h2>
<p>Za rozpatrywanie uwag i wniosków odpowiada: [imię i nazwisko], adres e-mail: [adres], telefon: [numer]. Tą samą drogą można zgłaszać problemy z dostępnością cyfrową, żądać udostępnienia niedostępnej informacji w formie alternatywnej i składać skargi.</p>
<h2>Procedura wnioskowo-skargowa</h2>
<p>Każdy ma prawo wystąpić z żądaniem zapewnienia dostępności cyfrowej strony internetowej lub jej elementu. Żądanie powinno zawierać dane osoby zgłaszającej, wskazanie strony lub elementu, którego dotyczy, oraz sposób kontaktu. Można też zażądać udostępnienia informacji w formie alternatywnej. Podmiot publiczny realizuje żądanie niezwłocznie, nie później niż w ciągu 7 dni od dnia jego wystąpienia. Jeżeli dotrzymanie tego terminu nie jest możliwe, podmiot niezwłocznie informuje o tym oraz o terminie realizacji żądania, nie dłuższym niż 2 miesiące. Jeżeli zapewnienie dostępności nie jest możliwe, podmiot może zaproponować alternatywny sposób dostępu do informacji.</p>
<p>W przypadku odmowy realizacji żądania lub niezachowania terminów można złożyć skargę na adres podany powyżej. Po wyczerpaniu tej procedury można złożyć wniosek do Rzecznika Praw Obywatelskich (<a href="https://bip.brpo.gov.pl/">bip.brpo.gov.pl</a>).</p>
<h2>Dostępność architektoniczna</h2>
<p>[Opis dostępności budynku: wejścia, windy, toalety, miejsca parkingowe dla osób z niepełnosprawnościami, możliwość wejścia z psem asystującym, pętle indukcyjne, tłumacz języka migowego.]</p>
<h2>Aplikacje mobilne</h2>
<p>[Podmiot nie udostępnia aplikacji mobilnych. / Lista aplikacji.]</p>
HTML,

	'rodo'            => <<<HTML
<p>Zgodnie z art. 13 ust. 1 i 2 rozporządzenia Parlamentu Europejskiego i Rady (UE) 2016/679 z dnia 27 kwietnia 2016 r. (RODO) informujemy, że:</p>
<ol>
<li>Administratorem danych osobowych jest {$wp_bip_name}, {$wp_bip_adr}, e-mail: {$wp_bip_mail}, telefon: {$wp_bip_tel}.</li>
<li>Administrator wyznaczył inspektora ochrony danych, z którym można się kontaktować pod adresem e-mail: [adres IOD].</li>
<li>Dane osobowe są przetwarzane w celu wypełnienia obowiązku prawnego ciążącego na administratorze, w tym udostępniania informacji publicznej (art. 6 ust. 1 lit. c RODO w związku z ustawą o dostępie do informacji publicznej), oraz w celu wykonania zadania realizowanego w interesie publicznym (art. 6 ust. 1 lit. e RODO).</li>
<li>Odbiorcami danych mogą być podmioty uprawnione na podstawie przepisów prawa oraz podmioty przetwarzające dane na zlecenie administratora (np. dostawca hostingu).</li>
<li>Dane są przechowywane przez okres wynikający z przepisów prawa, w tym przepisów o archiwizacji.</li>
<li>Przysługuje Pani/Panu prawo dostępu do danych, ich sprostowania, ograniczenia przetwarzania oraz - w przypadkach przewidzianych prawem - prawo do usunięcia danych i wniesienia sprzeciwu.</li>
<li>Przysługuje Pani/Panu prawo wniesienia skargi do Prezesa Urzędu Ochrony Danych Osobowych (ul. Stawki 2, 00-193 Warszawa).</li>
<li>Dane nie są wykorzystywane do zautomatyzowanego podejmowania decyzji ani profilowania.</li>
</ol>
<h2>Pliki cookies i statystyki</h2>
<p>Biuletyn nie zapisuje w przeglądarce odwiedzających plików cookies służących do śledzenia ani statystyk. Licznik odwiedzin dokumentów nie zapisuje adresów IP ani identyfikatorów urządzeń. Pliki cookies są używane wyłącznie po zalogowaniu się redaktorów do panelu administracyjnego.</p>
<h2>Dziennik zdarzeń panelu</h2>
<p>W celu zapewnienia bezpieczeństwa i rozliczalności zmian w Biuletynie (§ 16 rozporządzenia w sprawie Biuletynu Informacji Publicznej, § 20 ust. 2 pkt 14 i ust. 4 rozporządzenia w sprawie Krajowych Ram Interoperacyjności) system zapisuje w dzienniku zdarzeń logowania i próby logowania do panelu administracyjnego oraz zmiany treści, kont i ustawień - wraz z loginem, datą i adresem IP. Podstawą przetwarzania jest art. 6 ust. 1 lit. c RODO. Dane z dziennika są przechowywane przez [okres przechowywania dziennika, np. 2 lata], a adresy IP z prób logowania na nieistniejące konta są skracane po 90 dniach. Dostęp do dziennika mają wyłącznie administratorzy Biuletynu.</p>
HTML,
);
