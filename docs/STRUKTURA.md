# Budowa motywu

Opis dla osób, które chcą zmieniać kod. Więcej: [dział „Dla informatyka”](https://bip.com.pl/docs/dla-informatyka/) w dokumentacji.

## Struktura

```
theme/
  functions.php            dołącza moduły z inc/
  inc/setup.php            menu, sidebar, komentarze off, archiwa autorów 404, robots, meta description
  inc/assets.php           CSS/JS, porządki w <head>, ikony domyślne, logowanie
  inc/template-tags.php    ikony, daty, okruszki, paginacja, układ, tabele w treści
  inc/security.php         XML-RPC, REST users, edytor plików, nagłówki, KSES, typy plików, reguły serwera
  inc/bip/*.php            moduły BIP (ustawienia, metryczka, załączniki, rejestr, pdf, redakcja, mapa,
                           strony wymagane + treści, edytor, konta, dwuetapowa, dziennik, bezpieczenstwo, naprawy, poczta,
                           odwiedziny, pliki, panel)
  template-parts/          entry, document, zalaczniki, metryczka (+ rejestr)
  template-redakcja.php    szablon „Redakcja BIP” (stała nazwa pliku)
  template-mapa.php        szablon „Mapa strony”
src/scss, src/js           źródła stylów i skryptów
scripts/                   trim-vendor, icons, content-classes
```

## Stałe klucze danych

Te same we wszystkich wersjach klucze meta (`_bip_podmiot`, `_bip_osoba_sporzadzajaca`, `_bip_data_wytworzenia`, `_bip_post_attachments`, `_bip_change_type`, `_bip_osoba_modyfikujaca`), lokalizacje menu `menu_podmiotowe` i `menu_przedmiotowe` (nagłówek i stopka nie korzystają już z menu WordPressa), ID obszaru widżetów (`bip_sidebar_widgets`), nazwy szablonów stron. Dane kontaktowe z dawnej opcji `bip_contact_data` (edytor HTML) są jednorazowo przenoszone do pól adres/telefon/e-mail. Przy pierwszym wejściu do panelu motyw przenosi nazwę podmiotu (opis witryny), redaktorów (konta z rolą Redaktor) i adres strony podmiotu (pozycja menu „Strona podmiotu”, jeśli istnieje) do ustawień BIP.
