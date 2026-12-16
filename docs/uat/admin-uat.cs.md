# Akceptační test administrace (fáze 38)

Scénář pro ruční test pluginu Skaut Dance Events na testovacím webu.
U každého kroku zapište **OK**, nebo **Chyba** s krátkým popisem (co jste
udělali, co se stalo, screenshot). Chyby pošlete v chatu s číslem kroku.

Rozhraní pluginu je zatím anglicky; názvy tlačítek a menu jsou proto uvedené
anglicky, tak jak je uvidíte.

**Nepoužívejte ostrý web.** Demo data, testovací objednávky a e-maily patří jen
na testovací instalaci.

---

## 0. Příprava

### 0.1 Hosting – požadavky

| # | Kontrola | Kde to zjistím | OK / Chyba |
|---|---|---|---|
| 0.1.1 | WordPress 7.0 nebo novější | Nástěnka → Aktualizace | |
| 0.1.2 | PHP 8.3 nebo novější | Nástroje → Stav webu → Informace → Server | |
| 0.1.3 | Trvalé odkazy nejsou „Výchozí“ (např. „Název příspěvku“) | Nastavení → Trvalé odkazy | |
| 0.1.4 | Web umí odeslat e-mail (např. obnova hesla přijde) | vyzkoušet | |
| 0.1.5 | PHP rozšíření GD (jen kvůli QR Platbě v e-mailu; PDF funguje i bez něj) | Stav webu → Informace → Media handling | |
| 0.1.6 | Multisite (volitelné; bez něj přeskočte oddíl 11) | Nástroje → Síť | |

### 0.2 Instalace pluginu

1. Na GitHubu otevřete **Actions**, poslední zelený běh větve, kterou testujeme,
   a dole v **Artifacts** stáhněte `skaut-dance-events`.
2. Stažený soubor rozbalte; uvnitř je `skaut-dance-events.zip`.
3. WordPress → **Pluginy → Instalace pluginů → Nahrát plugin** → vyberte
   `skaut-dance-events.zip` → **Instalovat** → **Aktivovat**.

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 0.2.1 | Aktivace pluginu | Žádná chyba; v menu vlevo je **Dance Events** | |
| 0.2.2 | Otevřít **Dance Events → Settings** | Pole pro bankovní účet, majitele účtu, stránku objednávky, mazání dat; dole sekce **Demo data** | |

### 0.3 Nastavení

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 0.3.1 | V **Settings** vyplnit účet `19-2000145399/0800` a majitele, uložit | Uloženo bez chyby | |
| 0.3.2 | Zkusit neplatný účet `123/0000`, uložit | Chybová hláška, starý účet zůstane | |
| 0.3.3 | Vytvořit stránku **Ples** (Stránky → Přidat), vložit blok **Hall map** a pod něj blok **Order** (blok mapy zatím nechte bez akce), publikovat | Stránka se uloží | |
| 0.3.4 | V **Settings → Order page** vybrat stránku Ples, uložit | Uloženo | |
| 0.3.5 | V sekci **Demo data** kliknout **Create demo data** | Hláška „Demo data created“; tlačítko se změní na **Delete demo data** | |
| 0.3.6 | Otevřít stránku Ples v editoru, v bloku Hall map vybrat akci **[DEMO]**, aktualizovat | Na webu se zobrazí plánek sálu | |

### 0.4 Uživatelé pro role

V **Uživatelé → Přidat nového** založte 4 uživatele (vlastní e-maily, např.
`vase.jmeno+manager@…`), každý s jednou rolí: **Event Manager**, **Payment
Manager**, **Check-in Manager**, **Viewer**. Hesla si poznamenejte.

---

## 1. Sály (Halls)

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 1.1 | **Halls → Add New Hall**: název, šířka 2000, výška 1500, **Create Hall** | Otevře se editor sálu | |
| 1.2 | V editoru přidat 3 kulaté stoly po 8 místech, pódium a vchod; posunout je myší | Objekty jdou přidat, posunout, otočit | |
| 1.3 | Zpět (Ctrl+Z) a znovu (Ctrl+Y) | Kroky se vrací a opakují | |
| 1.4 | Uložit, obnovit stránku | Rozložení zůstalo | |
| 1.5 | Ovládání jen klávesnicí: Tab na stůl, šipky posunou | Stůl se posouvá, je vidět zaměření | |
| 1.6 | **Duplicate** a pak **Export** | Vznikne kopie; stáhne se JSON | |
| 1.7 | **Import Hall** s exportovaným JSON | Vznikne nový sál se stejnými stoly | |
| 1.8 | **Delete** u kopie | Po potvrzení zmizí | |

## 2. Akce a vstupenky (Events)

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 2.1 | **Events → Add New Event**: název, místo, začátek za měsíc, prodej od dneška, **Create Event** | Akce ve stavu Draft | |
| 2.2 | Zkusit konec před začátkem | Chyba u pole, nic se neuloží | |
| 2.3 | **Hall template** → vybrat sál z kroku 1 → **Assign hall** | „Copied from …“ s počtem míst a stolů | |
| 2.4 | **Add ticket type**: „Vstupenka“, Seated, 650 Kč, celý stůl 4 800 Kč | Typ je v seznamu | |
| 2.5 | Druhý typ: „Na stání“, Standing, 250 Kč, kapacita 50 | Typ je v seznamu | |
| 2.6 | **Seat assignment**: všem stolům přiřadit „Vstupenka“, uložit | Uloženo | |
| 2.7 | Stav: Preparing → **Sales open** | Stav se změní | |
| 2.8 | Zkusit znovu změnit sál nebo přiřazení míst | Zamčeno („locked because sales have opened“) | |

Pro další kroky použijte stránku Ples s **[DEMO]** akcí (krok 0.3.6) nebo ji
přepněte na svou akci.

## 3. Prodej hostům (veřejná stránka)

Otevřete stránku Ples **v anonymním okně** (nepřihlášený host).

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 3.1 | Plánek: přiblížit, oddálit, posunout (myš i dotyk na mobilu) | Plynulé, nic neskáče | |
| 3.2 | Kliknout na volné místo | Místo se vybere, košík ukáže cenu a odpočet 15 minut | |
| 3.3 | Kliknout na obsazené (šedé) místo | Nejde vybrat | |
| 3.4 | Vybrat celý stůl | Cena za celý stůl | |
| 3.5 | Ve druhém anonymním okně (jiný prohlížeč) zkusit stejné místo | „Someone else has just taken this seat“ | |
| 3.6 | Vyplnit jméno, **vlastní e-mail**, telefon, souhlas, odeslat | Potvrzení s variabilním symbolem, částkou, účtem a QR Platbou | |
| 3.7 | Zkontrolovat e-mail | Přišlo potvrzení objednávky s platebními údaji a odkazem na objednávku | |
| 3.8 | Odkaz z e-mailu | Stránka objednávky: „Waiting for payment“, vstupenky, platební údaje, QR Platba | |
| 3.9 | QR Platbu naskenovat bankovní aplikací (neplatit) | Aplikace ukáže správný účet, částku, VS | |
| 3.10 | Vybrat místo a 16 minut nic nedělat | Rezervace vyprší, místo se uvolní | |
| 3.11 | Totéž na mobilu (nákup jednoho místa) | Vše čitelné, tlačítka dost velká | |

## 4. Objednávky (Orders)

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 4.1 | **Orders**: filtrovat podle akce, stavu, hledat e-mail | Správné výsledky | |
| 4.2 | Otevřít svou objednávku | Kupující, vstupenky, platby, historie, e-maily | |
| 4.3 | **Extend deadline** o týden | Nový termín v historii | |
| 4.4 | **Resend order email** | E-mail přijde znovu | |
| 4.5 | Na jiné demo objednávce **Cancel order** | Stav Cancelled; místa jsou na plánku zase volná | |

## 5. Platby (Payments)

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 5.1 | Vytvořit soubor `vypis.csv` (viz níže) s VS a částkou **své** objednávky; **Import bank statement**, formát **Fio banka**, **Upload and preview** | Náhled: 1 nová platba | |
| 5.2 | **Import payments** | Platba se spáruje, objednávka je **Paid** | |
| 5.3 | Stejný soubor importovat znovu | „Already imported“, nic se nezdvojí | |
| 5.4 | Řádek s neznámým VS | Platba čeká na kontrolu (Review), objednávka se nezmění | |
| 5.5 | Řádek se správným VS, ale nižší částkou | Částečně zaplaceno, objednávka zůstává nezaplacená | |
| 5.6 | Kontrola platby: **Resolve with note** / přiřadit k objednávce | Zmizí z fronty, v historii je poznámka | |
| 5.7 | U jiné demo objednávky **Mark paid** (hotovost) | Paid, v historii „hotově“ | |
| 5.8 | **Export CSV** plateb | Soubor se otevře v Excelu, čeština je správně | |

Obsah `vypis.csv` (uložit v UTF-8, oddělovač středník; VS a částku přepište,
datum dnešní):

```
ID pohybu;Datum;Objem;Měna;VS;Protiúčet;Kód banky;Zpráva pro příjemce
test-1;16.12.2026;650.00;CZK;2026000123;123456789;0300;Ples
```

## 6. Zaplacená objednávka – PDF a QR

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 6.1 | Po zaplacení (5.2) zkontrolovat e-mail | E-mail „zaplaceno“ s přílohou `tickets-<VS>.pdf` | |
| 6.2 | Otevřít PDF | Akce, datum, místo, číslo objednávky, jméno, všechny vstupenky (typ, místo, jméno), počet, cena, jeden velký QR kód; čeština správně | |
| 6.3 | PDF vytisknout | Vejde se na A4, QR je ostrý | |
| 6.4 | Stránka objednávky | „Paid“, QR kód a tlačítko **Download tickets (PDF)**; stáhne stejné PDF | |
| 6.5 | Upravit odkaz na objednávku (změnit 1 znak) | „This link is not valid or has expired.“ | |

## 7. Vstup (Check-in)

Ideálně na mobilu přihlášeném jako **Check-in Manager**.

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 7.1 | **Check-in**, vybrat akci | Počítadlo odbavených/zaplacených; nahoře **Scan tickets** | |
| 7.2 | **Scan with camera**, povolit kameru, namířit na QR z PDF (z druhého zařízení nebo papíru) | Zelená „Paid – confirm who is here“, jméno, VS, vstupenky zaškrtnuté | |
| 7.3 | Jednu vstupenku odškrtnout, **Check in N tickets** | „1 ticket checked in.“ (resp. N−1); počítadlo se zvýší | |
| 7.4 | Naskenovat znovu | Zelená, zaškrtnutá jen dosud neodbavená vstupenka; potvrdit | |
| 7.5 | Naskenovat potřetí | Oranžová „Already checked in“ s časem a jménem obsluhy | |
| 7.6 | Naskenovat QR Platbu nebo jiný kód | Červená „Not a valid ticket“ | |
| 7.7 | Naskenovat QR nezaplacené objednávky (stránka objednávky ho neukáže – přeskočit, pokud nemáte) | Červená „Not paid – do not let in“ | |
| 7.8 | Hledat podle jména, **Undo check-in** | Odbavení se vrátí | |
| 7.9 | USB/Bluetooth čtečka (máte-li): naskenovat do pole **Ticket code** | Stejné jako kamera | |
| 7.10 | Mobil bez připojení, naskenovat | Červená chyba, nic se neodbaví | |

## 8. Přehled a exporty (Overview)

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 8.1 | **Overview**, vybrat akci | Prodáno/kapacita, tržby, odbaveno, prodej podle dnů a typů | |
| 8.2 | Čísla sedí s objednávkami a platbami | Rozdíl v „Payment reconciliation“ jen z hotovostních/částečných plateb | |
| 8.3 | Exporty: objednávky, vstupenky, zákazníci, seznam pro check-in | Otevřou se v Excelu, čeština správně, středník | |

## 9. Role

Přihlaste se postupně jako každý testovací uživatel.

| # | Role | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 9.1 | Event Manager | Vše kromě **Settings** | |
| 9.2 | Payment Manager | Overview, Orders, Payments; ne Events, Halls, Check-in, Settings | |
| 9.3 | Check-in Manager | Jen Check-in | |
| 9.4 | Viewer | Jen Overview, bez exportů a tlačítek | |
| 9.5 | Kterákoli role: zadat adresu jiné obrazovky ručně | „Sorry, you are not allowed…“ | |

## 10. Osobní údaje

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 10.1 | Nástroje → **Exportovat osobní údaje** pro svůj e-mail | V exportu jsou objednávky pluginu | |
| 10.2 | Nástroje → **Smazat osobní údaje** pro svůj e-mail | Objednávky anonymizované, částky zůstaly | |
| 10.3 | U demo objednávky **Anonymize order** (napsat VS) | Jméno, e-mail, telefon zmizí; odkaz na objednávku přestane fungovat | |

## 11. Multisite (jen v síti)

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 11.1 | Na druhém webu sítě otevřít Dance Events | Prázdné – žádné akce ani objednávky prvního webu | |
| 11.2 | Na druhém webu vytvořit demo data | Vlastní demo akce, první web se nezmění | |
| 11.3 | QR kód z PDF prvního webu naskenovat na Check-in druhého webu | Červená „Not a valid ticket“ | |

## 12. Přístupnost a vzhled

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 12.1 | Veřejný nákup jen klávesnicí (Tab, Enter, mezerník) | Jde dokončit, zaměření je vidět | |
| 12.2 | Zvětšení prohlížeče na 200 % | Nic se nepřekrývá, vše jde ovládat | |
| 12.3 | Vzhled v šabloně webu (barvy, písmo) | Bloky ladí se šablonou | |

## 13. Úklid

| # | Krok | Očekávaný výsledek | OK / Chyba |
|---|---|---|---|
| 13.1 | **Settings → Delete demo data** | „Demo data deleted.“; demo akce a objednávky zmizely, vaše vlastní akce zůstaly | |
| 13.2 | Plugin deaktivovat a smazat (se zaškrtnutým mazáním dat v Settings) | Bez chyby; tabulky pluginu jsou pryč | |

---

**Výsledek:** fáze 38 je hotová, když je každý krok OK, nebo je chyba
opravená, nebo ji výslovně přijmete jako známé omezení.
