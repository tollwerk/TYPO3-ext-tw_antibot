# Changelog

Alle nennenswerten Änderungen an der Extension. Das Format folgt [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), und das Projekt nutzt [semantische Versionen](https://semver.org/lang/de/); die Hauptversion folgt der von TYPO3.

## Unreleased

### Sicherheit

- Ein Link mit den Feldern eines Formulars sperrt nicht mehr die Adresse der Person, die ihn öffnet: `Guard::isSubmitted()` zählt nur Requests mit der Methode, mit der das Formular gesendet wird.

## 14.0.0 - 2026-12-27

### Hinzugefügt

- Komponenten unter `twc:antibot.*` mit der Priorität 30: die Schutzfelder und der Hinweis bei einer Sperre.
- `GuardFactory` und `Guard`: Schutzfelder für jedes Formular und das Urteil über eine Einsendung, aus jedem Controller aufrufbar.
- Das Site-Set `tollwerk/tw-antibot` mit den Einstellungen für Ordner, Kontaktadresse, Sperren, Methoden und Zeiten.
- Ein Adapter für EXT:form über die Events `AfterCurrentPageIsResolvedEvent` und `BeforeRenderableIsRenderedEvent`.
- Seiten mit Schutzfeldern tragen `Cache-Control: private, no-store`.
- Die Optionen `times: false`, die keine Zeiten prüft, und `session: false`, die die Session aus den Namen der Felder lässt.
- `Guard::isSubmitted()` sagt, ob der Request das Formular sendet; erst dann darf eigener Code `judge()` aufrufen.
- `Guard::keepPagePrivate()` hält eine Seite aus den Caches, die statt des Formulars nur den Hinweis zeigt.
- Die Option `secrets` nennt Felder, deren Werte eine Sperre nicht speichert; der Adapter für EXT:form nennt Passwörter selbst.
- Der Upgrade-Wizard `twAntibot_forgetBannedSubmissions` leert die Einsendungen bestehender Sperren, die Passwörter enthalten können.
- `links.parameters` nennt auf Wunsch je Feld eine eigene Grenze, etwa `{name: 0, message: 1}`; eine Liste von Feldern teilt sich weiter `maximum`.
- Die Prüfung `repeatedLinks` lehnt ab, wenn mehrere Felder denselben Link tragen, auch wenn sich die Worte darum unterscheiden.
- Die Option `withoutBan` nennt Prüfungen des Inhalts, die ablehnen, ohne zu sperren; Vorgabe `plausibility`, `links`, `repeatedLinks` und `equality`.
- Die Einstellung `twAntibot.refusedPage` nennt eine Seite, auf die der Adapter für EXT:form jede abgelehnte Einsendung weiterleitet, statt den Hinweis an Stelle des Formulars zu zeigen; `Guard::refusedPage()` liefert sie eigenem Code.
- Das Log nennt als `info`, wie viele Sekunden ein Formular offen war, dessen Schutzfelder bestanden.

### Geändert

- Jedes Köderfeld steht in einer Beschriftung mit der Bitte, es leer zu lassen: Ein Textbrowser wie Lynx zeigt den verborgenen Bereich und die Felder darin.
- Die Tests rendern die Beispiele der Komponenten mit `tollwerk/tw-kaleidoskop`, einer neuen Entwicklungsabhängigkeit; das Lesen und Rendern der Beispiele ist aus `tw_base` dorthin umgezogen.
- Für TYPO3 14 und PHP 8.5 neu aufgebaut, nach den tollwerk guidelines.
- Die Einstellungen kommen aus den Einstellungen der Site statt aus TypoScript; die Kontaktadresse fällt auf `twBase.mail.contact` zurück.
- Der Hinweis übernimmt die Klassen des Formulars, dessen Platz er einnimmt; die Einstellung `classAttribute` entfällt.
- Eine Seite mit dem Hinweis kommt wie eine Seite mit Schutzfeldern aus keinem Cache, auch wenn eine Middleware den Wächter erzeugt hat; sonst bekamen alle den Hinweis eines gesperrten Clients.
- Eine Einsendung ohne Schutzfelder und eine von einer fremden Seite werden abgelehnt, aber nicht gesperrt: Eine fremde Seite konnte Besucher sperren lassen.
- Der Adapter für EXT:form beurteilt nur Einsendungen, die EXT:form verarbeitet.
- Eine Sperre speichert nur, was das Formular unter seinem Scope gesendet hat, ohne Passwörter.
- Logs nennen weder die Adresse eines Clients noch die Session; die Meldungen der Bibliothek zum Debuggen entfallen.
- Die Einstellungen der Site sind in `labels.xlf` beschriftet, auch auf Deutsch.
- Der Hinweis maskiert die Kontaktadresse in Link und Linktext; eine Adresse mit Anführungszeichen oder spitzen Klammern zerbrach das Markup.
- Nach einer Ablehnung sagt der Hinweis nur, dass die Eingaben nicht übermittelt wurden, mit und ohne Sperre gleich. Eigene Vorlagen für `twc:antibot.notice` reichen dafür `refused` durch.
- Verlangt jkphl/antibot 3.1.
- Unbekannte Optionen und Prüfungen in anderer Form werfen eine `InvalidOptionException`, statt die Prüfung still abzuschalten. Ungültige Werte von Optionen und Einstellungen gelten nicht, Zeiten außerhalb von 3 bis 3600 Sekunden werden auf die Grenze gesetzt, und beides steht als Warnung im Log; eine leere Grenze lehnte jede Einsendung ab, `time.maximum: 0` sperrte alle. Eine negative `banPeriod` gilt nicht mehr als unbegrenzt.
- `antibot: 1` und `"1"`, wie TypoScript schreibt, schützen ein Formular; vorher blieb es still ungeschützt. `times`, `session` und `ban` nehmen ebenso `0` und `1`.
- Leerzeichen in `methods` wie `GET - POST` brechen das Formular nicht mehr ab, und ein ungültiger Wert gilt nicht.
- Verschachtelte Namen in `parameterSet.expected` wie `address[city]` lehnen nicht mehr jede Einsendung ab.
- Die Urteile `Verdict::Expired` und `Verdict::Repeated` mit `isAccepted()`: Nur eine angenommene Einsendung darf verarbeitet werden. Ein Formular, das zu lange offen war oder mit den Feldern einer anderen Session oder einer früheren Konfiguration kommt, zeigt sich mit den Eingaben, frischen Feldern und einer Erklärung wieder, statt zu sperren und den Text zu verlieren. Zu schnell gesendet sperrt weiter.
- Eine Wiederholung bekommt den Hinweis, dass sie schon ankam, statt „nicht angekommen“.
- „Zurück“ auf die erste Seite eines Formulars mit mehreren Schritten und gleich wieder „Weiter“ sperrt nicht mehr: Die Seite kommt mit den Schutzfeldern zurück, mit denen sie angenommen wurde.
- Der Inhalt wird erst geprüft, wenn die Schutzfelder bestanden; ein wiederholter Inhalt erspart einem Bot mit gefülltem Honeypot keine Sperre. Eine Änderung der Prüfungen des Inhalts macht offene Formulare nicht mehr veraltet.
- Formulare mit mehreren Schritten prüfen den Inhalt und `duplicates` auf der letzten Seite über die Werte aller Seiten; vorher prüfte nur die erste Seite ihre eigenen Felder, und `requireComplete` mit Feldern späterer Seiten lehnte alles ab. `Guard::judgeFields()` und `Guard::judgeContent()` teilen das Urteil dafür.
- Der Adapter merkt sich den Inhalt erst, wenn die Finisher bis auf einen `Redirect` gelaufen sind; nach einem Fehler beim Senden der Mail wurde der zweite Versuch einen Tag lang als Wiederholung abgelehnt.
- Der Adapter nimmt die gesendete Seite aus dem signierten Form-State statt aus `__currentPage`: Ein Bot, der eine spätere Seite nannte, entging der Prüfung, und „Zurück“ von der dritten auf die zweite Seite sperrte. `FormGuards::isFirstStep()` nimmt dafür die zuletzt gezeigte Seite.
- `parameterSet` lehnt bei EXT:form keine echte Einsendung mehr ab: Es zählen nur die Elemente des Formulars.
- Eine abgelehnte oder gesperrte Einsendung legt bei EXT:form keine Uploads mehr ab.
- Sperren speichern die Felder nicht mehr, die EXT:form und Extbase mitschicken; der Adapter nennt sie unter `secrets`, und das Backend kennt nur noch die eigenen Schutzfelder.
- Sperren gelten nur im Ordner ihrer Site, und der Unique Key umfasst den Ordner. Ohne Ordner wird niemand mehr gesperrt, und das Log warnt; bisher landeten Sperren an der Wurzel des Seitenbaums, wo die Redaktion sie nicht aufheben konnte. Sperren an der Wurzel aus früheren Versionen gelten nicht mehr.
- Sperren der Art „Wert eines Felds“ wirken: Die neue Option `bannedValues` nennt die Felder, in denen sie gelten. Die Arten sind das Enum `BanKind`, statt der Konstanten `BanStore::ADDRESS` und `BanStore::VALUE`.
- Zwei gleichzeitige Sperren derselben Adresse werfen keine Exception mehr.
- Zeit und Sperren nehmen die echte Zeit des Requests aus `RequestClock`, nicht den Aspekt `date` des Contexts: Eine Vorschau mit `ADMCMD_simTime` löschte alle Sperren, die vor der simulierten Zeit enden, und sperrte die Redaktion, die das Formular zum Test absandte. `GuardFactory` nimmt `RequestClock` und `Secret` statt `Context`.
- Ohne Encryption Key wirft die Extension `MissingSecretException`, statt die Felder mit einem leeren Schlüssel zu signieren.
- Eine Antwort, die als `PropagateResponseException` aus dem Rendern kommt, bekommt die Header gegen Caches ebenfalls.
- Stopwords lassen sich wieder auf jeder Seite anlegen, nicht nur in Ordnern.
- Der Hinweis hat kein `role="alert"` mehr, das beim Laden einer Seite niemand ansagt, sondern bekommt mit `autofocus` den Fokus. Er hat eine echte Überschrift, deren Ebene die Option `level` und das Argument `level` nennen, und im Adapter die Kennung des Formulars, zu der dessen Action springt. Die Klassen nimmt der Adapter aus `fluidAdditionalAttributes.class`, statt aus `elementClassAttribute`, das ein Formular nie hat.
- Eine Sperre kürzt die gespeicherte Einsendung; ein Fehler der Datenbank beim Sperren lässt die Ablehnung bestehen und steht im Log.
- Ein Link zählt nicht mehr als Wort: „Glückwunsch <https://example.com/angebot“> erfüllte `minWords: 5`. `https://www.example.com` zählt als ein Link statt als zwei, und eine Adresse mit Pfad wie `example.com/angebot` zählt auch ohne `https://`.

### Entfernt

- Die Whitelist, die keine Prüfung mehr nutzte.
- TYPO3 10 und PHP 7.4; dafür bleiben die bisherigen Versionen.
