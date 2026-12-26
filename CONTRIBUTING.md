# Jak pomóc w rozwoju wp-bip

Dziękuję, że chcesz pomóc. Nie trzeba umieć programować: dobrze opisany błąd albo uwaga od osoby, która na co dzień
prowadzi BIP, jest równie cenna jak kod.

## Zgłoszenia

- [Błąd](https://github.com/external-user-84/wp-bip/issues/new/choose): napisz, co się dzieje, czego się spodziewasz i jak to
  powtórzyć. Podaj wersje wp-bip, WordPressa i PHP.
- Pomysł: opisz sytuację, w której czegoś brakuje. Jeśli wynika z przepisu, podaj który.
- Luka bezpieczeństwa: tylko e-mailem, zobacz [SECURITY.md](SECURITY.md).

W zrzutach ekranu zakryj dane osobowe, hasła i adresy IP.

## Zmiany w kodzie

Przy większej zmianie najpierw załóż zgłoszenie, żeby uzgodnić, czy pasuje do motywu. Jak zbudować motyw: [README](README.md#budowanie-ze-źródeł).

Zasady, których trzyma się kod:

- **Bez wtyczek i obcych serwerów.** Funkcje są w motywie. Żadnych CDN-ów, czcionek ani skryptów z zewnątrz.
- **Strona publiczna działa bez JavaScriptu** i bez jQuery.
- **WCAG 2.2 AA.** Sprawdź obsługę klawiaturą, tryb ciemny i szerokość 320 px.
- **Prefiksy:** funkcje `wp_bip_`, klasy `WP_BIP_`, pola dokumentu `_bip_`. Istniejących kluczy danych nie zmieniamy, bo
  korzystają z nich działające serwisy.
- **Każda zmiana dokumentu trafia do rejestru zmian**, a zdarzenia administracyjne do dziennika.
- **Adres IP** zawsze przez `wp_bip_client_ip()`, nigdy wprost z `$_SERVER`.
- **Teksty po polsku**, prostym językiem i bez form zakładających płeć. Komentarze w kodzie też po polsku.
- **Nowa funkcja** ma wiersz w [docs/FUNKCJE.md](docs/FUNKCJE.md).

Przed wysłaniem uruchom `npm run build` i `php -l` na zmienionych plikach. To samo sprawdza GitHub przy każdej propozycji.

Zmiany są udostępniane na licencji [GPL-2.0-or-later](LICENSE), tak jak cały motyw.
