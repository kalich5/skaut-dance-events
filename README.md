# Skaut Dance Events

Plugin pro WordPress na prodej vstupenek na skautské plesy a taneční akce:
sály se stoly a místy, online výběr míst, objednávky, platba převodem s QR
kódem, párování plateb z bankovního výpisu a odbavení u vstupu. Funguje na
samostatném webu i v síti webů (Multisite) a nepotřebuje WooCommerce.

- WordPress 7.0+, PHP 8.3+, verze 0.1.0
- Měna CZK, platba bankovním převodem (QR Platba)
- Veřejná část jen jako bloky editoru, bez shortcodů

## Jak to funguje

### 1. Příprava akce (administrace)
1. **Sál:** v editoru sálu nakreslíte stoly (kulaté a obdélníkové), místa,
   parket, pódium a popisky. Rozvržení se uloží jako šablona sálu a lze ho
   použít pro více akcí.
2. **Akce:** název, termín, místo, kapacita, limit vstupenek na objednávku,
   splatnost a začátek a konec prodeje. Akce prochází stavy koncept →
   příprava → prodej otevřen (lze pozastavit) → uzavřená → archivovaná.
3. **Typy vstupenek:** ceny (počítané přesně v haléřích), místa k sezení
   i na stání, volitelně cena za celý stůl. Typy se přiřadí stolům v sále
   akce.

### 2. Nákup (veřejný web)
1. Na stránku vložíte blok **Mapa sálu** a vyberete akci; blok **Objednávka**
   ukazuje zákazníkovi jeho objednávku (odkaz z e-mailu).
2. Návštěvník klikne na místa, celé stoly nebo přidá vstupenky na stání.
   Vybraná místa se mu **drží 15 minut**; ostatní je na mapě vidí jako
   rezervovaná. Dva lidé nikdy nedostanou stejné místo – rozhoduje server
   v databázové transakci.
3. Vyplní jméno, e-mail, telefon a souhlas a odešle objednávku. Cenu vždy
   počítá server, ne prohlížeč.
4. Hned vidí **variabilní symbol, číslo účtu, částku a QR Platbu** a dostane
   e-mail s odkazem na svou objednávku.

Mapa jde ovládat klávesnicí i čtečkou obrazovky (WCAG 2.2 AA) a na mobilu má
spodní lištu s výběrem.

### 3. Platby
1. Pokladník nahraje **výpis z banky** (Fio nebo CSV jiné banky s nastavením
   sloupců), zkontroluje náhled a importuje. Opakovaný import nepřidá platby
   dvakrát.
2. Platby se **spárují podle variabilního symbolu**. Přesná platba objednávku
   automaticky zaplatí. Nejasné případy (neznámý VS, jiná částka, jiná měna,
   už zaplacená objednávka) se nikdy nezaplatí samy a čekají na ruční
   kontrolu.
3. Zákazník dostává e-maily: objednávka vytvořena, upomínka platby, po
   splatnosti, zaplaceno, zrušeno. Po splatnosti se objednávka podle nastavení
   akce může sama zrušit a uvolnit místa.

### 4. Správa a přehledy
- **Objednávky:** hledání, detail s historií, prodloužení splatnosti, ruční
  zaplacení (např. hotově), zrušení s uvolněním míst, opětovné poslání e-mailu.
- **Přehled akce:** prodej, obsazenost, tržby, prodej po dnech a stav plateb.
- **Exporty CSV** (pro Excel): objednávky, vstupenky, zákazníci, seznam pro
  vstup, platby.
- **GDPR:** anonymizace objednávky nebo celé akce, napojení na export a výmaz
  osobních údajů ve WordPressu.

### 5. U vstupu
Po zaplacení dostane zákazník **PDF se vstupenkami** (příloha e-mailu, ke
stažení i ze stránky objednávky): akce, stoly a místa, počet lístků a **jeden
QR kód za celou objednávku**. Na stránce **Check-in** se kód skenuje kamerou
mobilu nebo čtečkou; ukáže se objednávka, obsluha odškrtne, kdo chybí,
a potvrdí. Zelená = zaplaceno, oranžová = už uvnitř, červená = nepouštět.
Kód je podepsaný, nedá se uhodnout ani přenést na jiný web. Bez QR jde
vstupenku dohledat podle jména, VS, místa nebo stolu; omyl jde vrátit.

### Role a oprávnění
Kromě administrátora jsou role **správce akcí**, **správce plateb**,
**obsluha vstupu** a **jen čtení**; každá smí jen svou část.

## Instalace a provoz
1. Stáhněte ZIP z [Releases](https://github.com/kalich5/skaut-dance-events/releases)
   a nahrajte ho ve WordPressu (Pluginy → Přidat nový → Nahrát plugin).
2. V nastavení pluginu vyplňte **číslo účtu a majitele**, stránku
   s blokem Objednávka a texty e-mailů.
3. V síti webů má každý web vlastní data, tabulky a nastavení.

Ukázková data pro školení (ne na ostrém webu):

```
wp skaut-dance-events demo create --user=admin
wp skaut-dance-events demo delete
```

Bez WP-CLI (běžný hosting): **Dance Events → Settings → Demo data**.
Scénář akceptačního testu: [docs/uat/admin-uat.cs.md](docs/uat/admin-uat.cs.md).

Podrobné návody (česky):
- [Návod pro pořadatele](docs/guide/cs/poradatel.md)
- [Instalace a provoz](docs/guide/cs/provoz.md) – cron, zálohy, odinstalace,
  řešení potíží

Administrace je zatím jen v angličtině.

## Pro vývojáře
- Sestavení: `composer install`, `npm ci && npm run build`; instalační ZIP
  vytvoří `bin/package.sh` → `dist/skaut-dance-events.zip`.
- Testy: PHPUnit (unit i integrační, i na Multisite), Vitest, Playwright E2E
  nad hotovým ZIPem, zátěžové testy souběhu, smoke test instalace, PHPCS
  (WPCS), PHPStan a Plugin Check. Vše běží v GitHub Actions.
- Vydání: zvýšit `Version` v `skaut-dance-events.php` a `Stable tag`
  v `readme.txt`, pak pushnout tag `vX.Y.Z`; ZIP se přiloží k GitHub Release.
- Data jsou ve vlastních tabulkách `{prefix}sd_*`, peníze v haléřích (celá
  čísla), REST API `skaut-dance-events/v1`. Šablony a barvy lze přepsat
  v šabloně webu.

Dokumentace (anglicky): [vývoj](docs/DEVELOPMENT.md),
[architektura](docs/ARCHITECTURE.md), [testy](docs/TESTING.md),
[REST API](docs/API.md), [rozhodnutí (ADR)](docs/decisions/),
[stav implementace](docs/IMPLEMENTATION-STATUS.md). Projekt se staví po
fázích podle [docs/MASTER.md](docs/MASTER.md); pravidla pro AI asistenta
jsou v [CLAUDE.md](CLAUDE.md).
