# Příručka pořadatele

Jak s pluginem Skaut Dance Events připravit a prodat ples nebo taneční akci,
přijímat platby a odbavit hosty. Instalaci a nastavení webu popisuje
[provoz.md](provoz.md).

> Administrace zatím nemá český překlad. Názvy tlačítek a polí jsou proto
> uvedeny anglicky tak, jak je uvidíte v rozhraní, např. **Add New Event**.

Vše najdete v menu **Dance Events**. Na síti webů (multisite) má každý web
vlastní akce, sály, objednávky i platby; mezi weby se nic nesdílí.

## Přehled postupu

1. Vytvořit sál (**Halls**) – rozmístit stoly a místa.
2. Vytvořit akci (**Events**) a přiřadit jí sál.
3. Přidat typy vstupenek a ceny, přiřadit je k místům.
4. Vložit na stránku blok mapy sálu a otevřít prodej.
5. Průběžně importovat bankovní výpisy a řešit platby k ověření.
6. V den akce odbavovat hosty (**Check-in**).
7. Po akci exporty, uzavření a anonymizace osobních údajů.

## Role – kdo smí co

Plugin přidává role, které přidělíte v **Uživatelé** WordPressu:

| Role | Smí |
|---|---|
| Administrator | vše včetně nastavení |
| Event Manager | akce, sály, vstupenky, objednávky, platby, check-in, přehledy, exporty |
| Payment Manager | objednávky, platby, přehledy, exporty |
| Check-in Manager | jen check-in |
| Viewer | jen přehledy (**Overview**) |

Každý vidí v menu jen obrazovky, na které má oprávnění. Nastavení (**Settings**)
smí měnit jen administrátor.

## 1. Sál (Halls)

Sál je šablona rozložení: stoly, místa, pódium, parket a další prvky.

- **Add New Hall** – zadejte název, rozměry a v editoru rozmístěte objekty.
  Editor hlídá chyby (např. dvě místa se stejným označením) a uloženou
  změnu odmítne, pokud mezitím sál upravil někdo jiný.
- **Duplicate** vytvoří kopii, **Export** stáhne sál jako JSON a **Import Hall**
  ho nahraje na jiný web nebo do jiné instalace.
- Smazání sálu neovlivní akce, které ho už používají – akce má vlastní kopii.

## 2. Akce (Events)

**Add New Event**: název, začátek a konec, popis, interní poznámky a
**Maximum tickets per reservation** (kolik míst nebo vstupenek smí jeden
kupující držet najednou).

Volba **Cancel unpaid orders automatically after the payment deadline and grace
period** zapne automatické rušení nezaplacených objednávek (viz kapitola 5).

### Přiřazení sálu

V úpravě akce vyberte **Hall template** a **Assign hall**. Akce si sál
zkopíruje; pozdější úpravy šablony se na ni nepromítnou. Dokud prodej
nezačal, lze kopii obnovit tlačítkem **Load again from template**.

### Stavy akce

| Stav | Význam | Kam dál |
|---|---|---|
| Draft | rozpracovaná | Preparing |
| Preparing | příprava, veřejnost ji nevidí | Draft, Sales Open |
| Sales Open | prodej běží | Sales Paused, Closed |
| Sales Paused | prodej pozastaven | Sales Open, Closed |
| Closed | prodej ukončen | Archived, Sales Paused |
| Archived | archiv | Closed |

„Vyprodáno“ není stav – plugin ho pozná z obsazenosti.

Jakmile se prodej poprvé otevře, zamkne se přiřazení míst, druh typu
vstupenky, mazání typů vstupenek a snížení kapacity.

## 3. Typy vstupenek a ceny

V úpravě akce v části **Ticket types** → **Add ticket type**:

- **Kind**: **Seated** (konkrétní místo u stolu) nebo **Standing** (bez místa,
  jen kapacita).
- **Price (CZK)** – např. `350` nebo `349.50`. Ceny počítá vždy server;
  prohlížeči se nevěří.
- **Whole table price** – cena za celý stůl (jen u míst k sezení). Kupující
  pak může koupit stůl jako celek; celý stůl se rezervuje najednou, nebo
  vůbec.
- **Sales start / Sales end** – prázdné = podle akce.
- **Active** a **Hidden from the public page**.
- Změna ceny platí jen pro nové objednávky.

V části **Seat assignment** přiřadíte typy vstupenek ke stolům a místům;
místo bez typu (**— Not for sale —**) se neprodává.

## 4. Veřejná stránka a prodej

Prodej běží přes bloky v editoru stránek (shortcody plugin nemá):

- **Hall map** – mapa sálu s cenami a volnými místy. V nastavení bloku
  vyberte akci.
- **Order** – stránka objednávky pro kupující. Tuto stránku vyberte v
  **Settings → Order page**; odkazují na ni e-maily.

Jak nákup probíhá:

1. Kupující vybere místa nebo stůl. Výběr se na **15 minut** podrží
   (rezervace); poté se místa sama uvolní.
2. Vyplní jméno, příjmení, e-mail, telefon a souhlas a odešle objednávku.
3. Dostane e-mail s variabilním symbolem, údaji k platbě a QR Platbou;
   splatnost je **3 dny**.
4. Stav objednávky vidí přes odkaz z e-mailu na stránce s blokem Order.

Mapa se při otevřené stránce sama obnovuje, takže kupující vidí aktuální
obsazenost. Dvě osoby nemohou koupit totéž místo.

## 5. Objednávky (Orders)

Seznam lze filtrovat podle akce, stavu nebo hledat podle VS, jména či
e-mailu. V detailu objednávky jsou položky, platby, historie a odeslané
e-maily.

### Stavy objednávky

| Stav | Význam |
|---|---|
| Pending payment | čeká na platbu |
| Overdue | po splatnosti |
| Paid | zaplaceno |
| Cancelled | zrušeno, místa jsou uvolněna |

Přechody: čekající → zaplacená / po splatnosti / zrušená; po splatnosti →
zaplacená / znovu čekající (prodloužení) / zrušená; zaplacená → zrušená.
Zrušenou objednávku nelze obnovit.

### Akce v detailu

- **Extend deadline** – prodloužit splatnost.
- **Mark paid** – označit zaplaceno (např. hotovost); poznámka je povinná.
- **Resend order email** – poslat znovu potvrzení.
- **Cancel order** – zrušit, uvolnit místa a poslat e-mail. Vrácení peněz
  řešíte mimo plugin.
- Úprava kontaktu a jmen hostů (**Save contact and attendees**).

Pokud mezitím objednávku změnil někdo jiný, akce se neprovede a plugin vás
vyzve k obnovení stránky.

### Automatické e-maily a rušení

- Den před splatností dostane kupující připomínku.
- Po splatnosti přejde objednávka do stavu **Overdue** a kupující dostane
  upozornění.
- Je-li u akce zapnuté automatické rušení, zruší se objednávka **24 hodin
  po splatnosti** a kupující dostane e-mail.

## 6. Platby (Payments)

Plugin páruje bankovní převody podle variabilního symbolu.

### Import výpisu

1. Stáhněte z bankovnictví výpis ve formátu CSV (UTF-8 nebo Windows-1250).
2. **Import bank statement** → vyberte soubor a **Format**: **Fio banka**, nebo
   **Other bank** s vlastním mapováním sloupců (**Column mapping**; povinné
   jsou datum a částka).
3. **Upload and preview** ukáže, kolik plateb je nových, už importovaných,
   odchozích nebo chybných. **Import payments** import potvrdí.

Importují se jen příchozí platby; stejný výpis lze nahrát znovu bez
duplicit. Najednou nejvýše 5000 řádků.

### Párování

Plugin sám označí objednávku jako zaplacenou jen tehdy, když platba přesně
a jednoznačně odpovídá (stejný VS, měna i částka, případně spolu s dřívějšími
částečnými platbami). Vše ostatní čeká ve filtru **Needs review** s důvodem:

- neznámý variabilní symbol,
- jiná měna,
- objednávka je zrušená nebo už zaplacená,
- částečná platba nebo přeplatek.

V **Review payment** zvolíte:

- **Link and mark order paid** – přiřadit k objednávce a označit zaplaceno
  (při jiné částce je nutná poznámka),
- **Link without changing the order** – jen přiřadit,
- **Resolve with note** – vyřešit s poznámkou (např. vráceno na účet).

Vyřešenou platbu lze vrátit k ověření (**Return to review**); již provedené
změny objednávek zůstávají.

## 7. Check-in

**Vstupenky v PDF:** po zaplacení dostane zákazník e-mail s přílohou PDF:
akce, datum a místo, číslo objednávky, všechny vstupenky (typ, stůl/místo,
jméno), celková cena a **jeden QR kód za celou objednávku** – hosté chodí
spolu. Stejný QR kód a tlačítko **Download tickets (PDF)** jsou i na stránce
objednávky.

**Skenování:** v den akce otevřete **Check-in** a vyberte akci. Nahoře je
**Scan tickets**:
- **Scan with camera** zapne kameru mobilu (prohlížeč se zeptá na povolení);
- USB nebo Bluetooth čtečka čárových kódů píše do pole **Ticket code**.

Po naskenování se ukáže objednávka: **zelená** = zaplaceno, všechny dosud
neodbavené vstupenky jsou zaškrtnuté. Kdo nepřišel, toho odškrtněte
a stiskněte **Check in N tickets**. Opozdilce odbavíte dalším skenem stejného
kódu. **Oranžová** = všichni už jsou uvnitř, **červená** = nezaplaceno, jiná
akce nebo neplatný kód – nepouštět. Skenování potřebuje internet; dva vchody
naráz stejnou vstupenku nepustí.

**Bez QR:** hledejte podle jména, variabilního symbolu, místa nebo stolu.
**Check in** odbaví vstupenku, **Undo check-in** odbavení vrátí. Odbavit jde
jen zaplacenou objednávku.

## 8. Přehled a exporty (Overview)

Přehled ukazuje prodej, tržby, obsazenost, prodej po dnech, stav plateb a
odbavení. Exporty CSV (pro Excel, středník, UTF-8): objednávky, vstupenky,
zákazníci a seznam pro check-in za akci a platby za celý web. Soubory obsahují osobní údaje – uchovávejte je
bezpečně a po použití smažte. Kdo a kdy exportoval, je vidět v **Latest
exports**.

## 9. Osobní údaje (GDPR)

- **Export a výmaz na žádost**: WordPress **Nástroje → Exportovat / Smazat
  osobní údaje** – plugin do nich přidává objednávky podle e-mailu.
- **Anonymizace objednávky** (detail objednávky) nebo **všech objednávek
  akce** (přehled akce): smaže jména, e-maily, telefony a jména hostů.
  Částky, variabilní symboly, platby a historie zůstanou. Pro potvrzení se
  opisuje VS objednávky, resp. název akce. Objednávka s platbou čekající na
  ověření se přeskočí – nejprve platbu vyřešte. Anonymizaci nelze vrátit.

Doporučený postup po akci: dořešit platby → exporty → uzavřít akci
(**Closed**) → anonymizovat → archivovat (**Archived**).
