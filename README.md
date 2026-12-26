<p align="center">
  <a href="https://bip.com.pl/">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset=".github/img/baner-ciemny.webp">
      <img src=".github/img/baner-jasny.webp" alt="wp-bip - Biuletyn Informacji Publicznej na WordPressie. Za darmo." width="100%">
    </picture>
  </a>
</p>

<p align="center">
  <a href="https://github.com/external-user-84/wp-bip/actions/workflows/sprawdzanie.yml"><img src="https://github.com/external-user-84/wp-bip/actions/workflows/sprawdzanie.yml/badge.svg" alt="Sprawdzanie kodu"></a>
  <a href="CHANGELOG.md"><img src="https://img.shields.io/github/v/tag/external-user-84/wp-bip?label=wersja&color=c00418" alt="Najnowsza wersja"></a>
  <img src="https://img.shields.io/badge/WordPress-6.4%2B-21759b?logo=wordpress&logoColor=white" alt="WordPress 6.4 lub nowszy">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777bb4?logo=php&logoColor=white" alt="PHP 8.1 lub nowsze">
  <img src="https://img.shields.io/badge/WCAG-2.2_AA-146c43" alt="WCAG 2.2 AA">
  <a href="LICENSE"><img src="https://img.shields.io/badge/licencja-GPL--2.0--or--later-5f5356" alt="Licencja GPL-2.0 lub nowsza"></a>
</p>

<p align="center">
  <a href="https://bip.com.pl/"><b>Strona projektu</b></a> &nbsp;|&nbsp;
  <a href="https://bip.com.pl/pobierz/"><b>Pobierz motyw</b></a> &nbsp;|&nbsp;
  <a href="https://bip.com.pl/demo/"><b>Demo</b></a> &nbsp;|&nbsp;
  <a href="https://bip.com.pl/docs/"><b>Dokumentacja</b></a> &nbsp;|&nbsp;
  <a href="#in-english"><b>In English</b></a>
</p>

# wp-bip

**wp-bip** to darmowy motyw, który zamienia zwykłego WordPressa w Biuletyn Informacji Publicznej: dla gmin, szkół,
bibliotek, ośrodków kultury i każdej jednostki, która musi prowadzić BIP. Metryczki, rejestr zmian, wersje archiwalne,
strony wymagane, dziennik zdarzeń i kopia bazy są wbudowane. Nie potrzeba do tego żadnych wtyczek ani abonamentu,
wystarczy zwykły hosting z WordPressem.

## Jak to wygląda

| Tryb jasny | Tryb ciemny |
|:---:|:---:|
| ![Strona główna BIP w trybie jasnym: menu podmiotowe i przedmiotowe, lista ostatnio dodanych dokumentów](.github/img/glowna.webp) | ![Ta sama strona główna w trybie ciemnym](.github/img/ciemny.webp) |

<details>
<summary><b>Dokument z metryczką i widok na telefonie</b></summary>

<br>

![Dokument z załącznikiem, przyciskami Drukuj i PDF oraz otwartą metryczką](.github/img/dokument.webp)

<p align="center">
  <img src=".github/img/telefon.webp" alt="Dokument na telefonie, tryb jasny" width="38%">
  &nbsp;&nbsp;
  <img src=".github/img/telefon-ciemny.webp" alt="Strona główna na telefonie, tryb ciemny" width="38%">
</p>

</details>

## Co jest w środku

**Zgodność z przepisami**

- metryczka przy każdej informacji - bez kompletu danych dokument zostaje szkicem,
- rejestr zmian i wersje archiwalne treści, załączników i metryczki,
- kreator stron wymaganych: redakcja, instrukcja korzystania, mapa strony, informacje nieudostępnione, deklaracja
  dostępności, RODO,
- dziennik zdarzeń przechowywany domyślnie 730 dni.

**Wygoda redakcji**

- załączniki z formatem i rozmiarem, PDF i wydruk każdego dokumentu,
- publikacja zaplanowana na wybraną datę,
- polska typografia i porządkowanie treści przy wyświetlaniu,
- lista nieistniejących adresów (błędy 404) i przekierowania ze starego BIP-u.

**Bezpieczeństwo i prywatność**

- weryfikacja dwuetapowa, limit prób logowania, blokowanie kont zamiast usuwania,
- diagnostyka z około 50 sprawdzeniami WordPressa i hostingu, z instrukcją i przyciskami naprawy,
- codzienna kopia bazy poza katalogiem publicznym,
- filmy i mapy wczytywane dopiero po kliknięciu, zdjęcia bez ukrytych danych o miejscu i aparacie.

**Dostępność i szybkość**

- WCAG 2.2 AA: 0 błędów w automatycznym teście dostępności (axe-core), obsługa klawiaturą, tryb ciemny,
- strona publiczna działa bez JavaScriptu, bez jQuery i bez zasobów z obcych serwerów,
- 100 punktów w teście szybkości Lighthouse na telefonie i komputerze, bez wtyczek przyspieszających.

Pełna lista z podstawami prawnymi: [docs/FUNKCJE.md](docs/FUNKCJE.md). Porównanie z przepisami:
[Zgodność](https://bip.com.pl/docs/prawo/zgodnosc/).

## Instalacja

1. Pobierz gotowy plik ZIP z **[bip.com.pl/pobierz](https://bip.com.pl/pobierz/)**.
2. W WordPressie wejdź w **Wygląd → Motywy → Dodaj motyw → Wyślij motyw na serwer**, wybierz plik i włącz motyw.
3. Uzupełnij **BIP → Ustawienia** i utwórz strony wymagane kreatorem.

Całość krok po kroku: [Instalacja](https://bip.com.pl/docs/instalacja/instalacja-motywu/) i
[Pierwsze uruchomienie](https://bip.com.pl/docs/instalacja/pierwsze-uruchomienie/).

> [!IMPORTANT]
> Przycisk **Code → Download ZIP** na GitHubie daje same źródła, bez zbudowanych stylów i bibliotek PDF. Takiego pliku
> nie wgrywaj do WordPressa. Gotową paczkę znajdziesz też w [Releases](https://github.com/external-user-84/wp-bip/releases) (plik `wp-bip-….zip`).

**Wymagania:** WordPress 6.4+, PHP 8.1+ ([szczegóły](https://bip.com.pl/docs/instalacja/wymagania/)).

**Aktualizacje:** od wersji 1.3.1 WordPress sam pokazuje nowe wersje w **Kokpit → Aktualizacje**. Pobrany plik jest
sprawdzany sumą SHA-256. To jedyne połączenie motywu z bip.com.pl i nie zawiera adresu Twojego serwisu.

## Dokumentacja

| Dział | Dla kogo |
|---|---|
| [Wprowadzenie](https://bip.com.pl/docs/wprowadzenie/czym-jest-wp-bip/) | dla osób, które dopiero wybierają BIP |
| [Instalacja](https://bip.com.pl/docs/instalacja/wymagania/) | uruchomienie, przejście z innego motywu, zgłoszenie do bip.gov.pl |
| [Redagowanie](https://bip.com.pl/docs/redagowanie/dodawanie-dokumentu/) | codzienna praca redakcji |
| [Administracja](https://bip.com.pl/docs/administracja/ustawienia-bip/) | ustawienia, konta, dziennik, kopie, bezpieczeństwo |
| [Prawo](https://bip.com.pl/docs/prawo/zgodnosc/) | przepisy o BIP, dostępność cyfrowa, RODO, KRI |
| [Dla informatyka](https://bip.com.pl/docs/dla-informatyka/architektura/) | architektura, filtry i stałe, wp-cli, nagłówki, cron |

## Budowanie ze źródeł

Potrzebne: Node.js, Composer, `rsync` i `zip`.

```bash
git clone https://github.com/external-user-84/wp-bip.git
cd wp-bip
npm install
npm run vendor     # mPDF i kody QR do theme/vendor
npm run zip        # gotowa paczka: dist/wp-bip-<wersja>.zip
```

<details>
<summary><b>Pozostałe polecenia</b></summary>

<br>

| Polecenie | Co robi |
|---|---|
| `npm run build` | produkcyjny CSS i JS do `theme/assets/dist` |
| `npm run build:dev` | to samo bez minifikacji, z mapami źródeł |
| `npm run deploy` | build i kopiowanie do katalogu motywu ze zmiennej `WP_BIP_TARGET` (`…/wp-content/themes/wp-bip`; nadpisuje jego zawartość) |
| `npm run watch` | jak `deploy`, po każdej zmianie w `src/` i `theme/` |
| `node scripts/icons.mjs` | odświeża ikony w `theme/inc/icons-data.php` |

</details>

Układ katalogów i stałe klucze danych: [docs/STRUKTURA.md](docs/STRUKTURA.md).

## Pomoc i współpraca

- **Błąd albo pomysł:** [załóż zgłoszenie](https://github.com/external-user-84/wp-bip/issues/new/choose) albo napisz na
  [tablicy pomysłów](https://bip.com.pl/pomysly/), bez zakładania konta.
- **Luka bezpieczeństwa:** nie zgłaszaj jej publicznie, zobacz [SECURITY.md](SECURITY.md).
- **Zmiana w kodzie:** zacznij od [CONTRIBUTING.md](CONTRIBUTING.md).
- **Wsparcie projektu:** [postaw kawę](https://suppi.pl/bip) albo poleć wp-bip innej jednostce.

Historia wersji: [CHANGELOG.md](CHANGELOG.md).

## In English

**wp-bip** is a free WordPress theme for running a *Biuletyn Informacji Publicznej* (BIP), the public information
bulletin that Polish public bodies are required by law to publish. Document metadata, a change log with archived
versions, mandatory pages, an audit log, two-factor sign-in, database backups and server-side PDFs are built in, so no
plugins are needed. It targets WCAG 2.2 AA and works without JavaScript on the public side. The interface and
documentation are in Polish. Get the ready-to-install package from [bip.com.pl/pobierz](https://bip.com.pl/pobierz/).

## Licencja

[GPL-2.0-or-later](LICENSE), © Jakub Górny ([o mnie](https://bip.com.pl/o-mnie/)). Motyw korzysta z Bootstrap i Bootstrap
Icons (MIT), mPDF (GPL-2.0) oraz czcionek DejaVu (licencja Bitstream Vera).
