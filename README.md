# tw_antibot

Spamschutz ohne CAPTCHA für TYPO3 14. Die Extension entscheidet **auf dem Server**, ob eine Einsendung von einem Menschen oder einer Maschine kommt. Sie verlangt von niemandem einen Beweis: kein Rätsel, keine Bilder mit Ampeln, keine Rechenarbeit im Hintergrund. Jede Abfrage dieser Art lädt das Spamproblem derer, die die Website betreiben, bei den Menschen ab, für die das Formular da ist, und keine ist vollständig barrierefrei. Was die Prüfungen durchlassen, tragen die Betreibenden, nicht die Person vor dem Formular.

Die Prüfungen macht [jkphl/antibot](https://packagist.org/packages/jkphl/antibot), das TYPO3 nicht kennt. `tw_antibot` verbindet es mit TYPO3: Schutzfelder als Komponente, Sperren als Datensätze, Stopwords im Backend und ein Adapter für EXT:form.

> Entwickelt wird auf [code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot](https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot). Das Repository auf GitHub ist ein Spiegel, aus dem Packagist liest.

## Installation

```sh
composer require tollwerk/tw-antibot
```

`tw_antibot` setzt `tw_base` voraus, für die Komponenten. Danach:

1. **Das Site-Set** `tollwerk/tw-antibot` als Abhängigkeit der Site eintragen.
2. **Einen Ordner** für die Sperren anlegen und in der Einstellung `twAntibot.storage` wählen. Ohne Ordner lehnt der Schutz weiter ab, sperrt aber niemanden und schreibt eine Warnung ins Log.
3. **Die Tabellen** mit dem Schema-Update anlegen.

## Ablauf

Um ein geschütztes Formular passiert dreierlei, und nichts davon sieht die Person, die es ausfüllt.

- **Das Formular bekommt Schutzfelder.** Ein verborgenes Feld trägt eine Signatur, ein zweites die Sekunde, in der das Formular ausgeliefert wurde; dazu kommen Honeypots, die kein Browser ausfüllt. Die Namen der Felder hängen von der Session der Person ab, vom Formular, vom Schlüssel der Installation und von den Honeypots, Zeiten und Methoden des Formulars. Felder aus einem Formular sind in einer anderen Session, einem anderen Formular und nach einer Änderung dieser Prüfungen wertlos; die Prüfungen des Inhalts gehen nicht in die Namen ein.
- **Eine Einsendung wird beurteilt, bevor das Formular sie verarbeitet.** Erst die Schutzfelder, dann der Inhalt, und der nur, wenn die Felder bestanden: Sonst ersparte ein wiederholter Inhalt einem Bot die Sperre. Eine Einsendung ohne Schutzfelder gilt als abgelehnt: Es gab nichts zu prüfen, und sie durchzulassen ließe jede Maschine durch, die die Felder weglässt.
- **Eine abgelehnte Einsendung bekommt einen Hinweis an Stelle des Formulars.** Er sagt nur, dass nichts übermittelt wurde, und nennt die Kontaktadresse. Will das Formular es so, wird die Adresse des Clients gesperrt, die Einsendung aufgezeichnet, und jeder weitere Aufruf zeigt einen Hinweis, bis die Sperre endet oder jemand den Datensatz löscht. Prüfungen, an denen auch Menschen scheitern, etwa die der Links, lehnen ohne Sperre ab (`withoutBan`); der Hinweis ist derselbe, damit er einem Bot nichts verrät.
- **Oder sie führt auf eine eigene Seite.** Nennt die Site mit `twAntibot.refusedPage` eine Seite, leitet der Adapter für EXT:form eine abgelehnte Einsendung mit dem Status 303 dorthin, mit und ohne Sperre, so wie eine Bestätigung ihre eigene Seite hat. Eine Seite reicht für alle Formulare. Ihr Text sagt nur, dass nichts übermittelt wurde und wie man euch erreicht; sie gehört in kein Menü und keine Suchmaschine. Ist sie ausgeblendet oder fehlt sie, tritt der Hinweis an die Stelle des Formulars. Das tut er immer, wenn ein Client schon gesperrt ist oder derselbe Inhalt schon ankam.
- **Eine abgelaufene Einsendung kommt zurück.** War das Formular länger offen als `time.maximum`, oder kommt es mit den Feldern einer anderen Session oder einer früheren Konfiguration, zeigt es sich wieder mit den Eingaben, frischen Schutzfeldern und einer Erklärung, die den Fokus bekommt. Niemand wird gesperrt; die Signatur prüft die Bibliothek vor der Zeit, eine Fälschung läuft also nicht ab. Wer das Formular schneller sendet, als ein Mensch es kann, wird weiter abgelehnt.

Die Zeit der Prüfungen und der Sperren ist die echte Zeit des Requests. Eine Vorschau mit simulierter Zeit aus dem Backend ändert weder die Zeit der Schutzfelder noch das Ende einer Sperre. Signiert werden die Felder mit dem Encryption Key von TYPO3; fehlt er, wirft die Extension eine Exception, statt mit einem leeren Schlüssel zu signieren, mit dem sich die Felder von außen berechnen ließen.

Es zählt nur eine Session, die die Person mitbringt. Für einen anonymen Besuch beginnt TYPO3 in jedem Request eine neue; ohne Session hängen die Namen vom Rest ab, und die Prüfungen von Zeit, Honeypots und Signatur gelten weiter.

## Einstellungen der Site

| Einstellung | Vorgabe | Bedeutung |
| --- | --- | --- |
| `twAntibot.storage` | `0` | Ordner für die Sperren; `0` sperrt niemanden |
| `twAntibot.contact` | leer | Mailadresse im Hinweis; leer für `twBase.mail.contact`, ohne beide fehlt der Absatz dazu |
| `twAntibot.refusedPage` | `0` | Seite, auf die eine abgelehnte Einsendung weitergeleitet wird; `0` zeigt den Hinweis an Stelle des Formulars |
| `twAntibot.ban` | `true` | ob eine Ablehnung den Client sperrt |
| `twAntibot.banPeriod` | `2592000` | Sekunden, die eine Sperre dauert; `0` bis jemand sie aufhebt |
| `twAntibot.methods` | `GET-POST` | Methoden, mit denen ein Formular geladen und gesendet wird, `GET` oder `POST`; leer für jede |
| `twAntibot.duplicateLifetime` | `86400` | Sekunden, die der Inhalt einer angenommenen Einsendung im Gedächtnis bleibt, mindestens 60 |
| `twAntibot.time.minimum` | `3` | Sekunden, die ein Formular offen sein muss, bevor es gesendet werden darf, mindestens 3 |
| `twAntibot.time.maximum` | `3600` | Sekunden, die ein Formular gültig bleibt, höchstens 3600 |
| `twAntibot.time.followup` | `1` | Sekunden bis zum nächsten Senden nach einem Fehler, mindestens 1 |

Eine ungültige Einstellung, etwa eine Zahl, die keine ganze ist, oder eine negative Dauer, gilt nicht: An ihre Stelle tritt die Vorgabe. Eine Zeit außerhalb der Grenzen, die jkphl/antibot einhalten kann, wird auf die Grenze gesetzt. Beides schreibt der Wächter jedes Formulars als Warnung ins Log.

## Ein Formular von EXT:form schützen

Kein Formular ist geschützt, bis es danach fragt, und jede Prüfung des Inhalts wird einzeln eingeschaltet: Eine Heuristik, die niemand gewählt hat, kann niemand verantworten. Ein Formular fragt mit der Rendering-Option `antibot`; `true` gibt ihm die Honeypots und die Einstellungen der Site, ebenso `1` oder `"1"`, wie TypoScript es schreibt, etwa in `plugin.tx_form.settings.formDefinitionOverrides.<Formular>.renderingOptions.antibot = 1`.

```yaml
renderingOptions:
  antibot:
    plausibility:
      message: { minWords: 5, maxLength: 5000 }
    links:
      parameters: { name: 0, subject: 0, message: 1 }
    repeatedLinks:
      parameters: [name, subject, message]
    equality:
      parameters: [name, subject, message]
    duplicates:
      parameters: [subject, message]
    stopwords:
      parameters: [name, subject, message]
```

| Schlüssel | Wirkung |
| --- | --- |
| `honeypots` | Felder, die kein Browser ausfüllt, als Name und Typ; Vorgabe `email: email` und `homepage: url`, `false` für keine |
| `plausibility` | Zahl der Wörter und Zeichen je Feld: `minWords`, `maxWords`, `minLength`, `maxLength`; ein Link zählt nicht als Wort |
| `links` | höchstens so viele Links, wie `parameters` je Feld nennt, etwa `{name: 0, message: 1}`; für eine Liste von Feldern gilt `maximum`, Vorgabe 1. Nicht dort, wo Menschen zu Recht verlinken |
| `repeatedLinks` | lehnt ab, wenn mehrere der Felder `parameters` denselben Link tragen, egal mit welchen Worten; nicht für Felder, in denen Menschen dieselbe Adresse zweimal nennen, etwa den Betreff und die Nachricht einer Fehlermeldung |
| `equality` | lehnt ab, wenn mehr als `tolerance` der Felder `parameters` denselben Wert tragen; Vorgabe 1 |
| `parameterSet` | vergleicht die gesendeten Felder mit `expected`, mit `tolerateUnexpected` und `requireComplete`; bei EXT:form zählen nur die Elemente des Formulars, nicht `__state` und die anderen Felder, die EXT:form mitschickt |
| `duplicates` | lehnt Inhalt der Felder `parameters` ab, der schon einmal angenommen wurde, für `lifetime` Sekunden |
| `stopwords` | lehnt ab, wenn die Felder `parameters` ein Stopword enthalten |
| `bannedValues` | lehnt ab und sperrt, wenn eines der Felder `parameters` einen gesperrten Wert trägt, siehe [Sperren](#sperren) |
| `methods`, `times`, `ban` | wie die Einstellungen der Site, für dieses Formular; `times: false` prüft keine Zeiten |
| `withoutBan` | Prüfungen des Inhalts, die ohne Sperre ablehnen: `plausibility`, `links`, `repeatedLinks`, `equality` und `stopwords`; Vorgabe alle außer `stopwords`, eine leere Liste für keine. Schlägt daneben etwas anderes an, etwa ein Honeypot, sperrt es doch |
| `session` | `false` lässt die Session aus den Namen der Felder, für ein Formular, das beurteilt wird, bevor TYPO3 die Session kennt, etwa eine Anmeldung in einer Middleware |
| `level` | Ebene der Überschrift des Hinweises, 1 bis 6; Vorgabe 2 |
| `secrets` | Felder, deren Werte eine Sperre nicht speichert, etwa Passwörter; der Adapter nennt die Elemente vom Typ `Password` und `AdvancedPassword` selbst |

Ein unbekannter Schlüssel und eine Prüfung in anderer Form, etwa `links: [message]` statt `links: {parameters: [message]}`, werfen eine `InvalidOptionException`: Ein Tippfehler wie `stopword` schaltete sonst die Prüfung ohne ein Wort ab. Ein ungültiger Wert, etwa eine Grenze, die keine ganze Zahl ist, gilt nicht und steht im Log, wie bei den Einstellungen der Site; eine leere Grenze lehnte sonst jede Einsendung ab. `0` bedeutet, was es sagt: `links: {maximum: 0}` erlaubt keinen Link. `times`, `session` und `ban` nehmen auch `0` und `1`; nur ein ausdrückliches Nein schaltet ab. Eine ungültige Grenze je Feld in `links.parameters` fällt auf `maximum` zurück. Namen in `parameterSet.expected` dürfen verschachtelt sein wie überall, etwa `address[city]`; ein Name wie `address` deckt alles darunter ab.

Der Adapter hört auf zwei Events von EXT:form. Beim Rendern der ersten Seite fügt er das Element `AntibotFields` mit den Schutzfeldern hinzu; bei einer Sperre, einer Ablehnung oder einer Wiederholung rendert er statt des Formulars die Vorlage `AntibotBlocked`. Bevor EXT:form die erste Seite eines Formulars verarbeitet, beurteilt er die Einsendung und schickt eine, die nicht angenommen ist, auf ihre Seite zurück, ohne dass ein Finisher läuft; eine abgelaufene zeigt die Seite mit den Eingaben wieder. Eine Einsendung, die EXT:form gar nicht verarbeitet, etwa an die gecachte Ansicht eines Plugins, beurteilt er nicht. Die späteren Seiten eines Formulars mit mehreren Schritten tragen keine Schutzfelder. Der signierte Form-State hält die Schutzfelder der angenommenen ersten Seite; wer mit „Zurück“ auf sie kommt, bekommt sie wieder und darf gleich weiter. Welche Seite ein Request sendet, nimmt der Adapter aus dem signierten Form-State, nicht aus `__currentPage`, das vom Client kommt. Eine abgelehnte oder gesperrte Einsendung legt keine Uploads ab: Der Adapter verwirft ihre Werte, bevor EXT:form sie übernimmt. Den Inhalt prüft der Adapter auf der Seite, die das Formular abschließt, über die Werte aller Seiten: die der gesendeten Seite aus dem Request, die übrigen aus dem Form-State. Ein Formular mit einer Seite bekommt beides zugleich. Mit `duplicates` merkt sich der Adapter den Inhalt in einem eigenen Finisher hinter den anderen und vor einem `Redirect`: Ist ein Feld ungültig oder scheitert ein Finisher, etwa beim Senden der Mail, gilt der Inhalt nicht als angekommen, und der nächste Versuch geht durch. Wer den Hinweis anders formulieren will, legt eine eigene `AntibotBlocked.fluid.html` in einen Pfad mit höherem Index.

## Wie lange ein Formular offen war

Bestehen die Schutzfelder einer Einsendung, schreibt der Wächter die Sekunden zwischen dem Ausliefern und dem Absenden als `info` ins Log. Daran zeigt sich, ob ein höheres `twAntibot.time.minimum` Bots aufhielte, ohne Menschen zu treffen. TYPO3 schreibt in der Vorgabe erst ab `warning`; wer die Zeiten sehen will, senkt die Stufe für `Tollwerk.TwAntibot` in `$GLOBALS['TYPO3_CONF_VARS']['LOG']`.

## Aus eigenem Code

Ein Controller holt sich mit `GuardFactory::create()` den Wächter eines Formulars, für den ganzen Request derselbe:

```php
$guard = $this->guards->create($request, 'registration', ['ban' => false], ['tx_twaccounts_registration']);
$verdict = $guard->isSubmitted() ? $guard->judge() : null;
$closed = $guard->isBanned() || true === $verdict?->isClosed();
if (true === $verdict?->isAccepted()) {
    // process the submission
}

$this->view->assignMultiple(['closed' => $closed, 'antibot' => $guard->view()]);
```

```html
<f:if condition="{closed}">
    <f:then><twc:antibot.notice contact="{antibot.contact}" repeated="{antibot.repeated}" refused="{antibot.refused}" level="{antibot.level}" /></f:then>
    <f:else>
        <f:form action="register">
            <twc:antibot.fields fields="{antibot.fields}" expired="{antibot.expired}" />
            …
        </f:form>
    </f:else>
</f:if>
```

- **`create()`** nimmt den Request, den Namen des Formulars, die Optionen wie bei EXT:form und den Scope, unter dem das Formular seine Felder sendet.
- **`isSubmitted()`** sagt, ob der Request dieses Formular sendet: ob Body oder Query seinen Scope tragen und die Methode die letzte aus `methods` ist, in der Vorgabe also POST. So sperrt ein Link mit Feldern des Formulars niemanden. Nur dann darf `judge()` folgen. Ein POST eines anderen Formulars auf derselben Seite trägt keine Schutzfelder dieses Formulars und würde abgelehnt. Ein Formular ohne Scope zählt jeden POST.
- **`judge()`** beurteilt die Einsendung einmal und liefert ein `Verdict`. Nur eine Einsendung, für die `isAccepted()` wahr ist, darf das Formular verarbeiten. `isClosed()` ist wahr, wenn der Hinweis an die Stelle des Formulars tritt. `isBanned()` sagt auch ohne Einsendung, ob der Client gesperrt ist.

  | Urteil | `isAccepted()` | `isClosed()` | Bedeutung |
  | --- | --- | --- | --- |
  | `Accepted` | ja | nein | alle Prüfungen bestanden |
  | `Expired` | nein | nein | zu lange offen oder mit Feldern einer anderen Session oder Konfiguration; das Formular kommt mit den Eingaben und einer Erklärung zurück |
  | `Repeated` | nein | ja | derselbe Inhalt kam schon an; der Hinweis sagt das |
  | `Refused` | nein | ja | abgelehnt, und gesperrt, wenn das Formular es so will und die Prüfung nicht unter `withoutBan` steht |
  | `Banned` | nein | ja | der Client war schon gesperrt |

- **`judgeFields()`** und **`judgeContent()`** teilen `judge()` für ein Formular mit mehreren Schritten: das erste prüft die Schutzfelder der ersten Seite, das zweite den Inhalt über die übergebenen Werte aller Seiten, unter dem Scope. Nach `judgeFields()` im selben Request prüft `judgeContent()` noch den Inhalt; nach einer Ablehnung gibt es deren Urteil zurück.
- **`remember()`** merkt sich den Inhalt einer Einsendung, die das Formular am Ende angenommen hat, für `duplicates`, also erst, wenn sie verarbeitet ist; `forget()` vergisst ihn wieder, etwa wenn die Einsendung danach an einer anderen Prüfung scheitert. `remembersContent()` sagt, ob das Formular `duplicates` nutzt.
- **`view()`** liefert die Argumente der Komponenten: die Schutzfelder, die Kontaktadresse, die Ebene der Überschrift des Hinweises und nach dem Urteil `expired`, `repeated` und `refused`.
- **`refusedPage()`** liefert die Seite für abgelehnte Einsendungen oder `0`. Ein Controller leitet selbst dorthin weiter, wenn das Urteil `Refused` ist; die Weiterleitung des Adapters gilt nur für EXT:form.
- **`sent()`** liefert die Schutzfelder mit den Werten einer angenommenen Einsendung. Ein Formular mit mehreren Schritten zeigt sie wieder, wenn eine Person auf den ersten zurückgeht; frische Felder verlangten eine neue Wartezeit, und wer gleich weiterklickt, würde abgelehnt.
- **`keepPagePrivate()`** hält die Seite aus allen Caches. `fields()` ruft es selbst auf; eine Seite, die statt des Formulars nur den Hinweis zeigt, ruft es ausdrücklich auf, denn der Hinweis gilt nur für diesen Client.

Manches, was nicht angenommen wird, sperrt nicht:

- **Inhalt, der schon einmal kam:** Er kann von einem Menschen stammen, der zweimal auf Senden gedrückt hat. Der Hinweis sagt, dass er angekommen ist.
- **Inhalt, den auch ein Mensch schreibt:** Ein Link zu viel oder eine zu kurze Nachricht macht niemanden zum Bot. Die Prüfungen unter `withoutBan` lehnen nur ab; das Log nennt den Grund, aber es entsteht kein Datensatz mit der Einsendung.
- **Eine abgelaufene Einsendung:** Wer lange schreibt oder in einem anderen Tab die Session wechselt, ist kein Bot. Schlägt daneben etwas anderes an, etwa ein Honeypot, sperrt es doch.
- **Eine Einsendung ohne Schutzfelder:** Eine fremde Seite kann den Browser aller Besuchenden ein Formular senden lassen, mit oder ohne Felder.
- **Eine Einsendung von einer fremden Seite:** Browser nennen sie in `Sec-Fetch-Site` und `Origin`. Sie wird abgelehnt, auch wenn ihre Felder stimmen.

## Komponenten

`tw_antibot` meldet seine Komponenten unter `Tollwerk\Components` mit der **Priorität 30** an. Zu jeder gehören Beispiele, die Functional-Tests rendern und prüfen.

| Komponente | Zweck |
| --- | --- |
| `twc:antibot.fields` | die verborgenen Felder und die Honeypots in einem Container mit `hidden`, außerhalb der Fokusreihenfolge und ohne Autofill; mit `expired` davor die Erklärung, dass das Formular noch einmal gesendet werden muss, mit `autofocus` |
| `twc:antibot.notice` | der Hinweis an Stelle des Formulars, unter einer Überschrift der Ebene `level` (Vorgabe 2), mit der Kontaktadresse als Link; mit `repeated` die Nachricht, dass die Einsendung schon ankam, ohne Kontaktadresse; mit `refused` die Nachricht, dass die Einsendung nicht übermittelt wurde, mit oder ohne Sperre dieselbe |

Der Hinweis ist für alle gleich formuliert und sagt weder, was angeschlagen hat, noch wer schuld ist. Wer fälschlich hängen bleibt, liest dieselben Sätze wie Betreibende eines Bots, und beide müssen danach handeln können. `class` gibt ihm weitere Klassen, `id` eine Kennung; der Adapter gibt ihm die Klassen aus `fluidAdditionalAttributes.class` und die Kennung des Formulars, dessen Platz er einnimmt, und die Action des Formulars springt dorthin. Die Ebene der Überschrift nennt die Option `level`.

Der Hinweis kommt immer mit einer ganzen Seite, und `role="alert"` im Markup einer Seite, die lädt, sagen Screenreader nicht an. Er bekommt deshalb mit `autofocus` den Fokus, und seine Überschrift steht in der Navigation über Überschriften. Die Überschrift trägt die Schrift des umgebenden Textes, fett.

## Stopwords

Manche Kampagnen verraten sich durch ein Wort. Ein Stopword ist ein eigener Datensatz, an beliebiger Stelle angelegt, und gilt in der ganzen Installation für jedes Formular, das mit `stopwords` Felder dafür nennt. Es trifft nur ganze Wörter, ohne Rücksicht auf Groß- und Kleinschreibung; `*` steht für weitere Buchstaben, `casino*` trifft also auch „Casinos“. Ein einzelner Treffer genügt. Ein ausgeschaltetes Stopword prüft nicht mit; so lässt sich ausprobieren, ob ein Begriff Ärger macht, ohne ihn zu verlieren.

## Sperren

Eine Sperre ist ein Datensatz im Ordner der Site und enthält, was das Formular gesendet hat, ohne die Werte der Felder unter `secrets`. Der Adapter nennt dort selbst die Felder, die EXT:form und Extbase mitschicken, etwa `__state` und `__trustedProperties`; eigener Code nennt seine eigenen. Wer den Datensatz öffnet, sieht in zwei Tabellen, was eingegeben wurde und welche Schutzfelder das Formular mitgeschickt hat, und kann beurteilen, ob es Spam war oder ein Mensch, den der Schutz nicht hätte treffen dürfen. Der Datensatz lässt sich nicht überschreiben.

Eine Sperre gilt nur im Ordner ihrer Site: Haben zwei Sites verschiedene Ordner, sperrt eine Ablehnung auf der einen nicht auf der anderen, und jede Redaktion findet ihre Sperren. Ein Datensatz hält höchstens `1 MiB` der Einsendung, und jeder Text darin höchstens 2000 Zeichen; ein gekürzter Datensatz erscheint so, wie er gespeichert ist. Scheitert das Speichern, wird die Einsendung trotzdem abgelehnt, und das Log hat den Fehler.

Eine Sperre der Art „Wert eines Felds“ legt die Redaktion selbst an, etwa für eine Mailadresse, die immer wieder Spam schickt. Sie gilt in jedem Feld, das ein Formular unter `bannedValues` nennt, ohne Rücksicht auf Groß- und Kleinschreibung; eine Einsendung damit wird abgelehnt und sperrt die Adresse des Clients. Das Log nennt das Feld, nicht den Wert.

Eine Sperre endet nach `twAntibot.banPeriod`. Ihr Datensatz wird dann **gelöscht**, nicht verborgen: Eine Notiz über die Einsendung eines Menschen hat keinen Grund, ihre Sperre zu überdauern. Wer den Datensatz im Backend löscht, hebt die Sperre sofort auf. Die Adresse des Clients ist die, die TYPO3 hinter den Proxys auflöst, denen es vertraut; sonst träfe eine Sperre alle hinter demselben Proxy.

## Caching

Eine Seite mit einem geschützten Formular oder seinem Hinweis kommt aus keinem Cache, weder aus dem von TYPO3 noch aus dem eines Browsers oder Proxys: Sie trägt `Cache-Control: private, no-store` und ein abgelaufenes `Expires`. Die Felder gehören einer Person und tragen ihre Zeit; aus einem Cache bekämen alle die Felder des ersten Besuchs, oder den Hinweis eines gesperrten Clients. Das gilt auch für einen Wächter, den eine Middleware erzeugt, bevor TYPO3 die Seite kennt, und für eine Antwort, die als `PropagateResponseException` aus dem Rendern kommt, etwa von `throwStatus()` in Extbase. Alle anderen Seiten behalten ihr Caching.

## Tests

- **PHPUnit:** Optionen und Einstellungen, die Middleware, die Sperren und Stopwords auf SQLite, der Wächter mit echten Requests, der Adapter mit Formularen von EXT:form im Frontend und jedes Beispiel jeder Komponente.
- **Browser:** `npm run test:browser` rendert mit `BrowserPagesTest` ein Formular mit Schutzfeldern und den Hinweis nach `var/browser` und prüft beides mit Playwright in Chromium und Firefox, mit und ohne JavaScript, und mit axe: Die Honeypots sind unsichtbar und nicht erreichbar, die Schutzfelder reisen mit dem Formular, der Hinweis bekommt den Fokus und hat eine Überschrift.

## Prüfen

```sh
composer install
npm ci
composer check
```

`composer check` führt mit `guidelines gate` dieselben Prüfungen aus wie die Pipeline, von PHPStan und PHPCS bis zu den Tests mit PHPUnit; `npm ci` installiert vorher die Werkzeuge für JavaScript und CSS. `composer fix` behebt, was die Formatierer selbst beheben können. Die Browsertests laufen getrennt mit `npm run test:browser`, nach einmal `npx playwright install chromium firefox`.

## Dokumente

- [CHANGELOG.md](CHANGELOG.md): Änderungen jeder Version
- [docs/datenschutz.md](docs/datenschutz.md): personenbezogene Daten
- [AGENTS.md](AGENTS.md): Anweisungen für KI-Agenten
- [tollwerk guidelines](https://code.tollwerk.net/tollwerk/guidelines): die Regeln, denen das Repository folgt

## Lizenz

GPL-2.0-or-later, siehe [LICENSE.md](LICENSE.md).
