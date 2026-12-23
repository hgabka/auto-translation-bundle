# hgabka/auto-translation-bundle

Tartalom gépi fordítása DeepL, Google Cloud Translation, Claude vagy OpenAI szolgáltatóval. A szolgáltatók és az, hogy egy osztály mely mezői fordíthatók, bővíthető. A node-bundle-lel együtt a „Másolás és fordítás” gombot adja az oldalak másolásához egy másik nyelvből.

```yaml
# config/packages/hgabka_auto_translation.yaml
hgabka_auto_translation:
    default_client: deepl            # üresen: az egyetlen beállított szolgáltató
    clients:
        deepl:
            api_key: '%env(DEEPL_API_KEY)%'      # a ":fx"-re végződő kulcs az ingyenes API-t használja
            formality: prefer_more               # opcionális
        google:
            api_key: '%env(GOOGLE_TRANSLATE_API_KEY)%'
        claude:                                  # nem kötelező, csak a fordítás saját beállításai
            instructions: 'Formal tone, keep product names as they are.'
    objects:                                     # lásd lent
        App\Entity\Project: { summary: text, description: html }
```

Csak a megadott szolgáltatók léteznek, és csak az kerül felkínálásra, amelynek van API kulcsa: ha a kulcs környezeti változóból jön és az üres (pl. az `.env` üres alapértéke, amíg a szerveren nincs beállítva), a szolgáltató nem jelenik meg az adminban és nem lehet alapértelmezett. A `bin/console hgabka:auto-translation:clients` minden regisztrált szolgáltatót mutat a „Ready” oszlopban. Mindegyiknél megadható még a `base_url` (proxy vagy kompatibilis szolgáltatás), a `timeout` és a `locale_map` (az alkalmazás nyelve => a szolgáltató kódja, pl. `en: EN-US`). A DeepL alapból `en` => `EN-GB`, `pt` => `PT-PT`.

Kipróbálás: `bin/console hgabka:auto-translation:translate "Szia világ" en --from=hu --client=deepl`, a beállított szolgáltatók listája: `bin/console hgabka:auto-translation:clients`.

## Claude és OpenAI (hgabka/ai-bundle)

A nyelvi modelleket a [`hgabka/ai-bundle`](https://github.com/hgabka/ai-bundle) adja (a csomag magától települ; a `config/bundles.php`-ba fel kell venni: `Hgabka\AiBundle\HgabkaAiBundle::class => ['all' => true]`). A kulcsuk és a modelljük ott van beállítva, és minden beállított modell választható fordítónak:

```yaml
# config/packages/hgabka_ai.yaml
hgabka_ai:
    clients:
        claude:
            api_key: '%env(ANTHROPIC_API_KEY)%'
        openai:
            api_key: '%env(OPENAI_API_KEY)%'
            model: '%env(OPENAI_MODEL)%'
```

```yaml
# config/packages/hgabka_auto_translation.yaml
hgabka_auto_translation:
    default_client: claude          # ha a fordítás Claude-dal menjen
    clients:
        claude:                     # elhagyható
            model: claude-sonnet-5-6     # a fordításhoz más modell, mint a többi feladathoz
            instructions: 'Tegeződő hangnem.'
            locale_map: { en: en-GB }
            max_tokens: 8192
```

- A `default_client` nélkül az egyetlen beállított fordítószolgáltatás (pl. DeepL) marad az alapértelmezett akkor is, ha a `hgabka_ai`-ban egy modell is be van állítva más feladatra.
- **Régi beállítás:** a `clients.claude.api_key` / `clients.openai.api_key` elavult, de még működik (az `openai`-hoz `model` is kell mellé), az `ai-bundle` regisztrálása nélkül is. Átállás: a kulcs a `hgabka_ai.clients` alá kerül, itt legfeljebb a fordítás saját beállításai maradnak.
- A DeepL és a Google csak fordít; más AI-feladatra (pl. a média alt szövege) nem használhatók, azt az `ai-bundle` intézi.

## Fordítási memória és ne-fordítsd lista

```yaml
hgabka_auto_translation:
    memory:
        enabled: true            # alapból be van kapcsolva
        pool: cache.app          # a cache pool, ami a fordításokat őrzi
        lifetime: 2592000        # másodperc (30 nap)
    keep: ['Symfony', 'Ibexa']   # nevek, amik változatlanok maradnak
```

- **Memória:** ami már le lett fordítva (ugyanaz a szolgáltató, nyelvpár és formátum), azt a bundle nem küldi el és nem fizeti újra (a gombfeliratok, címkék minden oldalon ugyanazok). A `TranslationResult::$fromMemory` mutatja, hány szöveg jött a memóriából; a `characters` csak a ténylegesen elküldött karaktereket számolja. Az üres választ nem jegyzi meg.
- **`keep`:** a nyelvi modellek (Claude, OpenAI) a promptban megkapják, hogy ezeket a kifejezéseket nem szabad lefordítani. A DeepL-nél ugyanerre a saját szószedete való: a DeepL oldalon létrehozott szószedet azonosítója a `clients.deepl.glossary_id` beállítás (a forrásnyelv megadását kéri). A szószedetet a `hgabka:auto-translation:deepl-glossary` parancs kezeli: `list`, `create <fájl> --name=<név> --from=hu --to=en` (a fájl soraiban a forrás és a cél kifejezés tabulátorral vagy vesszővel elválasztva), `delete <azonosító>`; a `create` kiírja az azonosítót, ez kerül a `glossary_id` beállításba (a DeepL a szószedetet csak a saját nyelvpárjához használja). A Google Translate-nek nincs ilyen opciója.

## Szószedet (glossary)

A szerkesztők az adminban kezelhetik, hogy egy kifejezést minek kell fordítani (Szószedet menüpont). Ehhez `DoctrineBundle` és `sonata-project/doctrine-orm-admin-bundle` kell, valamint a projekt migrációja a két táblához (`bin/console doctrine:migrations:diff`).

```yaml
hgabka_auto_translation:
    glossary:
        enabled: true            # alapból be, ha a függőségek megvannak
        name: my-site-prod       # a DeepL-es szószedet neve; ami egy fiókon osztozik, kapjon külön nevet
        languages: [hu, en, de]  # az admin űrlap nyelvei (üresen: az oldal nyelvei a utils-bundle-ből, `requiredlocales`; utils nélkül `framework.enabled_locales`)
```

- **DeepL:** a helyi bejegyzések a források, a DeepL-es szószedet ezek másolata: mentés, törlés és import után a bundle elküldi (nyelvpáronként a teljes listát), a „Szinkronizálás a DeepL-lel” gombbal és a `hgabka:auto-translation:glossary sync` paranccsal bármikor újraküldhető. A szinkron a DeepL oldalon kézzel felvett bejegyzéseket felülírja. Fordításkor a szószedet csak akkor megy a kéréssel, ha van forrásnyelv és a nyelvpárhoz szótár. A `clients.deepl.glossary_id` megadásával a bundle azt a szószedetet tölti (név helyett).
- **Jogosultság:** a Sonata kód `hgabka_auto_translation.admin.glossary` (`GlossaryEntryAdmin::CODE`), a szerepkörök `ROLE_HGABKA_AUTO_TRANSLATION_ADMIN_GLOSSARY_{LIST,CREATE,EDIT,DELETE,ALL}`.
- **Claude, OpenAI:** a szövegekben előforduló kifejezések a promptba kerülnek.
- **Import:** TSV/CSV az adminban vagy `hgabka:auto-translation:glossary import <fájl> --from=hu --to=en`.
- A nyelvek régió nélkül számítanak (`en_GB` = `en`). A szószedet módosítása után az érintett szövegeket a fordítási memóriából nem adja vissza a bundle; ha a DeepL szinkron elmaradt vagy hibás volt, a javítás után ürítsd a memóriát (`cache:pool:clear cache.app`).

## Mit fordít

Egy objektum (oldal, pagepart, bármely entitás) fordítható szövegei háromféleképp adhatók meg, és mind együtt érvényes:

```php
use Hgabka\AutoTranslationBundle\Attribute\Translate;
use Hgabka\AutoTranslationBundle\Format;

class Project
{
    #[Translate]                      // sima szöveg
    private ?string $summary = null;

    #[Translate(Format::Html)]        // a HTML jelölők érintetlenek maradnak
    private ?string $description = null;
}
```

- a `#[Translate]` attribútum a saját osztályokon;
- az `objects` beállítás (osztály => mező => `text` vagy `html`) azokra az osztályokra, amelyekre nem tehető attribútum; az alosztályokra is vonatkozik. A hgabka bundle-ök osztályai alapból benne vannak: `AbstractPage` (`title`, `pageTitle`), `TextPagePart`, `IntroTextPagePart`, `HeaderPagePart`, `ButtonPagePart`, `LinkPagePart`, `ImagePagePart` és a `seo-bundle` `Seo` entitása (`metaTitle`, `metaDescription`, `ogTitle`, `ogDescription`, `twitterTitle`, `twitterDescription`; a szerző, a robots, az URL-ek és az extra metaadat nem fordul);
- gyűjtemények: a `#[TranslateCollection]` attribútum (vagy az `objects` beállításban a `collection` érték) egy olyan property-t jelöl, amely további objektumokat tartalmaz (egy pagepart elemei); az elemeket a saját `#[Translate]` mezőik szerint fordítja. Fontos: a pagepart másolásakor (`copyPageParts`) sima `clone` készül, ezért az elemeket tartalmazó pagepart-oknak a `DeepCloneInterface::deepClone()`-ban le kell másolniuk az elemeket is, különben a másolat és az eredeti ugyanazt a gyűjteményt osztaná, és a fordítás az eredetit írná át;
- saját `ObjectTranslatorInterface` implementáció (autokonfigurációval regisztrálódik): olyan mezőkre, amit az előző kettő nem ír le (JSON mező, gyűjtemény, számított érték). Az `extract()` szegmenseket és további objektumokat is visszaadhat (egy oldal pagepart-jai, egy gyűjtemény elemei), azokat ugyanígy lefordítja.

```php
$result = $translator->translate($project, to: 'en', from: 'hu', client: 'deepl');   // helyben módosít, a mentés a hívóé
// $result->translated, ->skipped, ->characters
```

Nem készül XML vagy más közbülső formátum: egy objektum szövegei egyszerű szöveglistaként mennek a szolgáltatóhoz (`text` vagy `html` jelzéssel), a fordítás pedig ugyanabban a sorrendben jön vissza, és a `Segment` visszaírja a mezőbe.

A fordítás formátumonként (text/html) csoportosít, ugyanazt a szöveget csak egyszer küldi el, és az üres választ nem írja a mezőbe. A `BeforeTranslateEvent` a szegmenseket szűrni engedi (pl. ami nem fordítandó), az `AfterTranslateEvent` az eredményt adja.

## Saját szolgáltató

Elég implementálni a `TranslationClientInterface`-t (az `isConfigured()` mondja meg, hogy használható-e, pl. van-e kulcsa): autokonfigurációval megjelenik a listában és a felületen. A `translate(array $texts, ?string $from, string $to, Format $format)` a szövegek fordításait adja vissza, ugyanabban a sorrendben.

## Másolás és fordítás (node-bundle)

Ha a `hgabka/node-bundle` (^8.14) és a Doctrine is telepítve van, a le nem fordított oldal képernyőjén minden szolgáltatóhoz megjelenik a „Másolás és fordítás (DeepL)” link, a „Másolás másik nyelvről” ablakban pedig egy választó. Az oldal, a pagepart-jai (minden contextben) és az SEO adatai (ha a `seo-bundle` is telepítve van) lefordítva kerülnek a szerkesztő elé, az új nyelvi változat címe és slugja is a fordított címből jön. Ha a fordítás nem sikerül (kvóta, hiba, nem támogatott nyelv), az oldal fordítás nélkül lemásolódik, és üzenetet kap a szerkesztő. A fordítás mindig piszkozat: érdemes átnézni, mielőtt publikálod.

Költség: a szolgáltatók karakter vagy token alapján számláznak. A `TranslationResult::$characters` az elküldött karakterek száma, a siker üzenet is kiírja.

## A „Fordítás újra” gomb

A node szerkesztő műveleti menüjében, ha a node-nak van másik nyelvi változata is és a felhasználó másolhat, megjelenik egy **„Fordítás újra”** gomb. Ez egy külön „Fordítás újra” ablakot nyit meg (ehhez a `hgabka/node-bundle` ^8.15 kell), ahol kiválasztod a forrás nyelvet és a szolgáltatót (az első az alapértelmezett), és új, lefordított piszkozat készül az oldalból (semmi nem publikálódik). Ugyanez konzolról: `hgabka:auto-translation:copy-page`.

## Konzolról és a háttérben

- `bin/console hgabka:auto-translation:copy-page <node-id> <honnan> <hová> [--client=deepl]`: az admin „Másolás és fordítás” funkciója konzolról (sok oldalhoz egyszerre). Ha a node-nak még nincs a célnyelven fordítása, újat hoz létre, ha van, új piszkozatot készít (semmi nem publikálódik). A másolat tulajdonosa az `auto-translation` szöveg.
- `async: true` (és a Symfony Messenger): az admin másolása csak lemásolja az oldalt, és egy `TranslatePageMessage` üzenetet küld, a fordítást egy worker végzi. Az üzenetet a saját transportodra kell irányítani (`framework.messenger.routing`); ha nincs routing, az üzenetet azonnal, szinkron kezeli a rendszer. A szolgáltató hibája kivételt dob, az újrapróbálást a transport stratégiája dönti el.

## Tudnivalók

- A Claude kliens az Anthropic Messages API `2026-10-21` verzióját használja, és nem küld `temperature`/`top_p`/`top_k` paramétert (az új verzió elutasítja). A nagy lista darabokban megy, a válasznak pontosan annyi szöveget kell tartalmaznia, mint a kérésnek, különben hiba (nincs csendes eltolódás).
- Az SEO entitás explicit változáskövetésű (`DEFERRED_EXPLICIT`): a másolás utáni mentés ezért a lefordított entitásokat (`TranslationResult::$objects`) újra `persist`-eli, különben a módosításuk nem kerülne az adatbázisba. Aki a `Translator`-t saját kódból használja és ilyen entitást fordít, tegye ugyanezt a `flush()` előtt.

## Változások

### 8.4.3
- A szószedet importáló oldala a projekt admin sablonját használja, nem a Sonata alapértelmezettjét.

### 8.1.0
- Az API kulcs nélküli szolgáltató (üres környezeti változó) nem jelenik meg az admin „Másolás és fordítás” lehetőségei között és nem lehet alapértelmezett; kulcs nélküli használata érthető hibaüzenetet ad. Új: `TranslationClientInterface::isConfigured()` (**nem visszafelé kompatibilis** a saját szolgáltatókra: implementálni kell), `ClientProvider::registered()` és `isRegistered()`.
- Új: az oldal SEO adatainak (`Seo`) fordítása a `seo-bundle` mellett, az `objects` beállítás alapértelmezett leképezésével.
- Javítás: a lefordított entitások (`TranslationResult::$objects`) újra `persist`-elődnek mentés előtt, így az explicit változáskövetésű `Seo` fordítása is mentődik.

### 8.2.0
- Új: fordítási memória (`memory`), amely az azonos szövegeket nem küldi el újra, és a `TranslationResult::$fromMemory`.
- Új: `keep` (ne-fordítsd lista a nyelvi modelleknek) és a DeepL `glossary_id` beállítás.
- Új: `hgabka:auto-translation:copy-page` parancs, és `async: true` mód a Messenger mellett (`TranslatePageMessage`).
- A másolás utáni fordítást és mentést a `PageTranslationApplier` végzi, ezt használja a listener, a parancs és a kezelő is.

### 8.3.0
- Új: „Fordítás újra” gomb a szerkesztő műveleti menüjében (`RetranslateMenuListener`); a `hgabka/node-bundle` ^8.15 külön „Fordítás újra” ablakot ad hozzá (forrás nyelv és szolgáltató, „Fordít” gombbal), az alapértelmezett szolgáltató az első választás.
- Új: `hgabka:auto-translation:deepl-glossary` parancs a DeepL szószedetek kezelésére (`list`, `create`, `delete`).

### 8.4.0
- Új: szószedet az adminban (DeepL szinkron, a nyelvi modellek promptja, TSV/CSV import, `hgabka:auto-translation:glossary` parancs).
- A DeepL szószedetek a többnyelvű (v3) API-t használják (`deepl-glossary` parancs is).

### 8.4.1
- Javítás: a szószedet listájában a műveletek oszlop címe lefordítatlan volt.

### 8.4.2
- A szószedet admin Sonata kódja `hgabka_auto_translation.admin.glossary` (eddig az osztálynév volt), így a szerepkörei `ROLE_HGABKA_AUTO_TRANSLATION_ADMIN_GLOSSARY_{LIST,CREATE,EDIT,DELETE,ALL}`. **Aki a kódra hivatkozik (jogosultság-lista, biztonsági kezelő), írja át** `GlossaryEntryAdmin::CODE`-ra.

### 8.7.0
- A Claude és az OpenAI kliens a `hgabka/ai-bundle`-ből jön (új függőség). A kulcs helye a `hgabka_ai.clients`; a `clients.claude|openai.api_key` elavult.
- **Nem visszafelé kompatibilis** annak, aki az osztályokra hivatkozik: a `ClaudeClient` és az `OpenAiClient` megszűnt, helyettük `LlmTranslationClient`.
- Az alt szöveg javaslata átkerült az `ai-bundle`-be; az `alt_text_client` beállítás (8.6.0) megszűnt, helyette `hgabka_ai.tasks.alt_text.client`.

### 8.5.0–8.6.0
- Alt szöveg javaslat a média könyvtárban, `alt_text_client` beállítás (8.7.0-tól az `ai-bundle` feladata).
