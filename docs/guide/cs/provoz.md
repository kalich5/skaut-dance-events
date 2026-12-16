# Instalace a provoz

Pro správce webu: instalace, nastavení, plánované úlohy, zálohy, odinstalace
a řešení problémů. Práci s akcemi popisuje [poradatel.md](poradatel.md).

## Požadavky

- WordPress **7.0** nebo novější, PHP **8.3** nebo novější.
- MySQL / MariaDB s tabulkami InnoDB (transakce a zámky řádků).
- Doporučeno PHP rozšíření **GD** – bez něj e-maily neobsahují obrázek
  QR Platby (údaje k platbě v textu zůstanou).
- Funkční odesílání e-mailů z WordPressu (ideálně SMTP plugin).
- WooCommerce ani jiný plugin není potřeba.

## Instalace

1. Stáhněte `skaut-dance-events.zip` z GitHub Release (nebo sestavte podle
   [DEVELOPMENT.md](../../DEVELOPMENT.md)).
2. **Pluginy → Instalace pluginů → Nahrát plugin** a ZIP aktivujte.
3. Při aktivaci se vytvoří tabulky `{prefix}sd_*` a role pluginu.

Zip z větve repozitáře (tlačítko „Code → Download ZIP“) nepoužívejte –
chybí v něm sestavené skripty bloků.

### Síť webů (multisite)

- **Aktivace pro celou síť** vytvoří tabulky a role na všech webech a na
  každém nově založeném webu.
- **Aktivace na jednom webu** připraví jen tento web.
- Data každého webu jsou oddělená (vlastní tabulky s prefixem webu).
- Smazáním webu se smažou i jeho tabulky pluginu.

### Aktualizace

Nahrajte novou verzi ZIPu (WordPress nabídne nahrazení). Databáze se
aktualizuje automaticky při prvním načtení. Pokud aktualizace selže, zobrazí
se administrátorům upozornění; plugin to zkouší znovu a ponechá poslední
funkční verzi schématu. Podrobnosti jsou v logu serveru.

## Nastavení (Dance Events → Settings)

| Pole | Význam |
|---|---|
| **Bank account** | český účet ve tvaru `předčíslí-číslo/banka`, např. `19-2000145399/0800`. Plugin z něj vytvoří IBAN pro QR Platbu. Prázdné = žádné platební údaje. |
| **Account holder** | jméno majitele účtu |
| **Order page** | stránka s blokem **Order**; odkazují na ni e-maily |
| **Delete data on uninstall** | viz Odinstalace |
| **Emails** | jméno a adresa odesílatele, vlastní předmět a text pěti e-mailů |

E-maily: vytvořená objednávka, připomínka platby, po splatnosti, zrušení,
přijatá platba. Prázdné pole = výchozí text. Zástupné symboly:
`{first_name} {last_name} {event} {variable_symbol} {amount} {due_date}
{site} {payment_details} {order_link}`.

Po instalaci také doplňte **Nastavení → Soukromí**: plugin do návrhu zásad
ochrany osobních údajů přidává vlastní odstavec.

## Plánované úlohy (WP-Cron)

Každých 5 minut běží:

| Hook | Úloha |
|---|---|
| `skaut_dance_events_reservation_cleanup` | uvolní propadlé 15minutové rezervace |
| `skaut_dance_events_order_expiry` | objednávky po splatnosti → Overdue, po 24 h případně zrušení |
| `skaut_dance_events_email_queue` | odešle frontu e-mailů a připomínky |

WP-Cron běží jen při návštěvách webu. Pro spolehlivý provoz nastavte
skutečný cron a v `wp-config.php` `define( 'DISABLE_WP_CRON', true );`:

```
*/5 * * * * wp cron event run --due-now --path=/cesta/k/wordpressu --quiet
```

Na síti webů spusťte příkaz pro každý web (`--url=...`), např. ve smyčce
přes `wp site list --field=url`.

Propadlé rezervace se uvolňují i průběžně při nákupu, takže zpožděný cron
neblokuje místa.

## Zálohy

Všechna transakční data (akce, sály, objednávky, platby, check-in, fronta
e-mailů) jsou ve vlastních tabulkách `{prefix}sd_*`, ne v příspěvcích.
Zálohovací plugin musí zálohovat **celou databázi**, nejen standardní
tabulky WordPressu. Nastavení pluginu je v tabulce options
(`skaut_dance_events_*`). Ruční záloha:

```
wp db export zaloha.sql --tables=$(wp db tables 'wp_sd_*' --format=csv)
```

(prefix `wp_` nahraďte prefixem vašeho webu; na multisite má každý web
vlastní, např. `wp_2_sd_*`.)

## Odinstalace

- **Deaktivace** jen zastaví plánované úlohy; data zůstávají.
- **Smazání pluginu** odstraní role a technická nastavení. Tabulky s daty
  smaže **jen tehdy**, když je v nastavení zaškrtnuto **Delete data on
  uninstall** (na multisite se rozhoduje za každý web zvlášť). Smazání
  tabulek je nevratné a týká se i objednávek a plateb – nejdřív zálohujte.

## Řešení problémů

| Příznak | Co zkontrolovat |
|---|---|
| Upozornění „the database update … failed“ | log serveru (práva uživatele databáze CREATE/ALTER/INDEX); plugin to zkusí znovu |
| Nechodí e-maily | odesílání e-mailů WordPressu (SMTP), běh cronu, adresa odesílatele v nastavení |
| E-mail bez QR kódu | chybí PHP rozšíření GD, nebo není vyplněný bankovní účet |
| Mapa sálu se nezobrazí | akce musí mít přiřazený sál a být ve stavu prodeje; blok musí mít vybranou akci |
| Objednávky nepřecházejí po splatnosti | cron neběží – viz Plánované úlohy |
| Import výpisu „columns were not found“ | zvolený formát / mapování sloupců neodpovídá hlavičce CSV |
| Prázdný editor sálu nebo bloky | ZIP bez složky `build/` – nainstalujte balíček z Release |

## Ukázková data (demo)

Pro školení a zkoušení (ne na ostrém webu s prodejem):

```
wp skaut-dance-events demo create --user=admin
wp skaut-dance-events demo delete
```

Vytvoří sál `[DEMO] Sokolovna` a akci `[DEMO] Skautský ples` v prodeji s typy
vstupenek, osmi objednávkami ve všech stavech, importovanými platbami (dvě
k ověření) a třemi odbaveními. Kupující jsou smyšlení (`@example.org`) a
žádný e-mail se neodešle. `delete` smaže přesně tato data a nic jiného. Na
síti webů přidejte `--url=` webu.
