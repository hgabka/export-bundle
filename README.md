# hgabka/export-bundle

Exportok Symfony projektekhez: **egy export egy osztály**, és ugyanaz az osztály kiírható CSV-ként, XLSX-ként (vagy régi XLS-ként), XML-ként vagy JSON-ként. Letölthető kérésre, vagy fix helyre mentett fájlként (árlista, feed) frissíthető. Sonata Admin mellett letöltő felületet is ad. Adatbázistáblát nem hoz létre.

## Telepítés

PHP 8.4, Symfony 7.3 vagy 8 és PhpSpreadsheet 5 kell hozzá. A csomag a GitHubról települ:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/hgabka/export-bundle.git", "no-api": true }
]
```

```bash
composer require hgabka/export-bundle
```

`config/bundles.php`: `Hgabka\ExportBundle\HgabkaExportBundle::class => ['all' => true],`

Az admin felülethez (csak ha van Sonata Admin):

```yaml
# config/routes.yaml: az admin előtagja (és tűzfala) alá
hgabka_export:
    resource: '@HgabkaExportBundle/config/routes.php'
    prefix: /admin
```

## Egy export

```php
namespace App\Export;

use App\Entity\Product;
use App\Repository\ProductRepository;
use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;

#[AsExport(code: 'products', label: 'Termékek', group: 'Webshop')]
class ProductExport extends AbstractExport
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    public function source(ExportContext $context): iterable
    {
        return $this->products->createQueryBuilder('p')->orderBy('p.name')->getQuery()->toIterable();
    }

    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns
            ->add('name', 'Név')
            // pontokkal a kapcsolatokon át; hiányzó márka = üres cella, elírt név = hiba
            ->add('brand.name', 'Márka')
            ->add('price', 'Ár', numberFormat: '#,##0')
            ->add('ean', 'EAN', width: 18)
            ->add('createdAt', 'Felvéve', dateFormat: 'Y-m-d')
            // a value a sort kapja, a formatter az értéket (és a sort)
            ->add('stock', 'Készlet', value: static fn (Product $p): string => $p->getStock() > 0 ? 'van' : 'nincs')
            ->add('description', 'Leírás', formatter: static fn (?string $text): string => strip_tags((string) $text))
        ;
    }
}
```

A sorok lehetnek objektumok vagy tömbök. A címkék fordítási kulcsok is lehetnek. Ha nincs ilyen fordítás, maga a szöveg jelenik meg.

Ennyi elég: az export megjelenik a `/admin/exports` oldalon XLSX és CSV gombbal, az oldalsó menüben pedig az „Exportok” csoport.

A felületnek két, külön oldala van, mindkettő a Sonata listáinak kinézetével, „Szűrők” dobozzal:

| Oldal | Mit mutat | Szűrhető |
|---|---|---|
| Letöltések (`/admin/exports`) | a kérésre letöltött exportok | név, csoport |
| Árlisták (`/admin/exports/pricelists`) | a publikált fájlok (`publish`) | név, csoport, fájl, állapot |

A menüpontok közül csak az látszik, amelyikben a felhasználónak van joga legalább egy exporthoz. A paraméteres export űrlapjáról „Vissza” gomb visz a listára.

### A letöltött fájl neve

Alapból az osztálynév és a dátum: `EanListExport` → `ean_list_2026-12-24.xlsx`. A `filename()` felülírásával állítható; a kiterjesztést a bundle teszi hozzá a formátum szerint.

```php
public function filename(ExportContext $context): string
{
    return 'rendelesek_' . date('Y-m-d_H-i'); // rendelesek_2026-12-24_14-05.xlsx
}
```

A `$context`-ből a formátum (`$context->format`) és a paraméteres export űrlapjának adatai (`$context->get('from')`) is elérhetők. Ékezetes név is lehet; a `/`, `\` és `%` helyére `_` kerül. A publikált fájl nevét nem ez, hanem az `AsExport` `publish` mezője adja.

### Cellaérték: `value` és `formatter`

| Paraméter | Mit kap | Mire való |
|---|---|---|
| `value` | `($row, $number)`: a teljes sor és a sorszáma (1-től) | az érték előállítása a sorból |
| `formatter` | `($value, $row)`: az érték és a teljes sor | a meglévő érték alakítása |

Az érték a `value`-ból jön, ha nincs, akkor a `path` (alapból az oszlop neve) alapján; a `formatter` ezután fut le. A nem használt paraméter elhagyható a closure-ből. A sorszámot csak a `value` kapja meg.

```php
$columns
    ->add('number', '#', value: static fn (Product $p, int $number): int => $number)
    // az érték a "price" tulajdonságból jön, a pénznem a sorból
    ->add('price', 'Ár', formatter: static fn (?float $price, Product $p): string => $price . ' ' . $p->getCurrency())
    // együtt: előbb a value, utána a formatter
    ->add('title', 'Megnevezés', value: static fn (Product $p): string => $p->getBrand()?->getName() . ' ' . $p->getName(), formatter: static fn (string $title): string => mb_strtoupper($title));
```

### Az `AsExport` mezői

| Mező | Mire való |
|---|---|
| `code` | egyedi azonosító (betű, szám, `_`, `-`) |
| `label`, `group` | név és csoport a felületen |
| `formats` | csak ezek tölthetők le, a publikált fájl az első szerint készül; ha kimarad: `XmlExportInterface` esetén `[Format::Xml]`, egyébként `[Format::Xlsx, Format::Csv]` |
| `role` | ki látja és töltheti le; üresen a `default_role` (`ROLE_SUPER_ADMIN`) |
| `admin` | egy Sonata admin osztálya vagy szolgáltatásazonosítója: az export a listájából indul (lásd „Admin lista exportja”) |
| `protected` | a publikált fájl csak titkos tokenes linken érhető el (lásd „Védett feed”) |
| `publish` | fájlnév: ettől lesz publikált export (lásd lent) |
| `minRows`, `maxDrop` | a publikált fájl védelme a gyanúsan kevés sortól (lásd „Feed-védelem”) |
| `background` | a letöltés a háttérben készül (lásd „Nagy export a háttérben”) |

### Használat kódból

```php
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Exporter;

public function __construct(private Exporter $exporter, private ProductExport $products) {}

// letöltés egy controllerből
return $this->exporter->toResponse($this->products, Format::Xlsx, filename: 'termekek');

// mentés fájlba; visszaadja a sorok számát
$rows = $this->exporter->toFile($this->products, '/srv/data/termekek.csv', Format::Csv);
```

Attribútum nélkül is működik: ilyenkor nincs a listán, csak kódból hívható. A kód alapján az `ExportRegistry::get('products')` adja vissza.

A fájl először ideiglenes néven készül, és csak a végén kerül a helyére: olvasó nem lát félkész fájlt, hiba esetén pedig a régi marad.

## Rokon exportok: öröklés

Az azonos nevű `add` az eredeti helyén cseréli le az oszlopot.

```php
#[AsExport(code: 'products_partner', label: 'Partner árlista')]
class PartnerProductExport extends ProductExport
{
    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        parent::columns($columns, $context);

        $columns
            ->add('price', 'Nettó ár', value: static fn (Product $p): int => (int) round($p->getPrice() / 1.27))
            ->remove('stock', 'description')
            ->reorder('ean', 'name')   // ezek kerülnek előre
        ;
    }
}
```

## Paraméterek

Ha az export megvalósítja a `ParameterizedExportInterface`-t, a felület letöltés előtt kirakja az űrlapot (`symfony/form` kell hozzá):

```php
class OrderExport extends AbstractExport implements ParameterizedExportInterface
{
    public function formType(): string
    {
        return PeriodType::class; // két DateType: from, to
    }

    public function formOptions(): array
    {
        return [];
    }

    public function source(ExportContext $context): iterable
    {
        return $this->orders->between($context->get('from'), $context->get('to'));
    }

    // columns() ...
}
```

Kódból: `$exporter->toResponse($orderExport, Format::Csv, ['from' => $from, 'to' => $to])`.

## Admin lista exportja

Egy Sonata lista exportja ugyanolyan export osztály, csak a sorokat nem az osztály adja: a lista aktuális szűrése és rendezése szerint jönnek, minden lapról.

### Mi kell hozzá

1. `sonata-project/doctrine-orm-admin-bundle` (ORM-es admin; más modellkezelő listája nem exportálható).
2. A bundle útvonalai az admin előtagja alatt (lásd „Telepítés”); nélkülük a gombok nem jelennek meg.
3. Egy `AbstractAdminExport`-ból származó export osztály, az `AsExport` `admin` mezőjével. Az érték az admin osztálya vagy szolgáltatásazonosítója (pl. `admin.order`); ha ugyanazt az osztályt több admin használja, az azonosító kell. Rossz érték a konténer fordításakor hiba.
4. A felhasználónak az export `role`-ja (alapból `ROLE_SUPER_ADMIN`) **és** az admin `export` joga (role alapú biztonsági kezelőnél az `admin.order` azonosítójú adminnál `ROLE_ADMIN_ORDER_EXPORT`, a szuperadminnak megvan).
5. Ajánlott: a Sonata saját exportjának kikapcsolása az adminban (lásd lent).

Az adminban ezen kívül nem kell semmit módosítani.

```php
use Hgabka\ExportBundle\Export\AbstractAdminExport;

#[AsExport(code: 'orders', label: 'Rendelések', admin: OrderAdmin::class, formats: [Format::Xlsx, Format::Csv])]
class OrderListExport extends AbstractAdminExport
{
    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns->add('number', 'Rendelésszám')->add('customer.name', 'Vevő')->add('total', 'Összeg');
    }
}
```

Az admin listájának fejlécében formátumonként megjelenik egy gomb (kettőtől a „Műveletek” menüben). A lekérdezést az admin építi fel, így a `configureQuery` korlátozásai érvényesek. A „Letöltések” oldalon ez az export nem jelenik meg, és nem publikálható.

A Sonata saját exportgombjait érdemes ilyenkor kikapcsolni az adminban:

```php
public function getExportFormats(): array
{
    return [];
}
```

Korlátok: gyerek admin listája nem exportálható; több elemű (to-many) kapcsolat szerinti rendezést az export figyelmen kívül hagy, ahogy a Sonata sajátja is. A sorokat a `rows()` metódus adja, felülírható.

## Nagy export a háttérben

Ha egy letöltés olyan sokáig tart, hogy a webszerver időkorlátja elvágná, kérd háttérben:

```php
#[AsExport(code: 'orders', label: 'Megrendelések', background: true)]
class OrderExport extends AbstractExport
```

A „Letöltések” oldalon a formátum gombja (paraméteres exportnál az űrlap elküldése után) a kérést sorba teszi. A fájlt a `hgabka:export:run-queued` parancs készíti el, az oldal „Saját exportjaim” táblája mutatja az állapotát (várakozik, készül, kész, hibás), onnan tölthető le és törölhető. Az oldal addig 15 másodpercenként frissül.

### A parancs futtatása

**[hgabka/cron-bundle](https://github.com/hgabka/cron-bundle) mellett** nincs teendő: a parancs percenként fut, az admin futási listájában is látszik. Amíg egy export készül, a következő perc nem indít másodikat. Az időkorlát egy óra, YAML-ból átírható vagy a feladat kikapcsolható:

```yaml
hgabka_cron:
    jobs:
        hgabka:export:run-queued:
            timeout: 7200
```

**cron-bundle nélkül** vedd fel a szerver crontabjába, annak a felhasználónak a nevében, aki a webet is futtatja:

```
* * * * * cd /var/www/projekt && php bin/console hgabka:export:run-queued --env=prod --no-debug >> /dev/null 2>&1
```

Két példány itt sem fut egyszerre: a parancs zárolja a sort, a második azonnal kilép. A cron-bundle időkorlátja, hibaértesítése és futási listája ilyenkor nincs meg.

A parancs csak olyan projektben van, amelyikben van `background: true` export. Ha egy kérés 5 percnél régebben várakozik, és semmi sem készül, az oldal figyelmeztet, hogy a parancs nem fut.

### Jó tudni

- **Ki kapja meg:** a fájlt csak az tölti le, aki kérte, és amíg az export jogosultsága megvan. Ha a [hgabka/notification-bundle](https://github.com/hgabka/notification-bundle) fent van, neki szól, hogy elkészült vagy nem sikerült.
- **Kinek a nevében fut:** a kérő van „belépve”, az ő nyelvén és a kérés domainjével, így a jogosultságtól függő lekérdezés, a fordítás és a linkek ugyanazt adják. A Doctrine-ban tárolt felhasználó futáskor újra betöltődik (csak az azonosítója van a lemezen).
- **Paraméterek:** a beküldött űrlapadat tárolódik, és futáskor az űrlap dolgozza fel újra, ezért az entitás- és dátummezők ugyanúgy érkeznek. Az űrlap és az export ne támaszkodjon a munkamenetre (session): a parancsban nincs.
- **Takarítás:** a kész fájlok `keep_days` (alapból 7) nap után törlődnek. Egy megszakadt futás kérése a következő futáskor „hibás” lesz.
- **Deploy:** a `var/export` legyen megosztott könyvtár (Deployer: `shared_dirs`), különben a kérések és a fájlok elvesznek.
- Publikált fájl nem kérhető háttérben: azt a `hgabka:export:publish` parancs amúgy is előre elkészíti.

### Admin lista a háttérben

Az `AbstractAdminExport` leszármazottja is kérhető háttérben:

```php
#[AsExport(code: 'orders', label: 'Megrendelések', admin: OrderAdmin::class, background: true)]
class OrderExport extends AbstractAdminExport
```

A lista fejlécében lévő gomb (órás ikon) a kérést sorba teszi, és a „Letöltések” oldalra visz. A fájlba az kerül, amit a lista a kéréskor mutatott: ugyanazok a szűrők, ugyanaz a rendezés és az admin állandó (persistent) paraméterei. A sorok a futáskori adatbázisból jönnek. A lekérdezés a kérő nevében fut, így a jogosultság szerinti szűrés (például a `configureQuery()`-ben) ugyanúgy érvényes, és az exportjogot a bundle futáskor és letöltéskor is ellenőrzi. Ami csak a felhasználó munkamenetében (session) van meg, az a parancsban nincs.

## Publikált exportok (árlisták, feedek)

```php
#[AsExport(code: 'pricelist', label: 'Árlista', formats: [Format::Csv], publish: 'arlista.csv')]
class PriceListExport extends ProductExport
{
}
```

A `publish`-sel megadott export fix nevű fájl, az első felsorolt formátumban.

```bash
bin/console hgabka:export:publish              # mind
bin/console hgabka:export:publish pricelist    # csak ez
```

Az „Árlisták” oldalon frissíteni lehet egyenként vagy mindet; egy árlista ki- és bekapcsolható (kikapcsoláskor a fájl törlődik), és látszik az utolsó frissítés ideje. A kijelölt sorokra a lábléc legördülőjéből egyszerre futtatható a frissítés (a kikapcsoltak kimaradnak), a bekapcsolás és a kikapcsolás (megerősítő kérdéssel). Ha egy export hibázik, a régi fájlja marad, a többi pedig elkészül; a parancs ilyenkor hibakóddal lép ki.

Kódból, például árváltozás után:

```php
use Hgabka\ExportBundle\Publish\Publisher;

$this->publisher->publish('pricelist');   // null: ki van kapcsolva
$this->publisher->url('pricelist');       // /export/arlista.csv
```

A publikált fájl a `formats` első eleme szerint készül, a neve a `publish`. Ha a név kiterjesztése egy másik ismert formátumé (`csv`, `xlsx`, `xls`, `json`, `xml`), az már a konténer fordításakor hiba; más kiterjesztés (pl. `arlista.txt`) használható.

```php
#[AsExport(code: 'arlista', label: 'Árlista', formats: [Format::Csv], publish: 'arlista.csv')]  // jó
#[AsExport(code: 'arlista', label: 'Árlista', formats: [Format::Csv], publish: 'arlista.xlsx')] // hiba
```

### Védett feed

A publikált fájl alapból a `public` mappába kerül: aki tudja vagy kitalálja a címét, letöltheti. `protected: true` mellett a fájl a web gyökerén kívülre kerül, és csak titkos tokent tartalmazó linken érhető el, belépés nélkül:

```php
#[AsExport(code: 'partner_prices', label: 'Partner árlista', formats: [Format::Csv], publish: 'partner.csv', protected: true)]
```

```yaml
# config/routes.yaml: előtag NÉLKÜL, és minden „mindent elkapó” útvonal előtt
hgabka_export_public:
    resource: '@HgabkaExportBundle/config/public_routes.php'
```

A link (`https://pelda.hu/export-feed/<token>/partner.csv`) az „Árlisták” oldalon másolható ki. Az „Új link” gomb tokent cserél, a régi link azonnal megszűnik. Rossz token, kikapcsolt vagy még el nem készült fájl egyaránt 404.

Tudnivalók:

- Egy exportnak egy linkje van. Ha partnerenként külön visszavonható link kell, partnerenként külön (örökölt) export osztály.
- Ha egy eddig nyilvános export lesz védett, futtasd le a `hgabka:export:publish` parancsot: ez törli a `public` mappából a régi fájlt.
- A token a címben van, ezért a webszerver naplójába is bekerül. Érzékeny adatnál ez nem helyettesíti a hitelesítést.
- Ha a tűzfal alapból belépést kér, az `/export-feed` útvonalat `PUBLIC_ACCESS`-re kell állítani.
- A `private_directory` és a `state_file` (itt vannak a tokenek) élje túl a deployt.

Kódból: `$publisher->url('partner_prices')` a tokenes útvonalat adja.

### Megerősítő ablak

A „Mégis frissítem” és az „Új link” gomb megerősítést kér. Ha az admin betölti a [hgabka/utils-bundle](https://github.com/hgabka/utils-bundle) JS-ét, és a layoutban benne van a párbeszédablak váza is, a `myConfirm` jelenik meg, egyébként a böngésző saját ablaka:

```twig
{# az admin layoutjában #}
{% block sonata_header %}
    {% include '@HgabkaUtils/alert/alertify.html.twig' %}
    {{ parent() }}
{% endblock %}
```

### Feed-védelem

Ha a forrás hiba nélkül túl kevés sort ad (elromlott szűrés, üres import), az új fájl nem írja felül a régit:

```php
#[AsExport(code: 'arlista', label: 'Árlista', formats: [Format::Csv], publish: 'arlista.csv', minRows: 100, maxDrop: 30)]
```

| Mező | Alapból | Mikor tartja vissza a fájlt |
|---|---|---|
| `minRows` | `1` | ha ennél kevesebb a sor; `0`: az üres fájl is jó |
| `maxDrop` | nincs | ha a sorok száma ennél több százalékkal esett az utoljára kiírt fájlhoz képest |

Visszatartáskor a régi fájl marad, a parancs hibakóddal lép ki, az „Árlisták” oldalon pedig megjelenik a „visszatartva” címke. Ha a visszaesés jogos, a „Mégis frissítem” gombbal vagy a `--force` kapcsolóval felülírható:

```bash
bin/console hgabka:export:publish arlista --force
```

Kódból: `$publisher->publish('arlista')` ilyenkor `PublishRejectedException`-t dob, `publish('arlista', true)` védelem nélkül ír.

A [hgabka/notification-bundle](https://github.com/hgabka/notification-bundle) mellett a visszatartott vagy hibás fájlról az admin csengője is szól (az export szerepkörének), és az értesítés magától lezárul, amikor a fájl elkészül.

A felhasználó mindkét fajtát külön némíthatja a csengőben (`export_job`: a saját exportjai, `export_publish`: a publikált fájlok hibái). Ehhez a notification-bundle 8.2 kell.

A sorszámok a `state_file`-ban vannak, ezért annak a deployt is túl kell élnie. Saját tároláshoz a `PublishHistoryInterface` aliasolható.

### Időzítés

[hgabka/cron-bundle](https://github.com/hgabka/cron-bundle) mellett a `hgabka:export:publish` beállítás nélkül feladat: **naponta egyszer** minden publikált exportot frissít, és az adminban is megjelenik. A parancs az `#[AsCronJob]` attribútummal van megjelölve; cron-bundle nélkül ennek nincs hatása.

Más ütemezés vagy kikapcsolás YAML-ból:

```yaml
hgabka_cron:
    jobs:
        hgabka:export:publish:
            schedule: '0 * * * *'   # óránként
        # vagy: hgabka:export:publish: false
```

Ha egy árlistának külön ütemezés kell, saját parancsot lehet rá jelölni:

```php
use Hgabka\ExportBundle\Publish\Publisher;
use Hgabka\UtilsBundle\Attribute\AsCronJob;

#[AsCommand(name: 'app:pricelist:publish')]
#[AsCronJob(schedule: '*/15 * * * *')]
final class PublishPriceListCommand extends Command
{
    public function __construct(private readonly Publisher $publisher)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->publisher->publish('pricelist');

        return self::SUCCESS;
    }
}
```

**Deploy:** a célkönyvtár (`public/export`) és az állapotfájl (`var/export/state.json`) maradjon meg a kiadások között (Deployernél `shared_dirs`: `public/export`, `var/export`).

Ha a ki/be állapotot máshol akarod tárolni, valósítsd meg az `ExportStateInterface`-t, és állítsd rá az aliast.

## Formátumok

Egy export csak a `formats`-ban felsorolt formátumokban tölthető le: az admin listán csak ezekhez van gomb, és a letöltő útvonal is ellenőrzi.

```php
#[AsExport(code: 'google', label: 'Google feed', formats: [Format::Xml])]
#[AsExport(code: 'orders', label: 'Rendelések', formats: [Format::Xlsx, Format::Xls])]
```

A beágyazott és ismétlődő értékek (tömb, `XmlElement`, `XmlSequence`) csak XML-ben (a tömb JSON-ban is) értelmesek; CSV-ben és Excelben az ilyen oszlop hibát dob. Ha egy exportnak XML és táblázatos formátum is kell, a `columns()` a készülő formátum szerint dönthet:

```php
public function columns(ColumnSet $columns, ExportContext $context): void
{
    if (Format::Xml === $context->format) {
        $columns->add('images', tag: 'image'); // ismétlődő tagek
    } else {
        $columns->add('images', value: static fn (array $p): string => implode(', ', $p['images']));
    }
}
```

### CSV

Alapból `;` elválasztó, UTF-8 BOM (hogy az Excel jól olvassa), rendes idézőjelezés. A képletnek látszó szövegek (`=`, `+`, `-`, `@` kezdetű, nem szám) aposztrófot kapnak. Gépnek szánt feednél ez kikapcsolandó:

```php
class PartnerFeed extends ProductExport implements CsvExportInterface
{
    public function csvOptions(): CsvOptions
    {
        return new CsvOptions(delimiter: ',', bom: false, encoding: 'ISO-8859-2', escapeFormulas: false);
    }
}
```

### XLSX

[PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet)-tel: félkövér, rögzített fejléc, automatikus vagy megadott oszlopszélesség, számformátum, igazítás. A szöveg mindig szövegként kerül be (az EAN nem lesz szám, a `=...` nem lesz képlet), a számok és dátumok típusosan.

#### Munkalap neve

```php
use Hgabka\ExportBundle\Export\TitledExportInterface;

class OrderExport extends AbstractExport implements TitledExportInterface
{
    public function sheetTitle(ExportContext $context): string
    {
        return 'Rendelések ' . $context->get('year'); // lehet paraméterfüggő
    }

    // source(), columns() ...
}
```

Az Excel legfeljebb 31 karaktert enged, a többi levágódik; a tiltott jelek (`* : / \ ? [ ]`) helyére szóköz kerül. Enélkül a lap neve `Worksheet`.

#### Formázás

Egy oszlop formázása a `style` paraméterrel adható meg (PhpSpreadsheet stílustömb). A fejléc alatti cellákra vonatkozik, az oszloppal együtt mozog (átrendezés, öröklés), a többi formátum figyelmen kívül hagyja:

```php
$columns
    ->add('price', 'Ár', numberFormat: '#,##0', style: ['font' => ['bold' => true, 'color' => ['rgb' => 'CC0000']]])
    ->add('ean', 'EAN', width: 18, style: ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF2CC']]]);
```

Ami nem egy oszlopról szól (összevont cellák, összesítő sor), ahhoz a teljes munkalap:

```php
class StyledExport extends ProductExport implements SpreadsheetExportInterface
{
    public function styleWorksheet(Worksheet $worksheet, int $rows): void
    {
        $worksheet->getStyle('C2:C' . ($rows + 1))->getFont()->getColor()->setRGB('CC0000');
    }
}
```

A teljes munkalap a memóriában épül fel, nagyon nagy exportnál ez korlát lehet.

#### Régi XLS

A `Format::Xls` ugyanazt írja a régi bináris Excel formátumban (`.xls`), ugyanazokkal a formázásokkal; egy munkalapon legfeljebb 65 535 sor fér el.

```php
#[AsExport(code: 'pricelist_xls', label: 'Árlista (XLS)', formats: [Format::Xls], publish: 'arlista.xls')]
```

### XML

Soronként egy elem, oszloponként egy gyerek; az elem neve az oszlop neve (vagy a `tag`). A dokumentum keretét az `XmlExportInterface::xmlOptions()` adja meg:

| `XmlOptions` | jelentés | alapérték |
|---|---|---|
| `root` | a gyökérelem | `items` |
| `row` | egy sor eleme | `item` |
| `rootAttributes` | a gyökér attribútumai, itt adhatók meg a névterek is | `[]` |
| `rowAttributes` | minden sor elemének attribútumai | `[]` |
| `encoding` | pl. `ISO-8859-2` | `UTF-8` |
| `preamble` | szöveges elemek a sorok előtt (`név => szöveg`) | `[]` |
| `wrapper` | elem a gyökér és a sorok között (pl. RSS `channel`) | `null` |

Az `Column` XML-re vonatkozó beállításai: `tag` (elemnév, névtér-előtaggal is), `cdata`, `omitIfEmpty`, `trim` (alapból be). A `cdata`, az `omitIfEmpty` és a `trim` az oszlop beágyazott elemeire is érvényes. Az `&`, `<` és társai maguktól kódolódnak, az XML-ben nem engedett vezérlőkarakterek kimaradnak, az érvénytelen elemnév hibát dob.

#### Egy Google-jellegű feed

```php
#[AsExport(code: 'google', label: 'Google feed', formats: [Format::Xml], publish: 'google.xml')]
class GoogleFeed extends AbstractExport implements XmlExportInterface
{
    public function source(ExportContext $context): iterable
    {
        yield ['id' => 'A-1', 'name' => 'Rózsa & Jázmin', 'price' => 12990, 'images' => ['https://pelda.hu/1.jpg', 'https://pelda.hu/2.jpg'], 'ean' => '5991234567890'];
        yield ['id' => 'A-2', 'name' => 'Levendula', 'price' => 8990, 'images' => [], 'ean' => ''];
    }

    public function xmlOptions(): XmlOptions
    {
        return new XmlOptions(
            root: 'rss',
            row: 'item',
            rootAttributes: ['version' => '2.0', 'xmlns:g' => 'http://base.google.com/ns/1.0'],
            preamble: ['title' => 'Webshop', 'link' => 'https://pelda.hu'],
            wrapper: 'channel',
        );
    }

    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns
            ->add('id', tag: 'g:id')
            ->add('name', tag: 'g:title', cdata: true)
            // attribútum
            ->add('price', tag: 'g:price', value: static fn (array $p): XmlElement => new XmlElement($p['price'], ['currency' => 'HUF']))
            // lista: az elem ismétlődik
            ->add('images', tag: 'g:image_link')
            // nevesített tömb: beágyazott elemek
            ->add('shipping', tag: 'g:shipping', value: static fn (): array => ['g:country' => 'HU', 'g:price' => '990 HUF'])
            ->add('gtin', tag: 'g:gtin', path: 'ean', omitIfEmpty: true)
        ;
    }
}
```

```xml
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">
 <channel>
  <title>Webshop</title>
  <link>https://pelda.hu</link>
  <item>
   <g:id>A-1</g:id>
   <g:title><![CDATA[Rózsa & Jázmin]]></g:title>
   <g:price currency="HUF">12990</g:price>
   <g:image_link>https://pelda.hu/1.jpg</g:image_link>
   <g:image_link>https://pelda.hu/2.jpg</g:image_link>
   <g:shipping>
    <g:country>HU</g:country>
    <g:price>990 HUF</g:price>
   </g:shipping>
   <g:gtin>5991234567890</g:gtin>
  </item>
  <item>
   <g:id>A-2</g:id>
   <g:title><![CDATA[Levendula]]></g:title>
   <g:price currency="HUF">8990</g:price>
   <g:shipping>
    <g:country>HU</g:country>
    <g:price>990 HUF</g:price>
   </g:shipping>
  </item>
 </channel>
</rss>
```

#### Több szint, ismétlődő blokkok

A nevesített tömbből beágyazott elemek lesznek, a lista az elemet ismétli, tetszőleges mélységben. Attribútum bármelyik szinten `XmlElement`-tel adható. A lista mindig **azt az elemet ismétli, amelyik tartalmazza**; ha egy burkoló elemen belül váltakozó tageket kell megadott sorrendben felsorolni, `XmlSequence` való.

```php
$columns
    // két <DELIVERY> blokk
    ->add('deliveries', tag: 'DELIVERY', value: static fn (): array => [
        ['ID' => 'GLS', 'PRICE' => 990],
        ['ID' => 'MPL', 'PRICE' => 1190],
    ])
    // ismétlődő blokkok egy burkoló elemen belül
    ->add('Attributes', value: static fn (): array => ['Attribute' => [
        ['AttributeName' => 'Nem', 'AttributeValue' => 'női'],
        ['AttributeName' => 'Típus', 'AttributeValue' => 'EDP'],
    ]])
    // attribútum a burkolón és a beágyazott, üres elemen
    ->add('shops', value: static fn (): XmlElement => new XmlElement(
        ['shop' => new XmlElement(null, ['id' => 2])],
        ['default' => 2],
    ))
    // váltakozó tagek
    ->add('Media', value: static fn (): XmlSequence => new XmlSequence([
        ['Photo' => 'a.jpg'],
        ['Video' => 'b.mp4'],
        ['Photo' => 'c.jpg'],
    ]));
```

```xml
<DELIVERY>
 <ID>GLS</ID>
 <PRICE>990</PRICE>
</DELIVERY>
<DELIVERY>
 <ID>MPL</ID>
 <PRICE>1190</PRICE>
</DELIVERY>
<Attributes>
 <Attribute>
  <AttributeName>Nem</AttributeName>
  <AttributeValue>női</AttributeValue>
 </Attribute>
 <Attribute>
  <AttributeName>Típus</AttributeName>
  <AttributeValue>EDP</AttributeValue>
 </Attribute>
</Attributes>
<shops default="2">
 <shop id="2"/>
</shops>
<Media>
 <Photo>a.jpg</Photo>
 <Video>b.mp4</Video>
 <Photo>c.jpg</Photo>
</Media>
```

Üres elemhez `null` kell (vagy `new XmlElement(null, [...])`): az üres tömb (`[]`) egy elemet sem ír ki.

#### Üres tagek kihagyása

Az `omitIfEmpty: true` az oszlop **minden szintjén** kihagyja azt az elemet, amelyben nincs se szöveg, se attribútum, se ilyet tartalmazó gyerek; a kiürült burkoló elem is kimarad. A `0` és a `false` értéknek számít, a csak szóközből álló szöveg (`trim` mellett) üresnek.

```php
// a sor: ['offer' => ['code' => 'X1', 'note' => '', 'stock' => 0, 'gift' => ['name' => null]]]
$columns->add('offer', omitIfEmpty: true);
```

`omitIfEmpty` nélkül:

```xml
<offer>
 <code>X1</code>
 <note/>
 <stock>0</stock>
 <gift>
  <name/>
 </gift>
</offer>
```

`omitIfEmpty: true` mellett:

```xml
<offer>
 <code>X1</code>
 <stock>0</stock>
</offer>
```

### JSON

Objektumok listája az oszlopnevekkel mint kulcsokkal; a számok, logikai értékek és tömbök megmaradnak.

### Saját író, például másik XLSX könyvtár

Egy `WriterFactoryInterface`-t megvalósító szolgáltatás átveszi a formátumot a bundle-től, az exportokhoz nem kell nyúlni:

```php
final class OpenSpoutWriterFactory implements WriterFactoryInterface
{
    public function format(): Format
    {
        return Format::Xlsx;
    }

    public function create(): WriterInterface
    {
        return new OpenSpoutWriter(); // open(), write(), close()
    }
}
```

A `SpreadsheetExportInterface` PhpSpreadsheet-függő, cserénél ezeket kell átnézni.

## Futási idő

Az export idejére a bundle kikapcsolja a PHP időkorlátját (`set_time_limit(0)`), így webről indítva sem szakad meg félúton. A webszerver vagy proxy saját időkorlátja ettől még érvényes: nagyon sok vagy nagyon nagy árlistát a parancs vagy a cron készítsen.

## Memória

A CSV, XML és JSON soronként íródik a fájlba, a `source()` pedig adjon generátort vagy `toIterable()`-t. Az XLSX a PhpSpreadsheet miatt a memóriában épül fel.

**Doctrine entitások:** az export közben betöltött entitásokat (a kapcsolódókat is) a bundle 200 soronként leválasztja, így a memória nem nő a sorokkal. Ami az export előtt is be volt töltve (bejelentkezett felhasználó, amin a kérés dolgozik), az megmarad. A sűrűség a `detach_every`, a `0` kikapcsolja.

Ha egy export módosítja és menti is az entitásait, valósítsa meg a `KeepsEntitiesInterface`-t: ennél nincs leválasztás.

Mérés (soronként egy termék és a saját márkája, SQLite, PHP 8.5):

| Sorok, formátum | leválasztás nélkül | leválasztással (200) |
|---|---|---|
| 5 000, CSV | +11 MB | +1,5 MB |
| 20 000, CSV | +43 MB | +1,5 MB |
| 20 000, XLSX | +102 MB | +58 MB |

A számok az export alatti memóriacsúcs növekményei; a futási idő lényegében nem változott (CSV kb. 1 mp, XLSX kb. 3,4 mp 20 000 sorra). XLSX-nél a maradék maga a munkalap, ami a sorokkal tovább nő. Újramérés a bundle mappájában: `php bench/memory.php 20000 200 csv` (sorok, `detach_every`, formátum).

## Beállítás

```yaml
hgabka_export:
    default_role: ROLE_SUPER_ADMIN
    detach_every: 200
    publish:
        directory: '%kernel.project_dir%/public/export'
        web_path: /export
        private_directory: '%kernel.project_dir%/var/export/files'
        state_file: '%kernel.project_dir%/var/export/state.json'
    background:
        directory: '%kernel.project_dir%/var/export/jobs'
        keep_days: 7
    csv:
        delimiter: ';'
        bom: true
        encoding: UTF-8
        escape_formulas: true
```

## Licenc

MIT
