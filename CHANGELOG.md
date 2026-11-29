# Changelog

## [Unreleased]

### Fixed

#### Minor
- `inc/converter/converter.php` (16 → 9 KB) aufgeteilt: die Tag-Logik liegt in `WPMD_InlineTags` (`inline-tags.php`: Betonung, Code, Zitat, Link, `sup`/`sub`) und `WPMD_BlockTags` (`block-tags.php`: Überschriften, Absätze, Zitate, Definitionen, `details`, Listeneinträge, Container); die gemeinsamen Helfer `wrap()` und `link_target()` wandern nach `WPMD_Inline` und `WPMD_Url`. Ausgabe unverändert (6156 Eingaben vor und nach dem Umbau verglichen)
- `WPMD_Converter::node()` (ca. 190 Zeilen) in fünf Methoden zerlegt: `text()` (Textknoten), `special_element()` (Codeblock, Tabelle, Medien, Bild, Listen, Checkbox, `br`, `hr`), `children()` (Kinder verbinden), `inline_element()` (Betonung, Code, Zitat, Link, `sup`/`sub`) und `block_element()` (Überschriften, Absätze, Zitate, Definitionen, Container); `node()` selbst dispatcht nur noch. Gleiche Bodies von `p`, `dd`, `dl` und `details` sind zusammengelegt, die Tag-Listen stehen als Konstanten `SKIP_TAGS` und `LIST_TAGS`. Die Ausgabe ist unverändert (6156 Eingaben vor und nach dem Umbau verglichen)
- `inc/` in Ordner gegliedert: `converter/` (HTML → Markdown: `converter`, `blocks`, `table`, `media`, `inline`, `url`), `http/` (`request`, `responder`, `frontend`) und `markdown/` (`builder`, `cache`); Klassen, Hooks und Verhalten bleiben gleich
- Sicherheit: Kommentartext, Kommentarautor, Post-Titel (H1, Listen, `llms.txt`) und die Listenüberschrift (enthält den Suchbegriff) werden als Markdown escaped (`WPMD_Inline::one_line()`, `escape_text()`); ein Kommentar wie `[x](javascript:…)` wurde vorher als Link ausgegeben
- Performance: Terms über `get_the_terms()` (Term-Cache der Hauptabfrage) statt `wp_get_post_terms()`; höchstens 100 Kommentare je Post; Revisionen und Autosaves leeren keinen Cache mehr; ETag-Hash wird nur einmal berechnet
- Cache-Stampede: ein Build je Post gleichzeitig (MySQL `GET_LOCK`, bis 10 s Wartezeit, Server gibt ihn bei Abbruch frei); wartende Requests finden danach die fertige Transient. Ohne Caching (`wpmd_cache_ttl` <= 0) gibt es keinen Lock
- Der Konverter stellt `libxml_use_internal_errors()` wieder her, statt den globalen Zustand zu ändern
- `Makefile` mit `make dist` (WordPress.org-Release in `dist/`, bricht ab, wenn Stable tag und Version nicht übereinstimmen) und `make test`
- Robustheit: Tabellen sind auf 100 Spalten je Zeile begrenzt; `rowspan`/`colspan` multiplizierten sich vorher (77 KB HTML → 62 MB Markdown, 16 s, 666 MB RAM bis zum Fatal Error); ein Base-URL ohne Schema/Host löst keine relativen Links mehr auf, statt Notices und `://`-URLs zu erzeugen
- Performance: Listen (Start, Archive, Suche) werden nicht mehr gecacht, weil jede Suchanfrage eine neue Transient anlegte (unbegrenztes Wachstum von `wp_options`) und das Rendern billiger ist als der Cache-Lookup; `render_list()` heißt wieder `build_list()`
- Performance: Post-Markdown rendert `the_content` bei Cache-Miss nur noch einmal; die Description stammt aus dem manuellen Excerpt oder dem bereits gerenderten HTML statt aus `get_the_excerpt()`
- Performance: `/llms.txt` lädt keinen Meta-Cache vor und sendet `Cache-Control: public, max-age=3600`
- Einzelposts/-seiten beginnen nach dem Front Matter mit `# Titel` (bisher stand der Titel nur im Front Matter, das Markdown-Browser nicht anzeigen)

### Added

#### Major
- **[Major]** Einzelposts/-seiten werden als Markdown ausgeliefert (Front Matter: `title`, `author`, `pubDate`, `description`, `link`), lesbar im bonBon-Browser
- **[Major]** Auslösung per `Accept: text/markdown` (deckt `bon://` ab, da bonBon es zu `http://` + Accept-Header umschreibt), `.md`-Suffix oder `?format=markdown`
- **[Major]** Startseite, Archive, Kategorien und Suche liefern Markdown (Front Matter + Postliste mit Links + „Neuere/Ältere“-Blätterlinks)

#### Minor
- Tabellen in eigener Klasse `WPMD_Table` (`inc/table.php`, aus `WPMD_Blocks` herausgelöst): `rowspan` (leere Zellen in den Folgezeilen, max. 100), Spaltenausrichtung aus `align`, `style="text-align:…"` und `has-text-align-*` (`:---`, `:---:`, `---:`), `<tfoot>` am Ende, Zeilen werden auf die größte Spaltenzahl aufgefüllt; Tabellen ohne `<th>`/`<thead>` bekommen eine leere Kopfzeile, statt die erste Datenzeile zur Kopfzeile zu machen; Layout-Tabellen mit Überschrift, Codeblock, Zitat, `hr` oder verschachtelter Tabelle in einer Zelle werden als Absätze ausgegeben statt als kaputte Pipe-Tabelle
- `infection.json5`: `phpUnit.customPath` zeigt auf `tests/mutation/vendor/bin/phpunit`; Infection nahm sonst das globale `/usr/local/bin/phpunit`, dem die WP-Polyfills fehlen, und brach schon beim Ausgangstest ab
- Konverter weiter aufgeteilt: `WPMD_Inline` (`inc/inline.php`: Escaping, Code-Spans, Titel), `WPMD_Media` (`inc/media.php`: Bilder, iframe/video/audio) und `WPMD_Blocks` (`inc/blocks.php`: Codeblöcke, Tabellen, Listen) werden von `WPMD_Converter::node()` aufgerufen (`inc/converter.php` 327 → 170 Zeilen); Listen werden nicht mehr zweimal konvertiert
- Quellcode in Module aufgeteilt: `inc/plugin.php` (`WPMD_Plugin`) entfällt zugunsten von `WPMD_Request` (`inc/request.php`), `WPMD_Cache` (`inc/cache.php`, `store()` jetzt öffentlich), `WPMD_Builder` (`inc/builder.php`), `WPMD_Responder` (`inc/responder.php`) und `WPMD_Frontend` (`inc/frontend.php`); `WPMD_Converter::absolute()` wandert nach `WPMD_Url` (`inc/url.php`). Verhalten, Filter und Transient-Keys bleiben gleich; `markdown-web-bridge.php` lädt die Module und registriert die Hooks
- `infection.json5`: zwei Ignore-Regexe (`(int) $tag_name[1]`, `array_values( $term_names )`) an die umbenannten Variablen angepasst; sie griffen seit der Umbenennung nicht mehr
- Archive-, Such- und Startseiten-Listen werden gecacht (Transient `wpmd_l_<Version>_<Hash>`, 1 Stunde); der Schlüssel enthält die Query-Argumente sowie ID, Änderungsdatum, Status und Passwortstatus der gelisteten Posts, Bearbeitungen erscheinen daher sofort. Die Liste wird dafür in `render_list()` (ungecacht) und `build_list()` (gecacht) aufgeteilt
- Neue Filter: `wpmd_front_matter` (Felder anpassen), `wpmd_html` (HTML vor der Konvertierung), `wpmd_cache_ttl` (Lebensdauer, `<= 0` schaltet das Caching ab) und `wpmd_post_types` (ausgelieferte Post-Typen einschränken; Standard `null` = alle)
- `flush_all()` hängt zusätzlich an `update_option_blogname` und `update_option_blogdescription`, weil der Seitentitel in den Listen steht
- `uninstall.php` räumt bei Multisite die Transients und die Option `wpmd_version` jeder Site auf (`get_sites()` + `switch_to_blog()`)
- Konverter: lazy-loaded Bilder (`data-src`, `data-lazy-src`, `data-original`, `srcset`/`data-srcset`, wenn `src` fehlt oder ein `data:`-Platzhalter ist), `<picture>` (über das enthaltene `<img>`), `<video>`/`<audio>` als Link, Definitionslisten (`<dl>`), `<details>`/`<summary>`, `<sup>`/`<sub>` (als Inline-HTML), `title`-Attribute bei Links und Bildern sowie `colspan` in Tabellen (leere Folgezellen, maximal 100)
- Plugin-Header (`Description`) auf Englisch umgestellt
- Markdown-Antworten senden `Last-Modified` (neuester `post_modified_gmt` der gezeigten Posts); die Revalidierung läuft weiter über den ETag
- `/llms.txt` listet jetzt Beiträge und Seiten in getrennten Abschnitten und verlinkt auf die Markdown-Variante (`/slug.md`, bei Plain-Permalinks `?format=markdown`); neue Filter `wpmd_llms_post_types` (Typ => Überschrift) und `wpmd_llms_limit` (Standard 50 je Typ)
- Markdown-Antworten senden `X-Robots-Tag: noindex` und `Link: <Permalink>; rel="canonical"`, damit die `.md`-Variante nicht als Duplicate Content neben der HTML-Seite indexiert wird
- Code-Lesbarkeit: alle Variablen in `inc/` haben sprechende englische Namen, Kommentare und DocBlocks sind englisch und deutlich ausführlicher
- Ausgabetexte auf Englisch umgestellt: Abschnitt `## Comments`, Blätterlinks „Newer/Older“, Link „Open in bonBon“ (Tests und `readme.txt` angepasst)
- Mutationstest-Ergebnis über `inc/` (644 Mutanten, 79 als wirkungslos ausgeschlossen): 558 erkannt, 7 überlebt, MSI 98 % bei Schwelle 95 % (Lauf ca. 7 Minuten). Zwei der sieben Mutanten betreffen `trim()` in `plugin.php`, die übrigen fünf den Konverter (alle als gleichwertig eingestuft). `process-timeout` in `tests/mutation/composer.json` auf 0 gesetzt, damit Composer den Lauf nicht nach 300 s abbricht
- Infection-Setup für den WP-Teil abgesichert: jeder parallele Prozess nutzt eigene Test-Tabellen (Präfix `wpmdt<TEST_TOKEN>_`), die Installation läuft nur beim ersten Mal je Präfix, und `timeout` steht auf 120 s (Standard 10 s). Mit dem Standard wurden alle ~300 Mutanten in `inc/plugin.php` als Timeout gewertet und damit fälschlich als „erkannt“ gezählt
- Mutationstests auch für den WordPress-Teil: die Logik aus `markdown-web-bridge.php` liegt jetzt in der Klasse `WPMD_Plugin` (`inc/plugin.php`), die Hooks werden dort nur noch registriert. PHPUnit 12 läuft mit der WP-Testbibliothek (`wp-phpunit`, Tabellenpräfix `wpmdt_`, jeder Test in einer zurückgerollten DB-Transaktion) und prüft u. a. Hooks, Front Matter, Cache-Invalidierung, Listen/Paginierung, ETag/304, `/llms.txt`, Head- und bon://-Link. Infection mutiert damit `inc/` komplett; `header()`-Aufrufe sind ausgenommen (CLI), dafür gibt es die HTTP-Tests
- Mutationstests mit Infection (`tests/mutation`, `composer mutate`): 325 Mutanten im Konverter, 98 % MSI, Schwelle 95 %. Infection ist das PHP-Pendant zu StrykerJS, das nur JS/TS mutiert
- Konverter in `inc/converter.php` ausgelagert (Klasse `WPMD_Converter`, `wpmd_html_to_md()` bleibt als Kurzform); die Basis-URL wird als Parameter statt über `$GLOBALS['wpmd_base']` durchgereicht
- Zeilenabdeckung per pcov: `tests/integration.php` (WordPress geladen, Testdaten werden angelegt und gelöscht) deckt 99,6 % von `markdown-web-bridge.php` ab (vorher 52 % mit dem reinen Konverter-Test); `npm test` erzwingt mindestens 95 %. Konverter-Testfälle liegen gemeinsam in `tests/cases.php`
- Filter `wpmd_exit` (Standard `true`): erlaubt Tests, die Auslieferung ohne `exit` zu durchlaufen
- Test-Suite `tests/e2e` (Vitest, ESLint, Prettier): HTTP-Tests gegen eine laufende Site (Accept/`.md`/`?format=markdown`, ETag/304, Listen, `/llms.txt`, 404) und ein Plugin-Check-(PCP-)Lauf per WP-CLI
- Plugin-Check (PCP): `wp_parse_url()` statt `parse_url()`, Core-Hook `the_content` als bewusster Aufruf markiert; `tests/` ist Dev-only
- Dokumentation: `readme.txt` (WordPress.org) und `README.md` (GitHub); Plugin-Header um `Requires at least`, `Requires PHP` und Lizenz ergänzt
- Plugin umbenannt in „Markdown Web Bridge“ (Slug/Ordner `markdown-web-bridge`, Text-Domain `markdown-web-bridge`; vorher `wp-markdown-bonbon`)
- Performance: `/llms.txt`-Erkennung prüft zuerst billig das URL-Ende (spart ~55 µs pro Request); Markdown-Antworten senden `Cache-Control: no-cache` (Revalidierung per ETag statt blindem Caching durch Proxys)
- `/llms.txt` mit Site-Beschreibung und den 50 neuesten öffentlichen Posts
- ETag-Header, `If-None-Match` wird mit `304` beantwortet
- Freigegebene Kommentare erscheinen als Abschnitt „Kommentare“ unter dem Post; Cache wird bei Kommentar-Änderungen invalidiert
- Front Matter um `categories`, `tags` und `image` (Beitragsbild) erweitert
- `description` im Front Matter auf 200 Zeichen gekürzt, Whitespace zusammengefasst
- `uninstall.php` entfernt alle `wpmd_*`-Transients beim Löschen des Plugins
- Block-Embeds ohne iframe (Wrapper enthält nur eine nackte URL) werden als Link ausgegeben
- Relative Links, Bilder und iframes (`/x`, `y.png`, `../z`, `//cdn/…`) werden gegen die Post-URL absolut gemacht; Anker, `mailto:` und absolute URLs bleiben unverändert
- Konverter: Codeblock-Sprache (` ```php `, aus `language-x`/`lang-x` am `<pre>` oder `<code>`), Durchgestrichenes (`~~`) und Bildunterschriften (`figcaption`)
- Archive (Kategorie/Tag/…) geben die Archivbeschreibung als `description` und unter der Überschrift aus
- Tabellen werden als Markdown-Tabellen ausgegeben, iframes (z. B. YouTube) als Link
- Selbsttest für den Konverter: `php tests/test-converter.php`
- HTML→Markdown-Konverter ohne Abhängigkeiten (Überschriften, Absätze, Links, Bilder, Listen, Zitate, Code, Hervorhebungen)
- `<link rel="alternate" type="text/markdown">` im `<head>` als bonBon-Fallback
- Link „In bonBon öffnen“ (`bon://`) unter Einzelposts, abschaltbar via Filter `wpmd_show_bon_link`
- Transient-Cache pro Post, Invalidierung bei `save_post`/`deleted_post`
- Nur veröffentlichte, nicht passwortgeschützte Posts werden als Markdown geliefert

### Fixed
- Konverter, Robustheit: `<br>` in `<pre>` bleibt als Zeilenumbruch erhalten (vorher `zeile1zeile2`); URLs in Links, Bildern, Embeds und `cite` werden getrimmt, Leerzeichen/Zeilenumbrüche darin als `%20`/`%0A` kodiert und unbalancierte Klammern als `%28`/`%29` (balancierte wie `Foo_(bar)` bleiben); `<strong><b>x</b></strong>` und `<em><i>x</i></em>` ergeben keine doppelten Markierungen mehr (`****x****`); Überschriften sind einzeilig (`<br>` wird Leerzeichen, leere Überschriften entfallen); Linktext um Blockinhalt (`<div>`, `<p>`, `<h2>`) ist einzeilig und ohne `#`; `&nbsp;` wird zu einem normalen Leerzeichen, `<p>&nbsp;</p>` entfällt; Text nach `<br>` beginnt eine Zeile (`- b`, `1. c`, `#tag`, `===` werden maskiert); Alt-Text steht auf einer Zeile, `\`, `[` und `]` darin sind maskiert
- Listen: Aufgabenlisten (`<input type="checkbox">` im `<li>`) werden zu `- [x] …` bzw. `- [ ] …` statt die Checkbox zu verlieren; eine Liste direkt in einer Liste (`<ul><li>a</li><ul>…</ul></ul>`, in altem Inhalt häufig) wird unter den vorigen Punkt eingerückt, vorher ging ihr Inhalt verloren; leere `<li>` und leere Listen ergeben keine einzelne `- ` mehr; `<li value="7">` setzt die Nummerierung; eine Liste nach Fließtext in einem `div` beginnt auf eigener Zeile (`Intro- a` → `Intro` + Leerzeile + `- a`)
- Zitate: `cite="url"` an `<blockquote>` erscheint als letzte Zeile `— [url](url)` im Zitat (entfällt, wenn der Text die URL schon enthält); bei `<q cite="url">` wird das Zitat zum Link auf die Quelle; leere `<blockquote>` ergeben keine einzelne Zeile `> ` mehr; die Prüfung auf `javascript:`/`vbscript:` steckt jetzt in `link_target()` und gilt für `href` und `cite`
- Verschachtelte Tabellen: Die äußere Tabelle las auch die Zeilen der inneren (doppelte Zeilen, auslaufende Pipes); jetzt zählen nur die eigenen Zeilen und Beschriftung
- Konverter, Leerraum und Mischinhalt: Ein Leerzeichen zwischen zwei Inline-Geschwistern geht nicht mehr verloren (`Titel *kursiv* [link]` statt `Titel *kursiv*[link]`, auch in Überschriften, Zellen und `div`); Leerzeichen am Rand von `strong`/`em`/`del`/`q`/`cite`/`sup`/`sub`/Links stehen außerhalb der Markierung (`a **b** c` statt `a**b**c`); ein Block-Element nach Fließtext beginnt auf eigener Zeile (`Text<p>Absatz</p>`, `<li>a<pre>…`)
- Konverter, Details: Zeilenumbrüche in Tabellenzellen (Listen, mehrere Absätze) werden zu `<br>` statt zu einer Zeile verschmolzen; `<ol start="3">` zählt ab 3; `menu`/`dir` werden zu Aufzählungen; `dialog`, `hgroup`, `search` sind Blöcke; `head`/`title` werden verworfen; Bilder ohne Quelle und Links mit `javascript:`/`vbscript:` werden nicht mehr als Markdown ausgegeben (nur der Linktext bleibt)
- Konverter, Randelemente: Block-Elemente (`section`, `article`, `header`, `footer`, `aside`, `main`, `nav`, `address`, `center`, `form`, `fieldset`, `legend`, `label`, `button`) werden durch Leerzeilen getrennt (vorher klebte der Text zusammen); Anker ohne `href` ergeben nur noch den Text statt `[Text]()`; `noscript`, `svg`, `template`, `select` und `textarea` werden verworfen (doppelte Lazy-Load-Bilder, SVG-Titel im Text); `<caption>` erscheint als fette Zeile über der Tabelle; `kbd`/`samp`/`var` werden zu Code, `q` zu Anführungszeichen, `cite` zu Kursiv; `object`/`embed` werden als Link ausgegeben
- Escaping am Zeilenanfang erkennt Inline-Elemente: `Am <time>1. Jan</time>` wird nicht mehr zu `1\. Jan` maskiert, am echten Absatzanfang bleibt die Maskierung
- Code mit Backticks: Inline-Code und Codeblöcke nutzen einen längeren Fence als der längste Backtick-Lauf im Inhalt (bei Inline-Code mit Leerzeichen-Polster, wenn der Text mit einem Backtick beginnt oder endet); vorher brach die Ausgabe, sobald der Code selbst Backticks enthielt
- Gecachtes Markdown blieb bis zu 24 Stunden veraltet, wenn sich nur das Umfeld eines Beitrags änderte: Term-Namen/-Löschung, Autorname (`profile_update`), Permalink-Struktur sowie `home`/`siteurl` erhöhen jetzt eine globale Cache-Version (`WPMD_Plugin::flush_all()`, Option `wpmd_version`, Transient-Key `wpmd_<Version>_<ID>`); alte Transients laufen von selbst ab, `uninstall.php` entfernt die Option
- `Vary: Accept` wird jetzt auch bei HTML-Antworten gesendet; vorher konnte ein Page-Cache/CDN HTML an Markdown-Clients (oder umgekehrt) ausliefern
- `Accept`-Auswertung berücksichtigt `q`-Werte: `text/markdown;q=0` oder niedriger gewichtet als `text/html` liefert kein Markdown mehr; Wildcards zählen nicht, Browser bekommen weiter HTML (neue Methode `WPMD_Plugin::accepts_markdown()`)
- Markdown-Sonderzeichen im Fließtext (`*`, `_` an Wortgrenzen, `` ` ``, `~`, `[`, `]`, `<` vor Tags sowie `#`, `>`, `-`, `+`, `1.` am Blockanfang) werden maskiert und verfälschen den Text nicht mehr; reine URLs in Embed-Blöcken bleiben unverändert
- Relative URLs mit `../` über die Wurzel hinaus ergaben `http://host` + Pfad ohne Schrägstrich (z. B. `http://h.dex`); gefunden durch die neuen Mutations-/PHPUnit-Tests
- `If-None-Match` wird auch mit `W/`-Präfix oder `-gzip`-Suffix (Proxys, mod_deflate, Cloudflare) erkannt, sodass `304` wirklich greift
- Verschachtelte Listen: Unterliste steht in eigener Zeile (klebte am Text des Eltern-Eintrags) und wird passend zum Aufzählungszeichen eingerückt (`ol` in `ul` und umgekehrt)
